<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSavedRecord extends Model
{
    protected $fillable = [
        'employee_salary_id',
        'employee_profile_id',
        'period_date',
        'period_month',
        'country_code',
        'currency_code',
        'employee_number',
        'employee_name',
        'basic_salary',
        'gross_salary',
        'taxable_income',
        'pensionable_income',
        'income_tax',
        'employee_pension',
        'employer_pension',
        'other_deductions',
        'statutory_deductions',
        'total_deductions',
        'net_before_statutory',
        'net_salary',
        'total_employer_cost',
        'calculation_data',
        'status',
        'calculation_status',
        'saved_by',
        'saved_at',

        // Approval workflow
        'submitted_at',
        'submitted_by',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'finalized_at',
        'finalized_by',
    ];

    protected function casts(): array
    {
        return [
            'period_date' => 'date',

            'basic_salary' => 'decimal:2',
            'gross_salary' => 'decimal:2',
            'taxable_income' => 'decimal:2',
            'pensionable_income' => 'decimal:2',
            'income_tax' => 'decimal:2',
            'employee_pension' => 'decimal:2',
            'employer_pension' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'statutory_deductions' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_before_statutory' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'total_employer_cost' => 'decimal:2',

            'calculation_data' => 'array',

            'saved_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function employeeSalary(): BelongsTo
    {
        return $this->belongsTo(EmployeeSalary::class);
    }
}
