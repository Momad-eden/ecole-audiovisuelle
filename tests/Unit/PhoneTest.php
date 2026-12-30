<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_senegalese_numbers_take_the_house_format(): void
    {
        foreach (['77 123 45 67', '771234567', '+221771234567', '00221 77 123 45 67', '221 77-123-45-67', '(+221) 77.123.45.67'] as $typed) {
            $this->assertSame('+221 77 123 45 67', Phone::normalize($typed), $typed);
        }
        $this->assertSame('+221 33 821 00 00', Phone::normalize('33 821 00 00'));
    }

    public function test_foreign_and_unusable_numbers(): void
    {
        $this->assertSame('+33612345678', Phone::normalize('+33 6 12 34 56 78'));
        $this->assertSame('+33612345678', Phone::normalize('0033 6 12 34 56 78'));
        $this->assertSame('06 12 34 56 78', Phone::normalize(' 06 12 34 56 78 '), 'ambigu : gardé tel quel');
        $this->assertNull(Phone::normalize(null));
        $this->assertNull(Phone::normalize('  '));
    }
}
