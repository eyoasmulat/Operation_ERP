<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

trait Audited
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['created_at', 'updated_at', 'deleted_at', 'password', 'remember_token', ...$this->auditExcept()])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName($this->auditModule())
            ->setDescriptionForEvent(fn (string $event): string => Str::headline($this->auditModule()).' '.$event);
    }

    /** Names the entry "employee_profile.updated" so it reads like the explicit "project.status_changed" ones. */
    public function beforeActivityLogged(Activity $activity, string $eventName)
    {
        $current = (string) ($activity->event ?: $eventName);

        if ($current === '' || str_contains($current, '.')) {
            return;
        }

        $activity->event = $this->auditModule().'.'.$current;
    }

    public function auditModule(): string
    {
        return Str::snake(class_basename($this));
    }

    /**
     * Attributes that must never be copied into the audit trail (encrypted or personal fields).
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return [];
    }
}
