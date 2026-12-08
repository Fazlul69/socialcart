<?php

namespace App\Services;

/**
 * Bangladeshi mobile numbers: 11 digits, 01[3-9]XXXXXXXX.
 * Accepts +880 / 880 prefixes, spaces, dashes, dots and Bangla digits.
 */
class PhoneNumber
{
    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function toAsciiDigits(string $text): string
    {
        return str_replace(self::BANGLA_DIGITS, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $text);
    }

    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', self::toAsciiDigits($raw));

        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '88') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return self::isValid($digits) ? $digits : null;
    }

    public static function isValid(?string $digits): bool
    {
        return $digits !== null && (bool) preg_match('/^01[3-9]\d{8}$/', $digits);
    }

    /**
     * Every phone number found in free text, normalized, in order of appearance.
     *
     * @return list<string>
     */
    public static function extractAll(string $text): array
    {
        $text = self::toAsciiDigits($text);
        preg_match_all('/(?<!\d)(?:\+?\s*88\s*[-.]?\s*)?0?\s*1\s*[3-9](?:[\s\-.]*\d){8}(?!\d)/u', $text, $m);

        $found = [];
        foreach ($m[0] as $candidate) {
            $n = self::normalize($candidate);
            if ($n && ! in_array($n, $found, true)) {
                $found[] = $n;
            }
        }

        return $found;
    }
}
