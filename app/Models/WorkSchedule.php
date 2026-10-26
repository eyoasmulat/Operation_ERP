<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\WorkScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'is_default', 'status', 'start_time', 'end_time', 'working_days', 'grace_minutes', 'timezone', 'break_minutes'])]
class WorkSchedule extends Model
{
    use Audited;

    /** @use HasFactory<WorkScheduleFactory> */
    use HasFactory;

    public const DEFAULT_KEY = 'default';

    public const REQUIRES_CONFIGURATION = 'requires_configuration';

    public const INACTIVE = 'inactive';

    public const ACTIVE = 'active';

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'working_days' => 'array',
            'grace_minutes' => 'integer',
            'break_minutes' => 'integer',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(WorkScheduleAssignment::class);
    }

    /** "08:30" regardless of whether the database returns "08:30" or "08:30:00". */
    public function startTime(): ?string
    {
        return $this->start_time === null ? null : substr((string) $this->start_time, 0, 5);
    }

    public function endTime(): ?string
    {
        return $this->end_time === null ? null : substr((string) $this->end_time, 0, 5);
    }

    /** Every value attendance calculations need is present. */
    public function isComplete(): bool
    {
        return $this->startTime() !== null
            && $this->endTime() !== null
            && is_array($this->working_days) && $this->working_days !== []
            && $this->grace_minutes !== null
            && $this->timezone !== null && $this->timezone !== ''
            && $this->break_minutes !== null;
    }

    /** Complete AND switched on: the only state in which attendance may use it. */
    public function isUsable(): bool
    {
        return $this->status === self::ACTIVE && $this->isComplete();
    }

    public function crossesMidnight(): bool
    {
        return $this->isComplete() && $this->endTime() <= $this->startTime();
    }

    /**
     * The values a record keeps forever.
     *
     * @return array{id: int, name: string, start_time: string|null, end_time: string|null, working_days: list<int>, grace_minutes: int|null, timezone: string|null, break_minutes: int}
     */
    public function snapshot(): array
    {
        return [
            'id' => (int) $this->getKey(),
            'name' => (string) $this->name,
            'start_time' => $this->startTime(),
            'end_time' => $this->endTime(),
            'working_days' => array_values(array_map('intval', (array) $this->working_days)),
            'grace_minutes' => $this->grace_minutes,
            'timezone' => $this->timezone,
            'break_minutes' => (int) $this->break_minutes,
        ];
    }
}
