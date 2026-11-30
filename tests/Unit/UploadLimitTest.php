<?php

namespace Tests\Unit;

use App\Support\UploadLimit;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The limits actually enforced on uploads.
 *
 * This class exists because of a real failure: config asked for 8 MB scans
 * while php.ini allowed 2 MB, so the form invited a phone photo of an Aadhaar
 * card, PHP discarded it, and the operator was told only that it "failed to
 * upload". Whichever ceiling is lower has to be the one shown AND the one
 * enforced, or the message is about a limit that was never real.
 */
class UploadLimitTest extends TestCase
{
    #[Test]
    public function it_reads_php_ini_shorthand_sizes(): void
    {
        $this->assertSame(2 * 1024 * 1024, UploadLimit::bytes('2M'));
        $this->assertSame(512 * 1024, UploadLimit::bytes('512K'));
        $this->assertSame(1024 * 1024 * 1024, UploadLimit::bytes('1G'));
        $this->assertSame(4096, UploadLimit::bytes('4096'));
    }

    #[Test]
    public function an_unset_or_unlimited_value_is_no_limit_at_all(): void
    {
        // Callers read 0 as "PHP imposes nothing here", which is different from
        // "PHP allows nothing here".
        $this->assertSame(0, UploadLimit::bytes(''));
        $this->assertSame(0, UploadLimit::bytes('-1'));
    }

    #[Test]
    public function the_smaller_of_the_two_ceilings_wins(): void
    {
        $server = UploadLimit::serverMaxKb();

        // Whatever this machine is configured for, asking for more than it
        // allows never raises the answer above it.
        $this->assertSame(
            $server === null ? 999_999 : min(999_999, $server),
            UploadLimit::effectiveKb(999_999)
        );

        // And asking for less than it allows is honoured exactly.
        $this->assertSame(1, UploadLimit::effectiveKb(1));
    }

    #[Test]
    public function the_server_is_only_called_constrained_when_it_is_the_tighter_one(): void
    {
        $this->assertFalse(UploadLimit::isServerConstrained(1));
        $this->assertSame(
            UploadLimit::serverMaxKb() !== null,
            UploadLimit::isServerConstrained(999_999)
        );
    }

    #[Test]
    public function limits_are_labelled_the_way_an_operator_reads_them(): void
    {
        $this->assertSame('8 MB', UploadLimit::label(8192));
        $this->assertSame('2 MB', UploadLimit::label(2048));
        $this->assertSame('1.5 MB', UploadLimit::label(1536));
        $this->assertSame('512 KB', UploadLimit::label(512));
    }
}
