<?php

namespace Tests\Unit;

use App\Support\Birthday;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BirthdayTest extends TestCase
{
    public function test_leap_day_falls_on_28_february_in_common_years(): void
    {
        $birth = CarbonImmutable::parse('2000-02-29');

        $this->assertSame('2027-02-28', Birthday::inYear($birth, 2027)->format('Y-m-d'));
        $this->assertSame('2028-02-29', Birthday::inYear($birth, 2028)->format('Y-m-d'));
    }

    public function test_next_birthday_crosses_the_year(): void
    {
        $birth = CarbonImmutable::parse('1990-01-03');

        $this->assertSame('2027-01-03', Birthday::next($birth, CarbonImmutable::parse('2026-12-27'))->format('Y-m-d'));
        $this->assertSame('2027-01-03', Birthday::next($birth, CarbonImmutable::parse('2027-01-03 22:00'))->format('Y-m-d'));
        $this->assertSame('2028-01-03', Birthday::next($birth, CarbonImmutable::parse('2027-01-04'))->format('Y-m-d'));
    }
}
