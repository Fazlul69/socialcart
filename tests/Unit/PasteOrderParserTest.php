<?php

namespace Tests\Unit;

use App\Services\PasteOrderParser;
use PHPUnit\Framework\TestCase;

class PasteOrderParserTest extends TestCase
{
    private function parse(string $text): array
    {
        return (new PasteOrderParser)->parse($text, 'Dhaka');
    }

    public function test_labelled_english_message(): void
    {
        $r = $this->parse("Name: Rahim Uddin\nPhone: 01712-345678\nAddress: House 12, Road 5, Mirpur 10, Dhaka\nProduct: Panjabi size L, 2 pcs");

        $this->assertSame('Rahim Uddin', $r['name']);
        $this->assertSame('01712345678', $r['phone']);
        $this->assertSame('House 12, Road 5, Mirpur 10, Dhaka', $r['address']);
        $this->assertStringContainsString('Panjabi size L', $r['notes']);
        $this->assertSame(2, $r['quantity']);
        $this->assertSame('inside_city', $r['zone']);
    }

    public function test_labelled_bangla_message(): void
    {
        $r = $this->parse("নাম: করিম\nমোবাইল: ০১৮১২৩৪৫৬৭৮\nঠিকানা: গ্রাম- চরপাড়া, থানা- সদর, জেলা- কুমিল্লা");

        $this->assertSame('করিম', $r['name']);
        $this->assertSame('01812345678', $r['phone']);
        $this->assertStringContainsString('কুমিল্লা', $r['address']);
        $this->assertSame('outside_city', $r['zone']);
    }

    public function test_unlabelled_messenger_dump(): void
    {
        $r = $this->parse("Seen\nSadia Islam\n01912345678\nFlat 4B, House 7, Road 2, Dhanmondi, Dhaka\nRed color XL 1 ta\n10:42 PM");

        $this->assertSame('Sadia Islam', $r['name']);
        $this->assertSame('01912345678', $r['phone']);
        $this->assertSame('Flat 4B, House 7, Road 2, Dhanmondi, Dhaka', $r['address']);
        $this->assertStringContainsString('Red color XL', $r['notes']);
    }

    public function test_single_line_comment(): void
    {
        $r = $this->parse('Tanvir Ahmed, 01556677889, Sector 7, Uttara, Dhaka');

        $this->assertSame('Tanvir Ahmed', $r['name']);
        $this->assertSame('01556677889', $r['phone']);
        $this->assertSame('Sector 7, Uttara, Dhaka', $r['address']);
    }

    public function test_second_number_is_kept_as_alternative(): void
    {
        $r = $this->parse("Nusrat\n01711111111, 01822222222\nAmbagan, Chattogram");

        $this->assertSame('01711111111', $r['phone']);
        $this->assertSame('01822222222', $r['alt_phone']);
    }

    public function test_returns_nulls_for_text_without_details(): void
    {
        $r = $this->parse('price koto?');

        $this->assertNull($r['phone']);
        $this->assertNull($r['address']);
    }
}
