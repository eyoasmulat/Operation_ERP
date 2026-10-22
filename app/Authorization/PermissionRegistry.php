<?php

namespace App\Authorization;

use InvalidArgumentException;

final class PermissionRegistry
{
    /** @var array<string, PermissionDefinition> */
    private array $definitions = [];

    /**
     * @param  array<int|string, string|array{description?: string, label?: string, critical?: bool, sensitive?: bool}>  $actions
     *                                                                                                                             Either ['view', 'create'] or ['view' => 'Description', 'manage' => ['critical' => true]].
     */
    public function module(string $module, array $actions): void
    {
        $this->assertSegment($module, 'module');

        foreach ($actions as $action => $meta) {
            if (is_int($action)) {
                $action = (string) $meta;
                $meta = [];
            }

            $this->assertSegment($action, 'action');

            $meta = is_string($meta) ? ['description' => $meta] : $meta;
            $name = "{$module}.{$action}";

            $this->definitions[$name] = new PermissionDefinition(
                name: $name,
                module: $module,
                action: $action,
                description: $meta['description'] ?? ucfirst(str_replace('_', ' ', $action)).' '.str_replace('_', ' ', $module),
                critical: (bool) ($meta['critical'] ?? false),
                sensitive: (bool) ($meta['sensitive'] ?? false),
                label: (string) ($meta['label'] ?? ''),
            );
        }
    }

    public function has(string $name): bool
    {
        return isset($this->definitions[$name]);
    }

    public function get(string $name): ?PermissionDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    /** @return array<string, PermissionDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->definitions);
    }

    /** @return list<string> */
    public function criticalNames(): array
    {
        return array_keys(array_filter($this->definitions, fn (PermissionDefinition $d) => $d->critical));
    }

    private function assertSegment(string $value, string $label): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/', $value)) {
            throw new InvalidArgumentException("Invalid permission {$label} [{$value}]: use lowercase letters, digits and underscores.");
        }
    }
}
