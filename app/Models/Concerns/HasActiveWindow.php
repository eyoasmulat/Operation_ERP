<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasActiveWindow
{
    public function scopeActive(Builder $query): Builder
    {
        $now = now();
        $table = $this->getTable();

        return $query
            ->whereNull("{$table}.revoked_at")
            ->where(fn (Builder $q) => $q->whereNull("{$table}.starts_at")->orWhere("{$table}.starts_at", '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull("{$table}.expires_at")->orWhere("{$table}.expires_at", '>', $now));
    }

    public function isActive(): bool
    {
        $now = now();

        return $this->revoked_at === null
            && ($this->starts_at === null || $this->starts_at <= $now)
            && ($this->expires_at === null || $this->expires_at > $now);
    }

    /** @return 'active'|'scheduled'|'expired'|'revoked' */
    public function activityStatus(): string
    {
        $now = now();

        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->starts_at !== null && $this->starts_at > $now => 'scheduled',
            $this->expires_at !== null && $this->expires_at <= $now => 'expired',
            default => 'active',
        };
    }
}
