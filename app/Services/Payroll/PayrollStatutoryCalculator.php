<?php

namespace App\Services\Payroll;

use App\Models\EmployeeSalary;
use App\Models\PayrollPensionSetting;
use App\Models\PayrollTaxSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use RuntimeException;

class PayrollStatutoryCalculator
{
    public function __construct(
        private readonly PayrollCalculator $payrollCalculator
    ) {
    }

    /**
     * Calculate salary, income tax and pension contributions.
     *
     * Country defaults to ET for the current Ethiopian payroll setup.
     */
    public function calculate(
        EmployeeSalary $salary,
        CarbonInterface|string|null $periodDate = null,
        string $countryCode = 'ET'
    ): array {
        $core = $this->payrollCalculator->calculate(
            $salary,
            $periodDate
        );

        $date = CarbonImmutable::parse($core['period_date'])
            ->startOfDay();

        $countryCode = strtoupper(trim($countryCode));
        $currencyCode = strtoupper(trim(
            $core['currency_code']
        ));

        if (strlen($countryCode) !== 2) {
            throw new InvalidArgumentException(
                'A valid two-character country code is required.'
            );
        }

        if (strlen($currencyCode) !== 3) {
            throw new InvalidArgumentException(
                'A valid three-character payroll currency is required.'
            );
        }

        /*
         * Resolve the tax schedule for this country,
         * currency and payroll date.
         */
        $taxSchedule = $this->resolveTaxSchedule(
            $countryCode,
            $currencyCode,
            $date
        );

        /*
         * Resolve the pension setting using the same
         * country, currency and effective-date rules.
         */
        $pensionSetting = $this->resolvePensionSetting(
            $countryCode,
            $currencyCode,
            $date
        );

        $taxableIncome = (float) $core['totals']['taxable_income'];

        $pensionableIncome = (float) $core['totals']['pensionable_income'];

        /*
         * Calculate income tax from the applicable bracket.
         */
        $taxResult = $this->calculateIncomeTax(
            $taxSchedule,
            $taxableIncome
        );

        /*
         * A configured calculation base takes precedence
         * over the core pensionable-income total.
         */
        if ($pensionSetting->calculation_base_id !== null) {
            $pensionBase = $this->payrollCalculator
                ->calculateBaseAmount(
                    $salary,
                    (int) $pensionSetting->calculation_base_id,
                    $date
                );

            $pensionableIncome = (float) $pensionBase['amount'];

            $pensionBaseName = $pensionBase['name'];
        } else {
            $pensionBaseName = 'Default pensionable income';
        }

        $employeeRate = (float) $pensionSetting
            ->employee_contribution_rate;

        $employerRate = (float) $pensionSetting
            ->employer_contribution_rate;

        $this->validateRate($employeeRate, 'Employee pension');

        $this->validateRate($employerRate, 'Employer pension');

        $employeePension = $this->money(
            $pensionableIncome * ($employeeRate / 100)
        );

        $employerPension = $this->money(
            $pensionableIncome * ($employerRate / 100)
        );

        $incomeTax = $taxResult['tax_amount'];

        $existingDeductions = (float) $core['totals']['total_deductions'];

        $statutoryDeductions = $this->money(
            $incomeTax + $employeePension
        );

        $totalEmployeeDeductions = $this->money(
            $existingDeductions + $statutoryDeductions
        );

        $netSalary = $this->money(
            (float) $core['totals']['gross_salary']
            - $totalEmployeeDeductions
        );

        $existingEmployerContributions = (float) (
            $core['totals']['employer_contributions']
        );

        $totalEmployerContributions = $this->money(
            $existingEmployerContributions + $employerPension
        );

        $totalEmployerCost = $this->money(
            (float) $core['totals']['gross_salary']
            + $totalEmployerContributions
        );

        /*
         * Preserve the original payroll result and extend it
         * with statutory calculations.
         */
        $core['statutory'] = [
            'country_code' => $countryCode,
            'currency_code' => $currencyCode,

            'tax' => [
                'schedule_id' => $taxSchedule->id,
                'schedule_name' => $taxSchedule->name,
                'bracket_id' => $taxResult['bracket_id'],
                'minimum_income' => $taxResult['minimum_income'],
                'maximum_income' => $taxResult['maximum_income'],
                'taxable_income' => $taxableIncome,
                'tax_rate' => $taxResult['tax_rate'],
                'deductible_amount' => $taxResult['deductible_amount'],
                'tax_amount' => $incomeTax,
            ],

            'pension' => [
                'setting_id' => $pensionSetting->id,
                'setting_name' => $pensionSetting->name,
                'calculation_base_id' => $pensionSetting->calculation_base_id,
                'calculation_base_name' => $pensionBaseName,
                'pensionable_income' => $pensionableIncome,

                'employee_rate' => $employeeRate,
                'employee_contribution' => $employeePension,

                'employer_rate' => $employerRate,
                'employer_contribution' => $employerPension,
            ],
        ];

        $core['totals'] = array_merge(
            $core['totals'],
            [
                'income_tax' => $incomeTax,
                'employee_pension' => $employeePension,
                'employer_pension' => $employerPension,

                'statutory_deductions' => $statutoryDeductions,

                'total_deductions' => $totalEmployeeDeductions,

                'net_salary' => $netSalary,

                'employer_contributions' => $totalEmployerContributions,

                'total_employer_cost' => $totalEmployerCost,
            ]
        );

        $core['calculation_status'] = 'calculated';

        return $core;
    }

