<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Lookup extends Model
{
    use Audited;

    public const COLOR_PALETTE = [
        'slate' => ['hex' => '#64748B', 'label' => 'Slate'],
        'blue' => ['hex' => '#2563EB', 'label' => 'Blue'],
        'emerald' => ['hex' => '#059669', 'label' => 'Emerald'],
        'amber' => ['hex' => '#D97706', 'label' => 'Amber'],
        'rose' => ['hex' => '#E11D48', 'label' => 'Rose'],
        'indigo' => ['hex' => '#4F46E5', 'label' => 'Indigo'],
        'purple' => ['hex' => '#7C3AED', 'label' => 'Purple'],
        'cyan' => ['hex' => '#0891B2', 'label' => 'Cyan'],
        'orange' => ['hex' => '#EA580C', 'label' => 'Orange'],
        'teal' => ['hex' => '#0D9488', 'label' => 'Teal'],
    ];

    public const COLOR_ROTATION = [
        'blue', 'emerald', 'amber', 'indigo', 'rose', 'cyan', 'purple', 'orange', 'teal', 'slate',
    ];

    /**
     * @var array<string, mixed>
     */
    protected static array $runtimeCache = [];

    protected $fillable = [
        'type',
        'code',
        'name',
        'description',
        'color',
        'position',
        'is_active',
        'is_terminal',
        'is_converted',
        'requires_due_date',
        'requires_start_end',
        'counts_as_lead_response',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'is_terminal' => 'boolean',
            'is_converted' => 'boolean',
            'requires_due_date' => 'boolean',
            'requires_start_end' => 'boolean',
            'counts_as_lead_response' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Lookup $lookup) {
            static::flushCache($lookup->type);

            if ($lookup->type === 'lead_statuses' && filled($lookup->code)) {
                DB::table('statuses')->updateOrInsert(
                    ['type' => 'lead', 'key' => $lookup->code],
                    [
                        'label' => $lookup->name,
                        'color' => $lookup->color ?: 'slate',
                        'is_active' => (bool) $lookup->is_active,
                        'is_terminal' => (bool) $lookup->is_terminal,
                        'is_closed' => (bool) $lookup->is_converted,
                        'sort_order' => (int) $lookup->position,
                        'updated_at' => now(),
                    ]
                );
                Status::flushCache('lead');
            }
        });

        static::deleted(function (Lookup $lookup) {
            static::flushCache($lookup->type);

            if ($lookup->type === 'lead_statuses' && filled($lookup->code)) {
                DB::table('statuses')->where('type', 'lead')->where('key', $lookup->code)->delete();
                Status::flushCache('lead');
            }
        });
    }

    public static function flushCache(?string $type = null): void
    {
        if ($type !== null) {
            unset(static::$runtimeCache[$type]);
            Cache::forget("lookups.options.{$type}");
            Cache::forget("lookups.values.{$type}");
            Cache::forget("lookups.map.{$type}");
            Cache::forget("lookups.colors.{$type}");
            Cache::forget("lookups.terminals.{$type}");
        } else {
            static::$runtimeCache = [];
        }

        StatusTones::flushCache();
    }

    /**
     * Auto-assign the next color in rotation for this type.
     */
    public static function nextAvailableColor(string $type): string
    {
        $existing = static::query()
            ->where('type', $type)
            ->orderBy('position')
            ->pluck('color')
            ->all();

        foreach (self::COLOR_ROTATION as $color) {
            if (! in_array($color, $existing, true)) {
                return $color;
            }
        }

        $index = count($existing) % count(self::COLOR_ROTATION);

        return self::COLOR_ROTATION[$index];
    }

    /**
     * @return list<array{
     *     id: int,
     *     value: string,
     *     code: string,
     *     label: string,
     *     name: string,
     *     color: string,
     *     is_terminal: bool,
     *     is_converted: bool,
     *     requires_due_date: bool,
     *     requires_start_end: bool,
     *     counts_as_lead_response: bool
     * }>
     */
    public static function optionsFor(string $type): array
    {
        if (isset(static::$runtimeCache[$type]['options'])) {
            return static::$runtimeCache[$type]['options'];
        }

        $options = static::query()
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('name')
            ->get()
            ->map(fn (Lookup $item) => [
                'id' => $item->id,
                'value' => $item->code,
                'code' => $item->code,
                'label' => $item->name,
                'name' => $item->name,
                'color' => $item->color ?: 'slate',
                'is_terminal' => (bool) $item->is_terminal,
                'is_converted' => (bool) $item->is_converted,
                'requires_due_date' => (bool) $item->requires_due_date,
                'requires_start_end' => (bool) $item->requires_start_end,
                'counts_as_lead_response' => (bool) $item->counts_as_lead_response,
            ])
            ->all();

        static::$runtimeCache[$type]['options'] = $options;

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function valuesFor(string $type): array
    {
        if (isset(static::$runtimeCache[$type]['values'])) {
            return static::$runtimeCache[$type]['values'];
        }

        $values = array_column(static::optionsFor($type), 'code');
        static::$runtimeCache[$type]['values'] = $values;

        return $values;
    }

    /**
     * @return array<string, string> [$code => $name]
     */
    public static function mapFor(string $type): array
    {
        if (isset(static::$runtimeCache[$type]['map'])) {
            return static::$runtimeCache[$type]['map'];
        }

        $map = [];
        foreach (static::optionsFor($type) as $opt) {
            $map[$opt['code']] = $opt['name'];
        }
        static::$runtimeCache[$type]['map'] = $map;

        return $map;
    }

    /**
     * @return array<string, string> [$code => $color]
     */
    public static function colorMapFor(string $type): array
    {
        if (isset(static::$runtimeCache[$type]['colors'])) {
            return static::$runtimeCache[$type]['colors'];
        }

        $colors = [];
        foreach (static::optionsFor($type) as $opt) {
            $colors[$opt['code']] = $opt['color'];
        }
        static::$runtimeCache[$type]['colors'] = $colors;

        return $colors;
    }

    /**
     * @return list<string>
     */
    public static function terminalCodesFor(string $type): array
    {
        if (isset(static::$runtimeCache[$type]['terminals'])) {
            return static::$runtimeCache[$type]['terminals'];
        }

        $terminals = [];
        foreach (static::optionsFor($type) as $opt) {
            if ($opt['is_terminal']) {
                $terminals[] = $opt['code'];
            }
        }
        static::$runtimeCache[$type]['terminals'] = $terminals;

        return $terminals;
    }

    /**
     * Scope for active lookups
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
