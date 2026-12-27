<?php

namespace App\Support;

/**
 * The six-digit codes an authenticator app shows (Google Authenticator,
 * Microsoft Authenticator, Authy, 1Password…), worked out here so the admin
 * sign-in needs no outside package or service.
 *
 * RFC 6238 on top of RFC 4226: HMAC-SHA-1 over the number of 30-second steps
 * since 1970, cut down to six digits. Those are the only settings every app
 * supports without being told, so none of them is configurable. The tests pin
 * the output against the RFC's own table.
 */
class Totp
{
    /** Seconds one code stays on the phone's screen. */
    public const PERIOD = 30;

    public const DIGITS = 6;

    /** How many steps either side of "now" are accepted, for a phone whose clock is a little off. */
    public const DRIFT = 1;

    protected const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new secret: 20 random bytes (the size SHA-1 wants), as the 32 base32 letters apps expect. */
    public static function newSecret(): string
    {
        return static::base32Encode(random_bytes(20));
    }

    /** Which 30-second step a moment falls in. */
    public static function stepAt(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? time(), self::PERIOD);
    }

    /** The code for one step (RFC 4226's HOTP with the step as the counter). */
    public static function codeForStep(string $secret, int $step, int $digits = self::DIGITS): string
    {
        // The counter is 8 bytes, big-endian. Packed as two 32-bit halves so
        // the result does not depend on the machine's integer size.
        $counter = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counter, static::base32Decode($secret), true);

        // "Dynamic truncation": the last nibble picks which four bytes to read.
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** The code an app shows at a given moment. */
    public static function codeAt(string $secret, ?int $timestamp = null, int $digits = self::DIGITS): string
    {
        return static::codeForStep($secret, static::stepAt($timestamp), $digits);
    }

    /**
     * Which step a typed code belongs to, or null when it is wrong.
     *
     * The step before and the step after "now" count too. A step at or before
     * $lastStep never matches: a code that has been used once is finished,
     * even while it is still on the phone's screen, so somebody who watched
     * it being typed cannot use it again. The caller stores the step this
     * returns as the new $lastStep.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $now = static::stepAt($timestamp);
        $matched = null;

        // Every candidate is compared, in constant time, whether or not an
        // earlier one matched — how long this takes says nothing about which
        // step (if any) was right.
        for ($step = $now - self::DRIFT; $step <= $now + self::DRIFT; $step++) {
            $same = hash_equals(static::codeForStep($secret, $step), $code);
            if ($same && $matched === null && ($lastStep === null || $step > $lastStep)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    /**
     * The otpauth:// address an authenticator app reads from the QR code.
     * The label is "Issuer:account" and the issuer is repeated as a parameter,
     * which is what the apps ask for so the entry shows the shop's name.
     */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        // A colon separates issuer from account in the label, so neither may hold one.
        $issuer = trim(str_replace(':', ' ', $issuer));
        $account = trim(str_replace(':', ' ', $account));

        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?secret='.$secret
            .'&issuer='.rawurlencode($issuer);
    }

    /** The secret in groups of four, which is easier to type into a phone by hand. */
    public static function readable(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    /** Spaces, dashes, lower case and "=" padding are all forgiven; any other stray character is dropped. */
    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text) ?? '');

        $bits = '';
        foreach (str_split($text) as $char) {
            if ($char === '') {
                continue;
            }
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            // A trailing group shorter than a byte is padding, not data.
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }

        return $out;
    }
}