    /**
     * Find exactly one effective tax schedule.
     */
    private function resolveTaxSchedule(
        string $countryCode,
        string $currencyCode,
        CarbonImmutable $date
    ): PayrollTaxSchedule {
        $schedules = PayrollTaxSchedule::query()
            ->with('brackets')
            ->where('is_active', true)
            ->where('country_code', $countryCode)
            ->where('currency_code', $currencyCode)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('effective_to')
                    ->orWhereDate(
                        'effective_to',
                        '>=',
                        $date->toDateString()
                    );
            })
            ->get();

        if ($schedules->isEmpty()) {
            throw new RuntimeException(
                "No active income tax schedule is configured for "
                . "{$countryCode} / {$currencyCode} on "
                . "{$date->toDateString()}."
            );
        }

        if ($schedules->count() > 1) {
            throw new RuntimeException(
                "Multiple active income tax schedules match "
                . "{$countryCode} / {$currencyCode}. "
                . 'Please resolve the overlapping configurations.'
            );
        }

        return $schedules->first();
    }

    /**
     * Find exactly one effective pension setting.
     */
    private function resolvePensionSetting(
        string $countryCode,
        string $currencyCode,
        CarbonImmutable $date
    ): PayrollPensionSetting {
        $settings = PayrollPensionSetting::query()
            ->where('is_active', true)
            ->where('country_code', $countryCode)
            ->where('currency_code', $currencyCode)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('effective_to')
                    ->orWhereDate(
                        'effective_to',
                        '>=',
                        $date->toDateString()
                    );
            })
            ->get();

        if ($settings->isEmpty()) {
            throw new RuntimeException(
                "No active pension setting is configured for "
                . "{$countryCode} / {$currencyCode} on "
                . "{$date->toDateString()}."
            );
        }

        if ($settings->count() > 1) {
            throw new RuntimeException(
                "Multiple active pension settings match "
                . "{$countryCode} / {$currencyCode}. "
                . 'Please resolve the overlapping configurations.'
            );
        }

        return $settings->first();
    }

    /**
     * Calculate income tax using the matching configured bracket.
     *
     * Formula:
     * max(0, taxable income * tax rate / 100 - deductible amount)
     */
    private function calculateIncomeTax(
        PayrollTaxSchedule $schedule,
        float $taxableIncome
    ): array {
        if ($taxableIncome < 0) {
            throw new InvalidArgumentException(
                'Taxable income cannot be negative.'
            );
        }

        $matchingBrackets = $schedule->brackets
            ->filter(function ($bracket) use ($taxableIncome): bool {
                $minimum = (float) $bracket->minimum_income;

                $maximum = $bracket->maximum_income !== null
                    ? (float) $bracket->maximum_income
                    : null;

                return $taxableIncome >= $minimum
                    && (
                        $maximum === null
                        || $taxableIncome <= $maximum
                    );
            })
            ->values();

        if ($matchingBrackets->isEmpty()) {
            throw new RuntimeException(
                "No income tax bracket matches taxable income "
                . number_format($taxableIncome, 2)
                . " in tax schedule {$schedule->name}."
            );
        }

        if ($matchingBrackets->count() > 1) {
            throw new RuntimeException(
                "Overlapping income tax brackets were found "
                . "in tax schedule {$schedule->name}."
            );
        }

        $bracket = $matchingBrackets->first();

        $rate = (float) $bracket->tax_rate;

        $deductibleAmount = (float) $bracket->deductible_amount;

        $this->validateRate($rate, 'Income tax');

        if ($deductibleAmount < 0) {
            throw new InvalidArgumentException(
                'Tax deductible amount cannot be negative.'
            );
        }

        $taxAmount = $this->money(
            max(
                0,
                ($taxableIncome * ($rate / 100))
                - $deductibleAmount
            )
        );

        return [
            'bracket_id' => $bracket->id,
            'minimum_income' => (float) $bracket->minimum_income,
            'maximum_income' => $bracket->maximum_income !== null
                ? (float) $bracket->maximum_income
                : null,
            'tax_rate' => $rate,
            'deductible_amount' => $deductibleAmount,
            'tax_amount' => $taxAmount,
        ];
    }

    /**
     * Validate a configured percentage.
     */
    private function validateRate(
        float $rate,
        string $description
    ): void {
        if (!is_finite($rate) || $rate < 0 || $rate > 100) {
            throw new InvalidArgumentException(
                "{$description} rate must be between 0 and 100."
            );
        }
    }

    /**
     * Round monetary values to two decimal places.
     */
    private function money(mixed $amount): float
    {
        return round((float) $amount, 2);
    }
}
