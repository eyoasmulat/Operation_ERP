<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Organization\OrganizationalUnitService;
use App\Services\Settings\SettingDefinition;
use App\Services\Settings\SettingsRegistry;
use App\Services\Settings\SettingsService;
use App\Services\Settings\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    /** The diagnostics page is a pseudo-group: read-only, no stored values. */
    private const STATUS = 'status';

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly SettingsService $settings,
        private readonly SystemHealth $health,
        private readonly OrganizationalUnitService $units,
    ) {}

    public function show(Request $request, ?string $group = null): Response
    {
        $groups = $this->registry->groups();
        $group ??= array_key_first($groups);

        if ($group !== self::STATUS && ! isset($groups[$group])) {
            abort(404);
        }

        $isStatus = $group === self::STATUS;

        return Inertia::render('settings/system', [
            'sections' => $this->sections(),
            'group' => $isStatus
                ? [
                    'key' => self::STATUS,
                    'label' => 'System status',
                    'description' => 'Is this installation configured and running safely? Read-only checks of the environment.',
                    'section' => 'Diagnostics',
                ]
                : $groups[$group],
            'settings' => $isStatus ? [] : $this->describeGroup($group),
            'health' => $isStatus ? $this->health->report() : null,
            'revision' => $this->settings->revision(),
            'can_update' => $request->user()->can('system_settings.update'),
            'server_upload_limit_kb' => $this->serverUploadLimitKb(),
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $this->authorize('system_settings.update');
        $this->assertKnownGroup($group);

        $data = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $allowed = array_map(
            fn (SettingDefinition $d): string => $d->key,
            $this->registry->inGroup($group)
        );

        $unknown = array_diff(
            array_map('strval', array_keys($data['settings'])),
            $allowed
        );

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'settings' => 'Some of these settings do not belong to this page.',
            ]);
        }

        $changed = $this->settings->update(
            $data['settings'],
            $request->user(),
            $data['reason'] ?? null
        );

        // When switching to Automatic, update existing employees too.
        if (
            in_array('employees.reporting_manager_mode', $changed, true)
            && $this->settings->get('employees.reporting_manager_mode') === 'automatic'
        ) {
            $this->units->syncAllAutomaticReportingManagers();
        }

        return redirect()
            ->route('settings.system.show', $group)
            ->with('status', $changed === []
                ? 'Nothing to save: no values were changed.'
                : count($changed).' '.(count($changed) === 1 ? 'setting' : 'settings').' saved.');
    }

    public function reset(Request $request, string $group): RedirectResponse
    {
        $this->authorize('system_settings.update');
        $this->assertKnownGroup($group);

        $data = $request->validate([
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $inGroup = array_map(
            fn (SettingDefinition $d): string => $d->key,
            $this->registry->inGroup($group)
        );

        $keys = $data['keys'] ?? $inGroup;

        if (array_diff($keys, $inGroup) !== []) {
            throw ValidationException::withMessages([
                'keys' => 'Some of these settings do not belong to this page.',
            ]);
        }

        $changed = $this->settings->reset(
            $keys,
            $request->user(),
            $data['reason'] ?? null
        );

        return redirect()
            ->route('settings.system.show', $group)
            ->with('status', $changed === []
                ? 'Everything here already uses the default.'
                : count($changed).' '.(count($changed) === 1 ? 'setting was' : 'settings were').' reset to the default.');
    }

    private function assertKnownGroup(string $group): void
    {
        if (! isset($this->registry->groups()[$group])) {
            abort(404);
        }
    }

    /**
     * @return list<array{label: string, groups: list<array{key: string, label: string, customized: int}>}>
     */
    private function sections(): array
    {
        $customized = [];

        foreach ($this->registry->all() as $key => $definition) {
            if ($this->settings->isCustomized($key)) {
                $customized[$definition->group] = ($customized[$definition->group] ?? 0) + 1;
            }
        }

        $sections = [];

        foreach ($this->registry->groups() as $group) {
            $sections[$group['section']][] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'customized' => $customized[$group['key']] ?? 0,
            ];
        }

        $sections['Diagnostics'][] = [
            'key' => self::STATUS,
            'label' => 'System status',
            'customized' => 0,
        ];

        return collect($sections)
            ->map(fn (array $groups, string $label): array => [
                'label' => $label,
                'groups' => $groups,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function describeGroup(string $group): array
    {
        $provenance = $this->settings->provenance($group);

        return collect($this->registry->inGroup($group))
            ->map(fn (SettingDefinition $d): array => [
                'key' => $d->key,
                'label' => $d->label,
                'description' => $d->description,
                'hint' => $d->hint,
                'type' => $d->type->value,
                'value' => $this->settings->get($d->key),
                'default' => $d->default,
                'options' => $d->options,
                'min' => $d->min,
                'max' => $d->max,
                'unit' => $d->unit,
                'max_length' => $d->maxLength,
                'sensitive' => $d->sensitive,
                'customized' => $this->settings->isCustomized($d->key),
                'updated_at' => $provenance[$d->key]['updated_at'] ?? null,
                'updated_by' => $provenance[$d->key]['updated_by'] ?? null,
            ])
            ->all();
    }

    private function serverUploadLimitKb(): int
    {
        $toKb = function (string $value): int {
            $value = trim($value);
            $number = (int) $value;

            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1024 * 1024,
                'm' => $number * 1024,
                'k' => $number,
                default => intdiv($number, 1024),
            };
        };

        $limits = array_filter([
            $toKb((string) ini_get('upload_max_filesize')),
            $toKb((string) ini_get('post_max_size')),
        ], fn (int $kb): bool => $kb > 0);

        return $limits === [] ? 0 : min($limits);
    }
}
