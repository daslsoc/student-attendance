<?php

namespace Tests\Unit\Support;

use App\Support\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * TOTP (RFC 6238, HMAC-SHA1, 30 s, 6 digits) for two-factor sign-in
 * (pebl TRANSCO-12, here OPS-11), written in-house rather than adding a composer package.
 * The vectors are RFC 6238 Appendix B's SHA1 rows, cut to 6 digits.
 */
class TotpTest extends TestCase
{
    private const RFC_SECRET_ASCII = '12345678901234567890';

    public static function rfcVectors(): array
    {
        return [
            [59, '287082'],
            [1111111109, '081804'],
            [1111111111, '050471'],
            [1234567890, '005924'],
            [2000000000, '279037'],
            [20000000000, '353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_codes_match_rfc_6238(int $time, string $code)
    {
        $secret = Totp::base32Encode(self::RFC_SECRET_ASCII);

        $this->assertSame($code, Totp::code($secret, intdiv($time, 30)));
    }

    public function test_base32_round_trips_and_ignores_spaces_and_case()
    {
        $secret = Totp::base32Encode(self::RFC_SECRET_ASCII);

        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame(self::RFC_SECRET_ASCII, Totp::base32Decode(strtolower(chunk_split($secret, 4, ' '))));
    }

    public function test_a_new_secret_is_160_bits_of_base32()
    {
        $secret = Totp::newSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, Totp::newSecret());
    }

    public function test_verify_accepts_the_step_before_and_after_for_clock_drift()
    {
        $secret = Totp::newSecret();
        $now = 1_800_000_000;
        $step = intdiv($now, 30);

        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $now));
        $this->assertSame($step + 1, Totp::verify($secret, Totp::code($secret, $step + 1), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step + 2), null, $now));
    }

    public function test_verify_refuses_a_code_from_a_step_already_used()
    {
        // A code seen over someone's shoulder can't be replayed in the
        // same 30 s window.
        $secret = Totp::newSecret();
        $now = 1_800_000_000;
        $step = intdiv($now, 30);
        $code = Totp::code($secret, $step);

        $this->assertNull(Totp::verify($secret, $code, $step, $now));
        $this->assertSame($step, Totp::verify($secret, $code, $step - 1, $now));
    }

    public function test_verify_refuses_malformed_codes()
    {
        $secret = Totp::newSecret();

        foreach (['', '12345', '1234567', 'abcdef', '12 345'] as $bad) {
            $this->assertNull(Totp::verify($secret, $bad, null, 1_800_000_000), $bad);
        }
    }

    public function test_the_otpauth_uri_names_the_issuer_and_account()
    {
        $uri = Totp::otpauthUri('JBSWY3DPEHPK3PXP', 'alice', 'Transco PE Shipping');

        $this->assertSame('otpauth://totp/Transco%20PE%20Shipping:alice?secret=JBSWY3DPEHPK3PXP&issuer=Transco%20PE%20Shipping&algorithm=SHA1&digits=6&period=30', $uri);
    }
}
