<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_profile_id', 'employee_lifecycle_template_id', 'type', 'status', 'effective_date', 'reason', 'notes', 'started_by', 'completed_at', 'completed_by'])]
#[Hidden(['reason'])]
class EmployeeLifecycleCase extends Model
{
    use Audited;

    public const ONBOARDING = 'onboarding';

    public const OFFBOARDING = 'offboarding';

    public const OPEN = 'open';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'completed_at' => 'datetime',
            'reason' => 'encrypted',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmployeeLifecycleTemplate::class, 'employee_lifecycle_template_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleStep::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /**
     * The encrypted reason and the free-text notes can hold private HR details.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['reason', 'notes'];
    }
}
