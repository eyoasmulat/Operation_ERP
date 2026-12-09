<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'employee_number', 'full_name', 'work_email', 'phone', 'job_title', 'employment_status', 'organizational_unit_id', 'reporting_manager_id', 'start_date', 'end_date', 'skills', 'date_of_birth', 'home_address'])]
#[Hidden(['date_of_birth', 'home_address'])]
class EmployeeProfile extends Model implements AccessControlled
{
    use Audited;
    use HasFactory, ScopedByAccess, SoftDeletes;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            // Sensitive HR fields are encrypted at rest and never serialized by accident.
            'date_of_birth' => 'encrypted',
            'home_address' => 'encrypted',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id')->withTrashed();
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationalMembership::class);
    }

    public function lifecycleCases(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleCase::class);
    }

    public function trainingRecords(): HasMany
    {
        return $this->hasMany(EmployeeTrainingRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * Salary history and salary profiles belonging to this employee.
     */
    public function salaries(): HasMany
    {
        return $this->hasMany(EmployeeSalary::class, 'employee_profile_id');
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->user_id === null ? null : (int) $this->user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        return [];
    }

    public static function accessColumns(): array
    {
        return ['owner' => 'user_id', 'unit' => 'organizational_unit_id'];
    }

    /**
     * Encrypted (date_of_birth, home_address) and personal (phone) fields never enter the audit trail.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['date_of_birth', 'home_address', 'phone'];
    }
}
