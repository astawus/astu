<?php

namespace App\Support;

/**
 * RFC 6238 TOTP (SHA-1, 6 digits, 30-second period) and RFC 4648 base32 helpers.
 * Pure PHP so two-factor authentication needs no external dependency.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        return self::encodeBase32(random_bytes($bytes));
    }

    public static function encodeBase32(string $binary): string
    {
        $output = '';
        $buffer = 0;
        $bitsLeft = 0;

        foreach (str_split($binary) as $char) {
            $buffer = ($buffer << 8) | ord($char);
            $bitsLeft += 8;

            while ($bitsLeft >= 5) {
                $bitsLeft -= 5;
                $output .= self::ALPHABET[($buffer >> $bitsLeft) & 31];
                $buffer &= (1 << $bitsLeft) - 1;
            }
        }

        if ($bitsLeft > 0) {
            $output .= self::ALPHABET[($buffer << (5 - $bitsLeft)) & 31];
        }

        return $output;
    }

    public static function decodeBase32(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');

        if ($secret === '') {
            return '';
        }

        $binary = '';
        $buffer = 0;
        $bitsLeft = 0;

        foreach (str_split($secret) as $char) {
            $value = strpos(self::ALPHABET, $char);

            if ($value === false) {
                throw new \InvalidArgumentException('Invalid base32 character.');
            }

            $buffer = ($buffer << 5) | $value;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $binary .= chr(($buffer >> $bitsLeft) & 0xFF);
                $buffer &= (1 << $bitsLeft) - 1;
            }
        }

        return $binary;
    }

    public static function currentCode(
        string $secret,
        ?int $timestamp = null,
        int $digits = 6,
        int $period = 30,
        string $algorithm = 'sha1',
    ): string {
        $key = self::decodeBase32($secret);

        if ($key === '') {
            throw new \InvalidArgumentException('TOTP secret cannot be empty.');
        }

        $timestamp ??= time();
        $counter = intdiv(max(0, $timestamp), $period);
        $binaryCounter = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac($algorithm, $binaryCounter, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $modulo = 10 ** $digits;

        return str_pad((string) ($value % $modulo), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Return the matched time step when the code is valid within the window, or null.
     */
    public static function verify(
        string $secret,
        string $code,
        int $window = 1,
        ?int $timestamp = null,
        int $digits = 6,
        int $period = 30,
        string $algorithm = 'sha1',
    ): ?int {
        $code = trim($code);

        if (preg_match('/^\d{'.$digits.'}$/', $code) !== 1) {
            return null;
        }

        $timestamp ??= time();

        foreach ([0, -1, 1] as $offset) {
            if (abs($offset) > $window) {
                continue;
            }

            $candidateTimestamp = $timestamp + ($offset * $period);

            if ($candidateTimestamp < 0) {
                continue;
            }

            $expected = self::currentCode($secret, $candidateTimestamp, $digits, $period, $algorithm);

            if (hash_equals($expected, $code)) {
                return intdiv($candidateTimestamp, $period);
            }
        }

        return null;
    }

    public static function provisioningUri(string $secret, string $issuer = 'IEMS'): string
    {
        // Kept deliberately short (59 bytes for a 160-bit secret) so the
        // dependency-free QrCode encoder (versions 1-4) can render it.
        return 'otpauth://totp/'.rawurlencode($issuer).'?secret='.rawurlencode($secret);
    }
}
