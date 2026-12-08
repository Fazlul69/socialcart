<?php

namespace Tests\Unit;

use App\Services\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            ['01712345678', '01712345678'],
            ['+8801712345678', '01712345678'],
            ['8801712345678', '01712345678'],
            ['017-1234-5678', '01712345678'],
            ['01712 345 678', '01712345678'],
            ['০১৭১২৩৪৫৬৭৮', '01712345678'],
            ['1712345678', '01712345678'],
            ['01212345678', null],
            ['0171234567', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(string $raw, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($raw));
    }

    public function test_extracts_every_number_from_text(): void
    {
        $this->assertSame(
            ['01812345678', '01912345678'],
            PhoneNumber::extractAll("call me 01812-345678 or +88 01912 345678, order 2 pcs")
        );
    }
}
