<?php

namespace App\Services\Settings;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;


class SettingsService
{
    /** Plain arrays only: never cache Eloquent models. */
    private const VALUES_CACHE = 'system_settings.values.v1';

    private const VERSION_CACHE = 'system_settings.version';

    /** @var array<string, true> keys currently pushed into config() by this process */
    private array $applied = [];

    private ?int $appliedVersion = null;

    public function __construct(private readonly SettingsRegistry $registry) {}

    public function registry(): SettingsRegistry
    {
        return $this->registry;
    }

    /** The effective value: the customized one if valid, otherwise the built-in default. */
    public function get(string $key): mixed
    {
        $definition = $this->registry->get($key)
            ?? throw new InvalidArgumentException("Unknown setting [{$key}].");

        $stored = $this->stored();

        return array_key_exists($key, $stored) && $definition->isAcceptable($stored[$key])
            ? $stored[$key]
            : $definition->default;
    }

    public function isCustomized(string $key): bool
    {
        $definition = $this->registry->get($key);
        $stored = $this->stored();

        return $definition !== null
            && array_key_exists($key, $stored)
            && $definition->isAcceptable($stored[$key]);
    }

    /** @return array<string, mixed> every effective value keyed by setting key */
    public function all(): array
    {
        $values = [];

        foreach ($this->registry->all() as $key => $definition) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /** Identifies the current stored state; changes whenever any setting is written. */
    public function revision(): int
    {
        try {
            return (int) Cache::get(self::VERSION_CACHE, 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Push customized values into config(). Called on boot and again by workers when the revision moves.
     * Settings that were customized earlier in this process and have since been reset go back to their default.
     */
    public function applyToConfig(): void
    {
        $stored = $this->stored();

        foreach ($this->registry->all() as $key => $definition) {
            if (array_key_exists($key, $stored) && $definition->isAcceptable($stored[$key])) {
                $this->push($definition, $stored[$key]);
                $this->applied[$key] = true;
            } elseif (isset($this->applied[$key])) {
                $this->push($definition, $definition->default);
                unset($this->applied[$key]);
            }
        }

        // Mailers are built once and remember the sender; drop them so the next email uses the new one.
        if ($this->mailChanged && app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
        $this->mailChanged = false;

        $this->appliedVersion = $this->revision();
    }

    /** Long-running queue workers boot once; this lets them notice a settings change between jobs. */
    public function refreshIfStale(): void
    {
        if ($this->revision() !== $this->appliedVersion) {
            $this->applyToConfig();
        }
    }

    /**
     * Save a batch of values atomically. Values equal to the default remove the override.
     *
     * @param  array<string, mixed>  $input  setting key => submitted value
     * @return list<string> keys whose effective value actually changed
     *
     * @throws ValidationException
     */
    public function update(array $input, ?User $actor, ?string $reason = null): array
    {
        $normalized = $this->validated($input);
        $reason = $this->cleanReason($reason);
        $changed = [];

        DB::transaction(function () use ($normalized, $actor, $reason, &$changed): void {
            foreach ($normalized as $key => $new) {
                $definition = $this->registry->get($key);
                $current = $this->get($key);

                if ($new === $current) {
                    continue;
                }

                $row = SystemSetting::query()->where('key', $key)->first();

                if ($new === $definition->default) {
                    if ($row !== null) {
                        $this->report('system_settings.reset', $row, $definition, $current, $new, $reason, $actor);
                        $row->delete();
                    }
                } else {
                    $row ??= new SystemSetting(['key' => $key]);
                    $row->value = json_encode($new, JSON_THROW_ON_ERROR);
                    $row->updated_by = $actor?->getKey();
                    $row->save();

                    $this->report('system_settings.updated', $row, $definition, $current, $new, $reason, $actor);
                }

                $changed[] = $key;
            }
        });

        $this->refresh($changed);

        return $changed;
    }

    /**
     * Put settings back to their built-in defaults.
     *
     * @param  list<string>  $keys
     * @return list<string> keys that were customized and are now reset
     */
    public function reset(array $keys, ?User $actor, ?string $reason = null): array
    {
        $reason = $this->cleanReason($reason);
        $changed = [];

        DB::transaction(function () use ($keys, $actor, $reason, &$changed): void {
            foreach ($keys as $key) {
                $definition = $this->registry->get((string) $key)
                    ?? throw new InvalidArgumentException("Unknown setting [{$key}].");

                $row = SystemSetting::query()->where('key', $definition->key)->first();

                if ($row === null) {
                    continue;
                }

                $this->report('system_settings.reset', $row, $definition, $this->get($definition->key), $definition->default, $reason, $actor);
                $row->delete();
                $changed[] = $definition->key;
            }
        });

        $this->refresh($changed);

        return $changed;
    }

    /**
     * Who last changed each customized setting in a group, for display next to the value.
     *
     * @return array<string, array{updated_at: string|null, updated_by: string|null}>
     */
    public function provenance(string $group): array
    {
        $keys = array_map(fn (SettingDefinition $d): string => $d->key, $this->registry->inGroup($group));

        return SystemSetting::query()
            ->with('updater:id,name')
            ->whereIn('key', $keys)
            ->get()
            ->mapWithKeys(fn (SystemSetting $row): array => [$row->key => [
                'updated_at' => $row->updated_at?->toIso8601String(),
                'updated_by' => $row->updater?->name,
            ]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(array $input): array
    {
        $errors = [];
        $normalized = [];

        foreach ($input as $key => $raw) {
            $key = (string) $key;
            $definition = $this->registry->get($key);

            if ($definition === null) {
                $errors["settings.{$key}"] = 'This setting does not exist.';

                continue;
            }

            $validator = Validator::make(
                ['value' => $raw],
                $definition->rules(),
                [],
                ['value' => strtolower($definition->label), 'value.*' => strtolower($definition->label)],
            );

            if ($validator->fails()) {
                $errors["settings.{$key}"] = isset($validator->failed()['value']['Regex']) && $definition->patternMessage !== null
                    ? $definition->patternMessage
                    : $validator->errors()->first();

                continue;
            }

            $normalized[$key] = $definition->normalize($raw);
        }

        $errors += $this->crossChecks($normalized);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * Rules that involve more than one setting.
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, string>
     */
    private function crossChecks(array $submitted): array
    {
        $errors = [];

        $prefixes = [];
        foreach ($this->registry->all() as $key => $definition) {
            if (preg_match('/^numbering\.([a-z_]+)\.prefix$/', $key) === 1) {
                $prefixes[$key] = strtoupper((string) ($submitted[$key] ?? $this->get($key)));
            }
        }

        foreach ($submitted as $key => $value) {
            if (! isset($prefixes[$key])) {
                continue;
            }

            foreach ($prefixes as $otherKey => $otherPrefix) {
                if ($otherKey !== $key && $otherPrefix === $prefixes[$key]) {
                    $other = $this->registry->get($otherKey);
                    $errors["settings.{$key}"] = "The prefix {$otherPrefix} is already used for ".strtolower(preg_replace('/ prefix$/i', '', $other->label)).'. Numbers would be ambiguous.';

                    break;
                }
            }
        }

        // The default currency must be one of the currencies offered.
        if (isset($submitted['crm.currencies']) || isset($submitted['crm.default_currency'])) {
            $offered = (array) ($submitted['crm.currencies'] ?? $this->get('crm.currencies'));
            $default = (string) ($submitted['crm.default_currency'] ?? $this->get('crm.default_currency'));

            if (! in_array($default, array_map('strval', $offered), true)) {
                $field = isset($submitted['crm.default_currency']) ? 'crm.default_currency' : 'crm.currencies';
                $errors["settings.{$field}"] = "The default currency {$default} must be one of the currencies offered.";
            }
        }

        return $errors;
    }

    private bool $mailChanged = false;

    private function push(SettingDefinition $definition, mixed $value): void
    {
        foreach ($definition->paths as $path) {
            config([$path => $value]);

            if (str_starts_with($path, 'mail.')) {
                $this->mailChanged = true;
            }
        }
    }

    /** @param  list<string>  $changed */
    private function refresh(array $changed): void
    {
        if ($changed === []) {
            return;
        }

        try {
            Cache::forget(self::VALUES_CACHE);
            Cache::forever(self::VERSION_CACHE, (int) (microtime(true) * 1000));
        } catch (Throwable) {
            // A cache outage must not undo a committed change; the next read goes to the database.
        }

        $this->applyToConfig();
    }

    private function report(string $action, SystemSetting $row, SettingDefinition $definition, mixed $before, mixed $after, ?string $reason, ?User $actor): void
    {
        app(AuditTrail::class)->record(
            $action,
            $row,
            ['setting' => $definition->key, 'label' => $definition->label, 'value' => $before],
            ['setting' => $definition->key, 'label' => $definition->label, 'value' => $after],
            $reason,
            $actor,
        );
    }

    private function cleanReason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? null : mb_substr($reason, 0, 500);
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        try {
            /** @var array<string, mixed> $values */
            $values = Cache::rememberForever(self::VALUES_CACHE, fn (): array => $this->loadFromDatabase());

            return is_array($values) ? $values : [];
        } catch (Throwable) {
            try {
                return $this->loadFromDatabase();
            } catch (Throwable) {
                // Table not migrated yet (fresh install, composer scripts): behave as "nothing customized".
                return [];
            }
        }
    }

    /** @return array<string, mixed> */
    private function loadFromDatabase(): array
    {
        $values = [];

        foreach (SystemSetting::query()->get(['key', 'value']) as $row) {
            $decoded = json_decode($row->value, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                $values[$row->key] = $decoded;
            }
        }

        return $values;
    }
}
