<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['performance_review_id', 'employee_profile_id', 'requested_from_user_id', 'requested_by', 'status', 'due_date', 'answered_at'])]
class PerformanceFeedbackRequest extends Model
{
    use Audited;
    use HasPlainDates;

    public const PENDING = 'pending';

    public const ANSWERED = 'answered';

    public const DECLINED = 'declined';

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function requestedFrom(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_from_user_id');
    }
}
