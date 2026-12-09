<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

class TwoFactorAuthenticationService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function generateOtpAuthUri(string $email, string $secret, ?string $issuer = null): string
    {
        $issuer ??= (string) config('app.name', 'Betly');
        $label = rawurlencode($issuer.':'.$email);

        return sprintf(
            'otpauth://totp/%s?%s',
            $label,
            http_build_query([
                'secret' => $secret,
                'issuer' => $issuer,
                'algorithm' => 'SHA1',
                'digits' => 6,
                'period' => 30,
            ], '', '&', PHP_QUERY_RFC3986),
        );
    }

    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $period = intdiv($timestamp ?? now()->timestamp, 30);

        try {
            $key = $this->base32Decode($secret);
        } catch (RuntimeException) {
            return false;
        }

        foreach ([-1, 0, 1] as $offset) {
            $candidatePeriod = $period + $offset;

            if ($candidatePeriod < 0) {
                continue;
            }

            $counter = pack('N2', intdiv($candidatePeriod, 4294967296), $candidatePeriod % 4294967296);
            $hash = hash_hmac('sha1', $counter, $key, true);
            $position = ord($hash[19]) & 0x0F;
            $binary = (ord($hash[$position]) & 0x7F) << 24
                | (ord($hash[$position + 1]) & 0xFF) << 16
                | (ord($hash[$position + 2]) & 0xFF) << 8
                | (ord($hash[$position + 3]) & 0xFF);
            $expected = str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);

            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    public function verifyCode(string $secret, string $code, ?int $timestamp = null): bool
    {
        return $this->verify($secret, $code, $timestamp);
    }

    /**
     * @return array<int, string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        return collect(range(1, $count))
            ->map(fn (): string => strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)))
            ->all();
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(fn (string $code): string => $this->hashRecoveryCode($code), $codes);
    }

    /**
     * @param  array<int, string>  $storedCodes
     * @return array{valid: bool, remaining: array<int, string>}
     */
    public function verifyRecoveryCode(array $storedCodes, string $code): array
    {
        $candidate = $this->hashRecoveryCode($code);

        foreach ($storedCodes as $index => $storedCode) {
            if (hash_equals($storedCode, $candidate)) {
                unset($storedCodes[$index]);

                return ['valid' => true, 'remaining' => array_values($storedCodes)];
            }
        }

        return ['valid' => false, 'remaining' => array_values($storedCodes)];
    }

    private function hashRecoveryCode(string $code): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    private function base32Encode(string $value): string
    {
        $buffer = 0;
        $bitsLeft = 0;
        $result = '';

        foreach (unpack('C*', $value) as $byte) {
            $buffer = ($buffer << 8) | $byte;
            $bitsLeft += 8;

            while ($bitsLeft >= 5) {
                $bitsLeft -= 5;
                $result .= self::BASE32_ALPHABET[($buffer >> $bitsLeft) & 0x1F];
            }

            $buffer &= (1 << $bitsLeft) - 1;
        }

        if ($bitsLeft > 0) {
            $result .= self::BASE32_ALPHABET[($buffer << (5 - $bitsLeft)) & 0x1F];
        }

        return $result;
    }

    private function base32Decode(string $value): string
    {
        $value = strtoupper(rtrim($value, '='));
        $buffer = 0;
        $bitsLeft = 0;
        $result = '';

        foreach (str_split($value) as $character) {
            $position = strpos(self::BASE32_ALPHABET, $character);

            if ($position === false) {
                throw new RuntimeException('The two-factor secret is not valid Base32.');
            }

            $buffer = ($buffer << 5) | $position;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $result .= chr(($buffer >> $bitsLeft) & 0xFF);
            }

            $buffer &= (1 << $bitsLeft) - 1;
        }

        return $result;
    }
}
