<?php

namespace App\Services;

/**
 * FR-1.1 Smart Paste-to-Order parser.
 *
 * Takes unstructured text copied from Messenger, Marketplace chats or Group
 * comments and pulls out name, phone, address and product notes. Handles
 * labelled text ("Name: ...", "নাম: ...") and unlabelled chat dumps.
 */
class PasteOrderParser
{
    private const LABELS = [
        'name' => ['name', 'customer name', 'customer', 'nam', 'নাম', 'গ্রাহকের নাম'],
        'phone' => ['phone', 'mobile', 'mobile no', 'mobile number', 'phone number', 'number', 'contact', 'cell', 'mob', 'ph', 'মোবাইল', 'মোবাইল নম্বর', 'ফোন', 'নম্বর', 'নাম্বার'],
        'address' => ['address', 'full address', 'delivery address', 'addr', 'location', 'thikana', 'ঠিকানা', 'পূর্ণ ঠিকানা'],
        'notes' => ['product', 'products', 'item', 'items', 'order', 'size', 'color', 'colour', 'qty', 'quantity', 'note', 'notes', 'পণ্য', 'সাইজ', 'কালার', 'পরিমাণ'],
    ];

    private const ADDRESS_HINTS = [
        'road', 'rd', 'house', 'holding', 'flat', 'floor', 'block', 'sector', 'lane', 'para', 'bazar', 'bazaar', 'more',
        'thana', 'upazila', 'upozila', 'district', 'zila', 'sadar', 'village', 'vill', 'post', 'po', 'ps', 'union',
        'dhaka', 'chattogram', 'chittagong', 'ctg', 'sylhet', 'rajshahi', 'khulna', 'barishal', 'barisal', 'rangpur',
        'mymensingh', 'cumilla', 'comilla', 'gazipur', 'narayanganj', 'bogura', 'mirpur', 'uttara', 'dhanmondi',
        'mohammadpur', 'gulshan', 'banani', 'badda', 'rampura', 'jatrabari', 'savar', 'tongi', 'motijheel',
        'রোড', 'বাসা', 'বাড়ি', 'গ্রাম', 'থানা', 'উপজেলা', 'জেলা', 'পোস্ট', 'বাজার', 'সদর', 'ঢাকা', 'চট্টগ্রাম', 'মিরপুর',
    ];

    private const NOISE = '/^(seen|delivered|sent|you sent.*|you replied.*|typing\.*|active now|message|reply|like|\d{1,2}:\d{2}\s*(am|pm)?|today|yesterday)$/iu';

