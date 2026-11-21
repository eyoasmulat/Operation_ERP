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
        'is_resolved',
        'pauses_sla',
        'is_blocked',
        'is_reopen_target',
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
            'is_resolved' => 'boolean',
            'pauses_sla' => 'boolean',
            'is_blocked' => 'boolean',
            'is_reopen_target' => 'boolean',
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
            Cache::forget("statuses.resolved.{$type}");
            Cache::forget("statuses.sla_pausing.{$type}");
            Cache::forget("statuses.blocked.{$type}");
            Cache::forget("statuses.reopen_target.{$type}");
            Cache::forget("statuses.auto_close_target.{$type}");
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

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function resolvedKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['resolved'])) {
            return static::$runtimeCache[$type]['resolved'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('is_resolved', true)
                ->pluck('key')
                ->all();

            return static::$runtimeCache[$type]['resolved'] = $keys;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['resolved'] = $default;
        }
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function slaPausingKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['sla_pausing'])) {
            return static::$runtimeCache[$type]['sla_pausing'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('pauses_sla', true)
                ->pluck('key')
                ->all();

            return static::$runtimeCache[$type]['sla_pausing'] = $keys;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['sla_pausing'] = $default;
        }
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function blockedKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['blocked'])) {
            return static::$runtimeCache[$type]['blocked'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('is_blocked', true)
                ->pluck('key')
                ->all();

            return static::$runtimeCache[$type]['blocked'] = $keys;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['blocked'] = $default;
        }
    }

    public static function reopenTargetKey(string $type, ?string $default = null): ?string
    {
        if (array_key_exists('reopen_target', static::$runtimeCache[$type] ?? [])) {
            return static::$runtimeCache[$type]['reopen_target'];
        }

        try {
            $key = static::query()
                ->where('type', $type)
                ->where('is_active', true)
                ->where('is_reopen_target', true)
                ->orderBy('sort_order')
                ->value('key');

            return static::$runtimeCache[$type]['reopen_target'] = is_string($key) ? $key : null;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['reopen_target'] = $default;
        }
    }

    public static function autoCloseTargetKey(string $type, ?string $default = null): ?string
    {
        if (array_key_exists('auto_close_target', static::$runtimeCache[$type] ?? [])) {
            return static::$runtimeCache[$type]['auto_close_target'];
        }

        try {
            $key = static::query()
                ->where('type', $type)
                ->where('is_active', true)
                ->where('is_closed', true)
                ->where('requires_reason', false)
                ->orderBy('sort_order')
                ->value('key');

            return static::$runtimeCache[$type]['auto_close_target'] = is_string($key) ? $key : null;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['auto_close_target'] = $default;
        }
    }

    /**
     * Open statuses that keep a linked task blocked (i.e. neither closed nor resolved).
     *
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function openBlockerKeys(string $type, array $default = []): array
    {
        if (isset(static::$runtimeCache[$type]['open_blocker'])) {
            return static::$runtimeCache[$type]['open_blocker'];
        }

        try {
            $keys = static::query()
                ->where('type', $type)
                ->where('is_closed', false)
                ->where('is_resolved', false)
                ->pluck('key')
                ->all();

            return static::$runtimeCache[$type]['open_blocker'] = $keys;
        } catch (\Throwable) {
            return static::$runtimeCache[$type]['open_blocker'] = $default;
        }
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
