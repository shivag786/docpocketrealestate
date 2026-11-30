<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\MemberMediaService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a member's passport photo and KYC scans.
 *
 * These files are NOT on the public disk. An Aadhaar card readable by anyone
 * who can guess a URL is not an acceptable way to store somebody's identity
 * document, so every read passes through here, behind the same authentication
 * as the rest of the back office.
 *
 * Opens INLINE by default — the operator's action is to look at the scan and
 * compare it with what is typed in the form. `?download=1` saves it instead.
 */
class MemberMediaController extends Controller
{
    public function __construct(
        private readonly MemberMediaService $media,
    ) {}

    public function __invoke(Request $request, Member $member, string $kind): BinaryFileResponse|StreamedResponse
    {
        // The kind is a URL segment, so it is checked against the known set
        // rather than concatenated into a column name. Anything else is a 404,
        // not a 500.
        abort_unless(array_key_exists($kind, MemberMediaService::KINDS), 404);

        $path = $this->media->absolutePath($member, $kind);

        // Covers both "never uploaded" and "the row still names a file that is
        // no longer on disk". Both are the same thing to a browser.
        abort_if($path === null, 404);

        $filename = sprintf(
            '%s-%s.%s',
            $member->member_code,
            MemberMediaService::KINDS[$kind],
            pathinfo($path, PATHINFO_EXTENSION) ?: 'bin',
        );

        return $request->boolean('download')
            ? response()->download($path, $filename)
            : response()->file($path, [
                // Stops a stored SVG or HTML masquerading as an upload from
                // executing in the operator's session. Uploads are already
                // restricted by mime rule; this is the second lock.
                'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; object-src 'self'",
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
    }
}
