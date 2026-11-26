<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use IntlCalendar;
use InvalidArgumentException;

final class EthiopianCalendar
{
    /** @var array<int, string> */
    public const MONTHS_EN = [
        1 => 'Meskerem',
        2 => 'Tikimt',
        3 => 'Hidar',
        4 => 'Tahsas',
        5 => 'Tir',
        6 => 'Yekatit',
        7 => 'Megabit',
        8 => 'Miazia',
        9 => 'Ginbot',
        10 => 'Sene',
        11 => 'Hamle',
        12 => 'Nehase',
        13 => 'Pagume',
    ];

    /** @var array<int, string> */
    public const MONTHS_AM = [
        1 => 'መስከረም',
        2 => 'ጥቅምት',
        3 => 'ኅዳር',
        4 => 'ታኅሣሥ',
        5 => 'ጥር',
        6 => 'የካቲት',
        7 => 'መጋቢት',
        8 => 'ሚያዝያ',
        9 => 'ግንቦት',
        10 => 'ሰኔ',
        11 => 'ሐምሌ',
        12 => 'ነሐሴ',
        13 => 'ጳጉሜን',
    ];

    /**
     * Convert a Gregorian date to Ethiopian (year, month 1..13, day 1..30).
     *
     * @return array{year: int, month: int, day: int}
     */
    public static function toEthiopian(CarbonInterface|string $date): array
    {
        $gregorian = $date instanceof CarbonInterface
            ? CarbonImmutable::parse($date->toDateString(), 'UTC')
            : CarbonImmutable::parse($date, 'UTC');

        $cal = IntlCalendar::createInstance('UTC', 'en_US@calendar=ethiopic');
        $cal->setTime($gregorian->getTimestamp() * 1000.0);

        return [
            'year' => (int) $cal->get(IntlCalendar::FIELD_YEAR),
            'month' => (int) $cal->get(IntlCalendar::FIELD_MONTH) + 1,
            'day' => (int) $cal->get(IntlCalendar::FIELD_DAY_OF_MONTH),
        ];
    }

    /**
     * Convert an Ethiopian (year, month 1..13, day 1..30) date to Gregorian CarbonImmutable.
     */
    public static function toGregorian(int $year, int $month, int $day): CarbonImmutable
    {
        if ($month < 1 || $month > 13) {
            throw new InvalidArgumentException("Invalid Ethiopian month: {$month}.");
        }

        $maxDay = self::daysInMonth($year, $month);
        if ($day < 1 || $day > $maxDay) {
            throw new InvalidArgumentException("Invalid Ethiopian day {$day} for {$year}-{$month} (max {$maxDay}).");
        }

        $cal = IntlCalendar::createInstance('UTC', 'en_US@calendar=ethiopic');
        $cal->clear();
        $cal->set(IntlCalendar::FIELD_ERA, 1); // Amete Mihret (AM)
        $cal->set(IntlCalendar::FIELD_YEAR, $year);
        $cal->set(IntlCalendar::FIELD_MONTH, $month - 1);
        $cal->set(IntlCalendar::FIELD_DAY_OF_MONTH, $day);
        $cal->set(IntlCalendar::FIELD_HOUR_OF_DAY, 12);

        $timestamp = (int) floor($cal->getTime() / 1000);

        return CarbonImmutable::createFromTimestampUTC($timestamp)->startOfDay();
    }

    public static function isLeapYear(int $ethiopianYear): bool
    {
        return ($ethiopianYear % 4) === 3;
    }

    public static function daysInMonth(int $ethiopianYear, int $ethiopianMonth): int
    {
        if ($ethiopianMonth === 13) {
            return self::isLeapYear($ethiopianYear) ? 6 : 5;
        }

        return 30;
    }

