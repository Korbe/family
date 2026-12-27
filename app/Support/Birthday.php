<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class Birthday
{
    /** Geburtstage am 29. Februar werden in Nicht-Schaltjahren am 28. Februar geführt. */
    public static function inYear(CarbonInterface $birthDate, int $year): CarbonImmutable
    {
        $day = $birthDate->month === 2 && $birthDate->day === 29 && ! CarbonImmutable::create($year)->isLeapYear()
            ? 28
            : $birthDate->day;

        return CarbonImmutable::create($year, $birthDate->month, $day);
    }

    public static function next(CarbonInterface $birthDate, CarbonInterface $today): CarbonImmutable
    {
        $thisYear = self::inYear($birthDate, $today->year);

        return $thisYear->format('Y-m-d') >= $today->format('Y-m-d')
            ? $thisYear
            : self::inYear($birthDate, $today->year + 1);
    }
}
