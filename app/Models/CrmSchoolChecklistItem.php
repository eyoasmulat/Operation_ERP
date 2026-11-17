<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSchoolChecklistItem extends Model
{
    use Audited;
    use HasPlainDates;

    protected $table = 'crm_school_checklist_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'school_id',
        'stage_id',
        'stage_key',
        'template_id',
        'group_name',
        'title',
        'description',
        'status',
        'assigned_to_user_id',
        'due_date',
        'remind_days_before',
        'reminded_at',
        'completed_at',
        'completed_by_user_id',
        'task_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'remind_days_before' => 'integer',
            'reminded_at' => 'datetime',
            'completed_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    protected function dueDate(): Attribute
    {
        return $this->plainDate();
    }

    /**
     * @return BelongsTo<CrmSchool, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(CrmSchool::class, 'school_id');
    }

    /**
     * @return BelongsTo<CrmSchoolStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmSchoolStage::class, 'stage_id');
    }

    /**
     * @return BelongsTo<CrmSchoolChecklistTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CrmSchoolChecklistTemplate::class, 'template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function isCompleted(): bool
    {
        return in_array($this->status, ['completed', 'skipped'], true);
    }

    public function isOverdue(): bool
    {
        if ($this->due_date === null) {
            return false;
        }

        if ($this->isCompleted()) {
            $completedDate = $this->completed_at?->toDateString() ?? now()->toDateString();

            return $completedDate > $this->due_date->toDateString();
        }

        return $this->due_date->toDateString() < now()->toDateString();
    }
}
