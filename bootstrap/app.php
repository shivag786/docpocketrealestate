<?php

use App\Http\Middleware\EnsureDeveloperToolsEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\ApiResponse;
use App\Support\UploadLimit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'developer' => EnsureDeveloperToolsEnabled::class,
            'role' => EnsureUserHasRole::class,
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson() || $request->ajax(),
        );

        /**
         * A request bigger than PHP's `post_max_size` never reaches a
         * controller. PHP discards the whole body first, so there is no form
         * data and no CSRF token left to work with, and the default response
         * is a bare "413 Payload Too Large" page.
         *
         * That page is the worst possible answer: the operator loses
         * everything they typed and is told nothing about why. Sending them
         * back to the form with the actual ceiling at least explains it. The
         * fields cannot be repopulated — PHP threw them away before Laravel
         * ran — and the message says so rather than pretending otherwise.
         *
         * In practice this is now a backstop: the browser shrinks every image
         * before it is sent, so a request should not reach this size.
         */
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->expectsJson() || $request->ajax()) {
                return null;
            }

            $limit = UploadLimit::label((int) floor(
                UploadLimit::bytes((string) ini_get('post_max_size')) / 1024
            ));

            return back()->with(
                'error',
                "Those files came to more than this server accepts in one go (the limit is {$limit}), "
                .'so nothing was saved and the form has been cleared. Add the photo and scans one at a '
                .'time, or upload smaller pictures.'
            );
        });

        // Every AJAX failure returns the standard ApiResponse envelope, so the
        // front-end helper can surface errors without per-endpoint handling.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson() || $request->ajax())) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => ApiResponse::validationError($e->errors(), $e->getMessage()),
                $e instanceof AuthenticationException => ApiResponse::unauthorized(),
                $e instanceof AuthorizationException => ApiResponse::forbidden($e->getMessage()),
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => ApiResponse::notFound(),
                $e instanceof HttpExceptionInterface => ApiResponse::error($e->getMessage() ?: 'Request failed.', null, $e->getStatusCode()),
                default => ApiResponse::serverError(
                    config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.'
                ),
            };
        });
    })->create();
