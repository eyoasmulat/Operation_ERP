<?php

namespace Tests\Feature\Finance;

use App\Models\FinanceFiscalYear;
use App\Support\EthiopianCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EthiopianCalendarTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    public function test_bidirectional_gregorian_ethiopian_conversion_and_leap_years(): void
    {
        // Known reference: 2026-11-25 == Hidar 16, 2019 EC
        $ec = EthiopianCalendar::toEthiopian('2026-11-25');
        $this->assertSame(['year' => 2019, 'month' => 3, 'day' => 16], $ec);
        $this->assertSame('2026-11-25', EthiopianCalendar::toGregorian(2019, 3, 16)->toDateString());
        $this->assertSame('Hidar 16, 2019 EC', EthiopianCalendar::format('2026-11-25', 'en'));
        $this->assertSame('16 ኅዳር 2019 ዓ.ም.', EthiopianCalendar::format('2026-11-25', 'am'));

        // Leap year check: 2019 % 4 === 3 => leap year (Pagume has 6 days)
        $this->assertTrue(EthiopianCalendar::isLeapYear(2019));
        $this->assertSame(6, EthiopianCalendar::daysInMonth(2019, 13));
        $this->assertFalse(EthiopianCalendar::isLeapYear(2018));
        $this->assertSame(5, EthiopianCalendar::daysInMonth(2018, 13));

        // Official Ethiopian Fiscal Year 2018 EC: Hamle 1, 2017 -> Sene 30, 2018 (2025-07-08 -> 2026-07-07)
        $fy2018 = EthiopianCalendar::fiscalYearRange(2018);
        $this->assertSame('FY 2018 EC', $fy2018['name']);
        $this->assertSame('2025-07-08', $fy2018['starts_on']);
        $this->assertSame('2026-07-07', $fy2018['ends_on']);
    }

    public function test_creating_ethiopian_fiscal_year_generates_12_contiguous_vat_aligned_months(): void
    {
        $admin = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage']);
        $range = EthiopianCalendar::fiscalYearRange(2018);

        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.store'), [
                'name' => $range['name'],
                'starts_on' => $range['starts_on'],
                'ends_on' => $range['ends_on'],
                'period_structure' => 'ethiopian_monthly',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fy = FinanceFiscalYear::query()->where('name', 'FY 2018 EC')->with('periods')->firstOrFail();

        $this->assertCount(12, $fy->periods);
        $this->assertSame('Hamle 2017 EC', $fy->periods[0]->name);
        $this->assertSame('Nehase & Pagume 2017 EC', $fy->periods[1]->name);
        $this->assertSame('Meskerem 2018 EC', $fy->periods[2]->name);
        $this->assertSame('Sene 2018 EC', $fy->periods[11]->name);

        // Verify exact boundary coverage with zero gaps and zero overlaps
        $this->assertSame($range['starts_on'], $fy->periods->first()->starts_on->toDateString());
        $this->assertSame($range['ends_on'], $fy->periods->last()->ends_on->toDateString());

        for ($i = 1; $i < $fy->periods->count(); $i++) {
            $prevEnd = $fy->periods[$i - 1]->ends_on;
            $currStart = $fy->periods[$i]->starts_on;
            $this->assertSame($prevEnd->copy()->addDay()->toDateString(), $currStart->toDateString());
        }
    }
}
