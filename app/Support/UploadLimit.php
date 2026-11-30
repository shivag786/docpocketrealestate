<?php

namespace App\Support;

/**
 * What this server will actually accept, as opposed to what config asks for.
 *
 * config/members.php names the limits the BUSINESS wants. PHP names the limits
 * the machine will honour, in `upload_max_filesize` and `post_max_size`, and
 * the smaller of the two always wins. When they disagree the operator is the
 * one who finds out: the form invites an 8 MB scan, PHP discards it at 2 MB,
 * and Laravel reports "The Aadhaar scan failed to upload" — which is true, and
 * says nothing about why or what to do instead.
 *
 * So every limit shown on screen and every limit enforced by a rule is read
 * through here. The form then promises what the server can keep, on whatever
 * machine this is installed on, with no deployment note anybody has to
 * remember.
 */
final class UploadLimit
{
    /**
     * A php.ini shorthand size ("2M", "512K", "1G") in bytes.
     *
     * Returns 0 for an unset or unlimited value, which callers read as "PHP
     * imposes no limit of its own here".
     */
    public static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * The largest single file PHP will accept, in kilobytes.
     *
     * `post_max_size` is included because it caps the whole request: a file
     * under `upload_max_filesize` still fails if the body around it pushes the
     * request past it. Returns null when PHP sets no limit at all.
     */
    public static function serverMaxKb(): ?int
    {
        $limits = array_filter([
            self::bytes((string) ini_get('upload_max_filesize')),
            self::bytes((string) ini_get('post_max_size')),
        ]);

        if ($limits === []) {
            return null;
        }

        return (int) floor(min($limits) / 1024);
    }

    /**
     * The limit to enforce and to display: whichever of the two is smaller.
     */
    public static function effectiveKb(int $configuredKb): int
    {
        $server = self::serverMaxKb();

        return $server === null ? $configuredKb : min($configuredKb, $server);
    }

    /**
     * Whether this server is the tighter of the two constraints.
     *
     * Drives the warning on the form. An admin who cannot work out why a 3 MB
     * scan is refused deserves to be told it is the server's setting and not
     * theirs to fix from the Settings screen.
     */
    public static function isServerConstrained(int $configuredKb): bool
    {
        $server = self::serverMaxKb();

        return $server !== null && $server < $configuredKb;
    }

    /**
     * "8 MB" / "512 KB", for a sentence an operator reads.
     */
    public static function label(int $kb): string
    {
        return $kb >= 1024
            ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB'
            : $kb.' KB';
    }
}