    /**
     * @return array{name: ?string, phone: ?string, alt_phone: ?string, address: ?string, notes: ?string, quantity: ?int, zone: ?string}
     */
    public function parse(string $text, ?string $cityName = 'Dhaka'): array
    {
        $text = trim(PhoneNumber::toAsciiDigits(str_replace("\r", '', $text)));
        $phones = PhoneNumber::extractAll($text);

        $fields = ['name' => null, 'address' => null, 'notes' => []];
        $rest = [];

        foreach ($this->lines($text) as $line) {
            [$label, $value] = $this->splitLabel($line);

            if ($label === 'phone') {
                continue; // already captured by extractAll
            }
            if ($label === 'notes') {
                $fields['notes'][] = $line;
                continue;
            }
            if ($label && $value !== '') {
                $fields[$label] ??= $value;
                continue;
            }

            $stripped = $this->stripPhones($line);
            if ($stripped !== '' && ! preg_match(self::NOISE, $stripped)) {
                $rest[] = $stripped;
            }
        }

        // One-line pastes like "Rahim, 01711..., House 5, Mirpur 10, Dhaka".
        if (count($rest) === 1 && ! $fields['name'] && ! $fields['address'] && str_contains($rest[0], ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $rest[0])), 'strlen'));
            if (count($parts) > 1 && $this->looksLikeName($parts[0])) {
                $fields['name'] = array_shift($parts);
                $rest = [implode(', ', $parts)];
            }
        }

        foreach ($rest as $line) {
            if (! $fields['address'] && $this->looksLikeAddress($line)) {
                $fields['address'] = $line;
            } elseif (! $fields['name'] && $this->looksLikeName($line)) {
                $fields['name'] = $line;
            } else {
                $fields['notes'][] = $line;
            }
        }

        // Fall back to the longest leftover line as the address.
        if (! $fields['address'] && $fields['notes']) {
            $longest = collect($fields['notes'])->sortByDesc(fn ($l) => mb_strlen($l))->first();
            if (mb_strlen($longest) >= 12 && ! $this->looksLikeProductNote($longest)) {
                $fields['address'] = $longest;
                $fields['notes'] = array_values(array_diff($fields['notes'], [$longest]));
            }
        }

        $notes = $fields['notes'] ? implode("\n", $fields['notes']) : null;

        return [
            'name' => $fields['name'] ? $this->clean($fields['name']) : null,
            'phone' => $phones[0] ?? null,
            'alt_phone' => $phones[1] ?? null,
            'address' => $fields['address'] ? $this->clean($fields['address']) : null,
            'notes' => $notes,
            'quantity' => $notes ? $this->quantity($notes) : null,
            'zone' => $this->zone($fields['address'], $cityName),
        ];
    }

    /** @return list<string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n+/u', $text)), 'strlen'));
    }

    /** @return array{0: ?string, 1: string} */
    private function splitLabel(string $line): array
    {
        if (! preg_match('/^\s*([\p{L}\p{M}\s.]{2,25}?)\s*[:：=\-–]\s*(.*)$/u', $line, $m)) {
            return [null, $line];
        }

        $key = mb_strtolower(trim($m[1], " .\t"));
        foreach (self::LABELS as $field => $labels) {
            if (in_array($key, $labels, true)) {
                return [$field, trim($m[2])];
            }
        }

        return [null, $line];
    }

    private function stripPhones(string $line): string
    {
        $line = preg_replace('/(?<!\d)(?:\+?\s*88\s*[-.]?\s*)?0?\s*1\s*[3-9](?:[\s\-.]*\d){8}(?!\d)/u', '', $line);

        return trim($line, " \t,;|/-");
    }

    private function looksLikeName(string $line): bool
    {
        $words = preg_split('/\s+/u', trim($line));

        return count($words) <= 4
            && mb_strlen($line) <= 40
            && ! preg_match('/\d/', $line)
            && ! $this->hasAddressHint($line)
            && ! $this->looksLikeProductNote($line)
            && preg_match('/^[\p{L}\p{M}\s.\'-]+$/u', $line);
    }

    private function looksLikeAddress(string $line): bool
    {
        return $this->hasAddressHint($line) && ! $this->looksLikeProductNote($line);
    }

    private function hasAddressHint(string $line): bool
    {
        $lower = mb_strtolower($line);
        foreach (self::ADDRESS_HINTS as $hint) {
            if (preg_match('/(?<![\p{L}\p{M}])'.preg_quote($hint, '/').'(?![\p{L}\p{M}])/u', $lower)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeProductNote(string $line): bool
    {
        return (bool) preg_match('/\b(size|color|colour|qty|pcs|pc|piece|xl|xxl|xs|price|tk|taka|code|sku)\b|টা|পিস|সাইজ|কালার/iu', $line);
    }

    private function quantity(string $notes): ?int
    {
        if (preg_match('/(?:qty|quantity|পরিমাণ)\s*[:=]?\s*(\d{1,3})|(\d{1,3})\s*(?:pcs|pc|piece|pieces|টা|পিস)/iu', $notes, $m)) {
            return (int) ($m[1] ?: $m[2]);
        }

        return null;
    }

    private function zone(?string $address, ?string $cityName): ?string
    {
        if (! $address || ! $cityName) {
            return null;
        }

        return str_contains(mb_strtolower($address), mb_strtolower($cityName)) ? 'inside_city' : 'outside_city';
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value), " \t,;");
    }
}
