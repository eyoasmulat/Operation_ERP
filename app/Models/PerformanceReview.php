<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One performance review of one employee, usually inside a cycle. Access is decided through the
 * EMPLOYEE record it belongs to (performance.* permissions) plus the review's own roles:
 * employee, reviewer (manager) and approver are always three different people.
 */
#[Fillable([
    'performance_cycle_id', 'employee_profile_id', 'reviewer_id', 'approver_id', 'title', 'period_start', 'period_end', 'due_date',
    'self_assessment_due', 'manager_due', 'approval_due', 'status', 'legacy',
    'overall_rating', 'manager_comments', 'self_summary', 'self_submitted_at', 'manager_summary', 'considerations',
    'manager_submitted_at', 'manager_submitted_by', 'approved_at', 'approved_by', 'released_at', 'released_by',
    'acknowledged_at', 'acknowledgement_comment', 'return_reason', 'cancelled_at', 'completed_at', 'completed_by',
])]
class PerformanceReview extends Model
{
    use Audited;
    use HasPlainDates;

    public const DRAFT = 'draft';

    public const SELF_ASSESSMENT = 'self_assessment';

    public const MANAGER_ASSESSMENT = 'manager_assessment';

    public const PENDING_APPROVAL = 'pending_approval';

    public const APPROVED = 'approved';

    public const RELEASED = 'released';

    public const RETURNED = 'returned';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::DRAFT, self::SELF_ASSESSMENT, self::MANAGER_ASSESSMENT, self::PENDING_APPROVAL,
        self::RETURNED, self::APPROVED, self::RELEASED, self::CANCELLED,
    ];

    /** Stages in which the review is still being worked on. */
    public const OPEN_STATUSES = [self::DRAFT, self::SELF_ASSESSMENT, self::MANAGER_ASSESSMENT, self::PENDING_APPROVAL, self::RETURNED];

    /** Labels of the 1-5 scale (same values as config('performance.rating_labels')). */
    public const RATING_LABELS = [
        1 => 'Needs improvement',
        2 => 'Below expectations',
        3 => 'Meets expectations',
        4 => 'Exceeds expectations',
        5 => 'Outstanding',
    ];

    /** Kept for places that only care about "finished". */
    public const COMPLETED = self::RELEASED;

    /** Statuses in which the employee may already see the review shell (never the manager's content before release). */
    public const EMPLOYEE_VISIBLE = [self::SELF_ASSESSMENT, self::MANAGER_ASSESSMENT, self::PENDING_APPROVAL, self::RETURNED, self::APPROVED, self::RELEASED];

    protected function casts(): array
    {
        return [
            'overall_rating' => 'integer',
            'legacy' => 'boolean',
            'manager_comments' => 'encrypted',
            'self_summary' => 'encrypted',
            'manager_summary' => 'encrypted',
            'considerations' => 'encrypted:array',
            'acknowledgement_comment' => 'encrypted',
            'return_reason' => 'encrypted',
            'completed_at' => 'datetime',
            'self_submitted_at' => 'datetime',
            'manager_submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'released_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Narrative and encrypted fields never enter the audit trail. */
    protected function auditExcept(): array
    {
        return ['manager_comments', 'self_summary', 'manager_summary', 'considerations', 'acknowledgement_comment', 'return_reason'];
    }

    protected function periodStart(): Attribute
    {
        return $this->plainDate();
    }

    protected function periodEnd(): Attribute
    {
        return $this->plainDate();
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function selfAssessmentDue(): Attribute
    {
        return $this->plainDate();
    }

    protected function managerDue(): Attribute
    {
        return $this->plainDate();
    }

    protected function approvalDue(): Attribute
    {
        return $this->plainDate();
    }

    public function isCompleted(): bool
    {
        return $this->status === self::RELEASED;
    }

    public function isReleased(): bool
    {
        return $this->status === self::RELEASED;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** The due date of the stage the review is in now (null when no stage is waiting). */
    public function currentStageDue(): ?string
    {
        $date = match ($this->status) {
            self::SELF_ASSESSMENT => $this->self_assessment_due,
            self::MANAGER_ASSESSMENT, self::RETURNED => $this->manager_due,
            self::PENDING_APPROVAL => $this->approval_due,
            self::DRAFT => $this->due_date,
            default => null,
        };

        return $date?->toDateString();
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(PerformanceRating::class);
    }

    public function managerRatings(): HasMany
    {
        return $this->hasMany(PerformanceRating::class)->where('kind', PerformanceRating::MANAGER);
    }

    public function selfRatings(): HasMany
    {
        return $this->hasMany(PerformanceRating::class)->where('kind', PerformanceRating::SELF);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(PerformanceGoal::class)->orderBy('deadline');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(PerformanceEvidence::class)->orderBy('id');
    }

    public function feedbackRequests(): HasMany
    {
        return $this->hasMany(PerformanceFeedbackRequest::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(PerformanceReviewSnapshot::class)->orderBy('version');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(PerformanceReviewStatusHistory::class)->orderBy('id');
    }

    /**
     * Reviews this person may see:
     *  - reviews of employees inside their performance.view reach (never their own);
     *  - reviews they review or approve;
     *  - their own review once the employee stage has started (the manager's content stays hidden until release).
     *
     * @param  Builder<PerformanceReview>  $query
     * @return Builder<PerformanceReview>
     */
    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        $ownId = $actor->employeeProfile()->value('id');

        return $query->where(function (Builder $outer) use ($actor, $ownId): void {
            $outer->whereHas('employee', function (Builder $employee) use ($actor, $ownId): void {
                $employee->withTrashed()->accessibleBy($actor, 'performance.view')
                    ->when($ownId !== null, fn (Builder $e) => $e->where('employee_profiles.id', '!=', $ownId));
            })
                ->orWhere('reviewer_id', $actor->getKey())
                ->orWhere('approver_id', $actor->getKey());

            if ($ownId !== null) {
                $outer->orWhere(fn (Builder $own) => $own
                    ->where('employee_profile_id', $ownId)
                    ->whereIn('status', self::EMPLOYEE_VISIBLE));
            }
        });
    }
}
