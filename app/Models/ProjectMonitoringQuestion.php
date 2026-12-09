<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMonitoringQuestion extends Model
{
    use Audited;

    public const TYPE_INFO_REQUEST = 'info_request';

    public const TYPE_SUPPORT_SUGGESTION = 'support_suggestion';

    public const RESPONSE_OVERDUE_HOURS = 24;

    protected $fillable = [
        'escalation_id',
        'asked_by',
        'question_type',
        'suggested_user_id',
        'question',
        'answer',
        'answered_by',
        'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'answered_at' => 'datetime',
        ];
    }

    public function escalation(): BelongsTo
    {
        return $this->belongsTo(ProjectTaskEscalation::class, 'escalation_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function suggestedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suggested_user_id');
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }

    public function isResponseOverdue(): bool
    {
        if ($this->isAnswered() || $this->created_at === null) {
            return false;
        }

        return $this->created_at->diffInHours(now()) >= self::RESPONSE_OVERDUE_HOURS;
    }
}