    /**
     * Format a Gregorian date in Ethiopian Calendar.
     *
     * Examples:
     *  - 'en' => 'Hidar 16, 2019 EC'
     *  - 'am' => '16 ኅዳር 2019 ዓ.ም.'
     */
    public static function format(CarbonInterface|string $date, string $locale = 'en'): string
    {
        $ec = self::toEthiopian($date);

        if ($locale === 'am') {
            $month = self::MONTHS_AM[$ec['month']] ?? (string) $ec['month'];

            return "{$ec['day']} {$month} {$ec['year']} ዓ.ም.";
        }

        $month = self::MONTHS_EN[$ec['month']] ?? (string) $ec['month'];

        return "{$month} {$ec['day']}, {$ec['year']} EC";
    }

    /**
     * Format a date for Finance tables according to the active calendar mode ('gregorian' | 'ethiopian' | 'dual').
     */
    public static function formatForMode(CarbonInterface|string $date, string $mode = 'dual'): string
    {
        $iso = $date instanceof CarbonInterface
            ? $date->toDateString()
            : substr($date, 0, 10);

        if ($mode === 'gregorian') {
            return $iso;
        }

        $ec = self::format($iso, 'en');

        if ($mode === 'ethiopian') {
            return $ec;
        }

        return "{$iso} ({$ec})";
    }

    /**
     * Official Ethiopian Fiscal Year (Hamle 1 of year-1 through Sene 30 of year).
     * For example, EC 2018 runs Hamle 1, 2017 -> Sene 30, 2018 (2025-07-08 -> 2026-07-07).
     *
     * @return array{name: string, starts_on: string, ends_on: string}
     */
    public static function fiscalYearRange(int $ethiopianFiscalYear): array
    {
        $start = self::toGregorian($ethiopianFiscalYear - 1, 11, 1); // Hamle 1
        $end = self::toGregorian($ethiopianFiscalYear, 10, 30);      // Sene 30

        return [
            'name' => "FY {$ethiopianFiscalYear} EC",
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
        ];
    }

    /**
     * Slice a Gregorian date range into Ethiopian calendar months aligned with ERCA/MOR monthly VAT filing.
     * Pagume (month 13, 5-6 days) is included with Nehase (month 12) so a full Ethiopian fiscal year
     * produces 12 VAT-aligned monthly periods.
     *
     * @return list<array{name: string, starts_on: string, ends_on: string}>
     */
    public static function buildMonthlySlices(CarbonInterface|string $startsOn, CarbonInterface|string $endsOn): array
    {
        $cursor = $startsOn instanceof CarbonInterface
            ? CarbonImmutable::parse($startsOn->toDateString(), 'UTC')
            : CarbonImmutable::parse($startsOn, 'UTC');

        $end = $endsOn instanceof CarbonInterface
            ? CarbonImmutable::parse($endsOn->toDateString(), 'UTC')
            : CarbonImmutable::parse($endsOn, 'UTC');

        $slices = [];
        $guard = 0;

        while ($cursor->lte($end) && $guard < 24) {
            $ec = self::toEthiopian($cursor);
            $ecYear = $ec['year'];
            $ecMonth = $ec['month'];

            if ($ecMonth === 12) {
                // Nehase + Pagume combined for standard 12-month Ethiopian VAT reporting
                $pagumeDays = self::daysInMonth($ecYear, 13);
                $sliceEnd = self::toGregorian($ecYear, 13, $pagumeDays);
                $label = self::MONTHS_EN[12].' & '.self::MONTHS_EN[13]." {$ecYear} EC";
            } else {
                $lastDay = self::daysInMonth($ecYear, $ecMonth);
                $sliceEnd = self::toGregorian($ecYear, $ecMonth, $lastDay);
                $label = (self::MONTHS_EN[$ecMonth] ?? "Month {$ecMonth}")." {$ecYear} EC";
            }

            if ($sliceEnd->gt($end)) {
                $sliceEnd = $end;
            }

            $slices[] = [
                'name' => $label,
                'starts_on' => $cursor->toDateString(),
                'ends_on' => $sliceEnd->toDateString(),
            ];

            $cursor = $sliceEnd->addDay();
            $guard++;
        }

        return $slices;
    }
}
