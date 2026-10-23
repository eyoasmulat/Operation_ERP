<?php

namespace App\Services\Settings;

use InvalidArgumentException;


final class SettingsRegistry
{
    /** @var array<string, array{key: string, label: string, description: string, section: string}> */
    private array $groups = [];

    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function group(string $key, string $label, string $description = '', string $section = 'General'): void
    {
        $this->groups[$key] = compact('key', 'label', 'description', 'section');
    }

    public function define(SettingDefinition $definition): void
    {
        if (! isset($this->groups[$definition->group])) {
            throw new InvalidArgumentException("Setting group [{$definition->group}] is not registered.");
        }

        if (isset($this->definitions[$definition->key])) {
            throw new InvalidArgumentException("Setting [{$definition->key}] is already defined.");
        }

        $this->definitions[$definition->key] = $definition;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    public function get(string $key): ?SettingDefinition
    {
        return $this->definitions[$key] ?? null;
    }

    /** @return array<string, SettingDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    /** @return list<SettingDefinition> */
    public function inGroup(string $group): array
    {
        return array_values(array_filter($this->definitions, fn (SettingDefinition $d): bool => $d->group === $group));
    }

    /** @return array<string, array{key: string, label: string, description: string, section: string}> */
    public function groups(): array
    {
        return $this->groups;
    }

    /** @return array{key: string, label: string, description: string, section: string}|null */
    public function groupInfo(string $key): ?array
    {
        return $this->groups[$key] ?? null;
    }
}
