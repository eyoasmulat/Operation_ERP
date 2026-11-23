<?php

namespace App\Models;

use App\Enums\Finance\ExpenseStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceExpense extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'expense_number',
        'employee_profile_id',
        'submitted_by_user_id',
        'organizational_unit_id',
        'project_id',
        'cost_center_id',
        'expense_account_id',
        'expense_category_id',
        'title',
        'category',
        'expense_date',
        'amount',
        'currency',
        'status',
        'merchant',
        'description',
        'receipt_path',
        'receipt_name',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'paid_by',
        'paid_at',
        'payment_reference',
        'payment_account_id',
        'approval_journal_entry_id',
        'payment_journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExpenseStatus::class,
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(FinanceExpenseCategory::class, 'expense_category_id')->withTrashed();
    }

    public function categoryLabel(): string
    {
        return $this->expenseCategory?->name ?? ($this->category ?: '—');
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class)->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(FinanceCostCenter::class, 'cost_center_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'expense_account_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'payment_account_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function approvalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(FinanceJournalEntry::class, 'approval_journal_entry_id');
    }

    public function paymentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(FinanceJournalEntry::class, 'payment_journal_entry_id');
    }
}
