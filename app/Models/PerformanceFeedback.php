<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Feedback about an employee. Never carries a rating. */
#[Fillable(['employee_profile_id', 'giver_user_id', 'performance_review_id', 'performance_goal_id', 'performance_feedback_request_id', 'kind', 'visibility', 'body'])]
class PerformanceFeedback extends Model
{
    use Audited;

    protected $table = 'performance_feedback';

    public const KINDS = ['praise', 'constructive', 'requested'];

    public const PRIVATE_TO_REVIEWER = 'private';

    public const SHARED = 'shared';

    public const MANAGER_ONLY = 'manager_only';

    public const VISIBILITIES = [self::PRIVATE_TO_REVIEWER, self::SHARED, self::MANAGER_ONLY];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    protected function auditExcept(): array
    {
        return ['body'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id')->withTrashed();
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'giver_user_id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PerformanceFeedbackRequest::class, 'performance_feedback_request_id');
    }
}
