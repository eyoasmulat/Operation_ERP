<?php

namespace App\Authorization;

final class ScopeCeiling
{
    /** Wider scope = higher rank. */
    public static function rank(DataScope $scope): int
    {
        return match ($scope) {
            DataScope::Own => 0,
            DataScope::Unit => 1,
            DataScope::UnitTree => 2,
            DataScope::All => 3,
        };
    }

    public static function narrower(DataScope $a, DataScope $b): DataScope
    {
        return self::rank($a) <= self::rank($b) ? $a : $b;
    }

    /** @return array{view: string, strict: list<string>}|null */
    public static function forModule(string $module): ?array
    {
        $rule = config("authorization.ceilings.{$module}");

        return is_array($rule) ? ['view' => (string) $rule['view'], 'strict' => (array) ($rule['strict'] ?? [])] : null;
    }

    /** @return list<string> */
    public static function scopedModules(): array
    {
        return array_values((array) config('authorization.scoped_modules', []));
    }

    public static function isScoped(string $permission): bool
    {
        return in_array(strtok($permission, '.'), self::scopedModules(), true);
    }

    /**
     * Problems a role would have if saved with these permissions and scopes.
     *
     * @param  list<string>  $permissions  granted permission names
     * @param  array<string, DataScope>  $scopes  explicit per-permission scopes (anything missing uses $default)
     * @return list<string> human-readable errors; empty when the combination is acceptable
     */
    public static function violations(array $permissions, array $scopes, DataScope $default): array
    {
        $errors = [];
        $effective = fn (string $permission): DataScope => $scopes[$permission] ?? $default;

        foreach ($permissions as $permission) {
            $module = strtok($permission, '.');
            $rule = self::forModule((string) $module);

            if ($rule === null || ! in_array($permission, $rule['strict'], true)) {
                continue;
            }

            if (! in_array($rule['view'], $permissions, true)) {
                $errors[] = "{$permission} needs {$rule['view']} in the same role, because an action can never reach further than what the person may see.";

                continue;
            }

            if (self::rank($effective($permission)) > self::rank($effective($rule['view']))) {
                $errors[] = "{$permission} is set wider ({$effective($permission)->label()}) than {$rule['view']} ({$effective($rule['view'])->label()}). Widen the view scope or narrow this one.";
            }
        }

        return $errors;
    }
}
