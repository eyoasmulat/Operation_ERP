<?php

namespace App\Models;

use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Status extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected static array $runtimeCache = [];

    protected $fillable = [
        'type',
        'key',
        'label',
        'color',
        'sort_order',
        'is_active',
        'is_terminal',
        'is_closed',
        'requires_reason',
        'gates_dependencies',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_terminal' => 'boolean',
            'is_closed' => 'boolean',
            'requires_reason' => 'boolean',
            'gates_dependencies' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Status $status) {
            static::flushCache($status->type);
        });

        static::deleted(function (Status $status) {
            static::flushCache($status->type);
        });
    }

    public static function flushCache(?string $type = null): void
    {
        if ($type !== null) {
            unset(static::$runtimeCache[$type]);
            Cache::forget("statuses.all.{$type}");
            Cache::forget("statuses.closed.{$type}");
            Cache::forget("statuses.terminal.{$type}");
            Cache::forget("statuses.reason_required.{$type}");
            Cache::forget("statuses.gated.{$type}");
        } else {
            static::$runtimeCache = [];
        }

        StatusTones::flushCache();
    }

    public static function closedKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['closed'])) {
            return static::$runtimeCache[$type]['closed'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('is_closed', true)
                ->pluck('key')
                ->all();

            if (! empty($keys)) {
                return static::$runtimeCache[$type]['closed'] = $keys;
            }
        } catch (\Throwable) {
            // fallback
        }

        return static::$runtimeCache[$type]['closed'] = $default;
    }

    public static function terminalKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['terminal'])) {
            return static::$runtimeCache[$type]['terminal'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('is_terminal', true)
                ->pluck('key')
                ->all();

            if (! empty($keys)) {
                return static::$runtimeCache[$type]['terminal'] = $keys;
            }
        } catch (\Throwable) {
            // fallback
        }

        return static::$runtimeCache[$type]['terminal'] = $default;
    }

    public static function reasonRequiredKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['reason_required'])) {
            return static::$runtimeCache[$type]['reason_required'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('requires_reason', true)
                ->pluck('key')
                ->all();

            if (! empty($keys)) {
                return static::$runtimeCache[$type]['reason_required'] = $keys;
            }
        } catch (\Throwable) {
            // fallback
        }

        return static::$runtimeCache[$type]['reason_required'] = $default;
    }

    public static function gatedKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['gated'])) {
            return static::$runtimeCache[$type]['gated'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('gates_dependencies', true)
                ->pluck('key')
                ->all();

            if (! empty($keys)) {
                return static::$runtimeCache[$type]['gated'] = $keys;
            }
        } catch (\Throwable) {
            // fallback
        }

        return static::$runtimeCache[$type]['gated'] = $default;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
