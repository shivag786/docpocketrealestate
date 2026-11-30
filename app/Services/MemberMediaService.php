<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The three files a member record can carry: a passport photo, an Aadhaar scan
 * and a PAN scan.
 *
 * WHY THE PRIVATE DISK
 * --------------------
 * The company logo lives on the `public` disk because it is meant to be seen.
 * These are identity documents belonging to a named individual. On the public
 * disk they would be readable by anyone who could guess or leak a URL, with no
 * session and no log — so they are written to `local` (storage/app/private) and
 * only ever reach a browser through MemberMediaController, behind the same
 * authentication as the rest of the back office.
 *
 * WHY PATHS ARE NOT FILLABLE
 * --------------------------
 * Every path column is written here and nowhere else. If they were fillable, a
 * crafted POST could point a member's `photo_path` at another member's Aadhaar
 * scan and the controller would happily serve it.
 *
 * Replacing a file deletes the one it replaces. These are identity documents,
 * not versions — an operator who uploads a corrected scan means the old one to
 * be gone, and orphaned copies of somebody's Aadhaar card sitting on disk are
 * exactly what nobody wants.
 *
 * WHAT IS WRITTEN
 * ---------------
 * Every upload is re-encoded to WebP by ImageStore before it touches the disk,
 * under a RANDOM filename. Neither the member nor the name of the file the
 * operator picked appears in the path: "aadhaar copy FINAL (2).jpg" never
 * becomes a path on the server, and a leaked directory listing gives away
 * nothing about whose document is whose.
 */
class MemberMediaService
{
    public const DISK = 'local';

    /**
     * Column => the filename stem written to disk.
     *
     * The single source of truth for what a "kind" of member file is. The
     * controller, the request rules and the Blade partials all resolve through
     * these keys, so adding a fourth document is one line here.
     */
    public const KINDS = [
        'photo' => 'photo',
        'aadhaar_file' => 'aadhaar',
        'pan_file' => 'pan',
    ];

    /**
     * Apply uploads and removals to one member, then persist the paths.
     *
     * @param  array<string, UploadedFile|null>  $uploads  keyed by kind
     * @param  array<string, bool>  $removals  keyed by kind
     */
    public function __construct(
        private readonly ImageStore $images,
    ) {}

    public function sync(Member $member, array $uploads = [], array $removals = []): void
    {
        $dirty = false;

        foreach (array_keys(self::KINDS) as $kind) {
            $column = $kind.'_path';

            $resolved = $this->resolve(
                $member->{$column},
                $uploads[$kind] ?? null,
                ! empty($removals[$kind]),
                $member,
                $kind,
            );

            if ($resolved !== $member->{$column}) {
                $member->{$column} = $resolved;
                $dirty = true;
            }
        }

        if ($dirty) {
            $member->save();
        }
    }

    /**
     * Delete every file belonging to a member.
     *
     * NOT called on soft delete. A soft-deleted member is recoverable, and a
     * restore that came back without the member's documents would be a worse
     * outcome than some bytes left on disk. Reserved for a hard delete.
     */
    public function purge(Member $member): void
    {
        foreach (array_keys(self::KINDS) as $kind) {
            $this->delete($member->{$kind.'_path'});
        }

        Storage::disk(self::DISK)->deleteDirectory($this->directory($member));
    }

    /**
     * Absolute path on disk, or null when the file is missing.
     *
     * A path recorded in the database whose file has since vanished is treated
     * as no file at all, so a screen renders the "not uploaded" placeholder
     * rather than a broken image.
     */
    public function absolutePath(Member $member, string $kind): ?string
    {
        $path = $member->{$kind.'_path'} ?? null;

        if (blank($path) || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::DISK)->path($path);
    }

    public function has(Member $member, string $kind): bool
    {
        return $this->absolutePath($member, $kind) !== null;
    }

    private function resolve(
        ?string $existing,
        ?UploadedFile $upload,
        bool $remove,
        Member $member,
        string $kind,
    ): ?string {
        if ($upload instanceof UploadedFile) {
            try {
                $encoded = $this->images->encode($upload);
            } catch (RuntimeException $e) {
                // The mime rules already rejected anything that is not an
                // image, so reaching here means a file that lied about what it
                // is, or a decoder failure. Either way the operator keeps the
                // document they had rather than losing a good one to a bad
                // upload.
                Log::warning('Member upload could not be converted.', [
                    'member_id' => $member->id,
                    'kind' => $kind,
                    'reason' => $e->getMessage(),
                ]);

                return $existing;
            }

            $path = sprintf(
                '%s/%s-%s.%s',
                $this->directory($member),
                self::KINDS[$kind],
                Str::random(32),
                $this->images->extension(),
            );

            $written = Storage::disk(self::DISK)->put($path, $encoded);

            // The previous file is removed only once the new one is safely
            // written; a failed upload must never leave the member with
            // nothing where they used to have a photo.
            if ($written) {
                $this->delete($existing);

                return $path;
            }

            return $existing;
        }

        if ($remove) {
            $this->delete($existing);

            return null;
        }

        return $existing;
    }

    /**
     * One directory per member, keyed by id.
     *
     * By id and not member_code: the code is admin-visible and the prefix is
     * configurable, so a code-based path would scatter one member's files
     * across two folders the day the prefix changes.
     */
    private function directory(Member $member): string
    {
        return 'members/'.$member->id;
    }

    private function delete(?string $path): void
    {
        if (filled($path) && Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
