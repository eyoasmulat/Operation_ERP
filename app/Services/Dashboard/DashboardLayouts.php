<?php

namespace App\Services\Dashboard;

use App\Models\DashboardLayout;
use App\Models\User;


final class DashboardLayouts
{
    public function __construct(private readonly DashboardService $dashboard) {}

    /**
     * @return array{widgets: list<string>, preferences: array<string, mixed>, source: string}
     */
    public function resolve(User $user): array
    {
        $allowed = array_keys($this->dashboard->catalogue($user));

        $personal = DashboardLayout::query()->where('owner_type', DashboardLayout::USER)->where('user_id', $user->getKey())->first();
        $default = DashboardLayout::query()->where('owner_type', DashboardLayout::DEFAULT)->whereNull('user_id')->first();
        $chosen = $personal ?? $default;

        $keys = $chosen === null ? $allowed : array_values(array_filter(
            (array) $chosen->widgets,
            fn ($key) => is_string($key) && in_array($key, $allowed, true),
        ));

        return [
            'widgets' => array_values(array_unique($keys)),
            'preferences' => (array) ($personal?->preferences ?? $default?->preferences ?? []),
            'source' => $personal !== null ? 'personal' : ($default !== null ? 'default' : 'built-in'),
        ];
    }

    /**
     * Keeps only widget keys the user may currently use; unknown or forbidden keys are dropped, never stored.
     *
     * @param  array<int, mixed>  $widgets
     * @return list<string>
     */
    public function sanitize(User $user, array $widgets): array
    {
        $allowed = array_keys($this->dashboard->catalogue($user));

        return array_values(array_unique(array_filter(
            $widgets,
            fn ($key) => is_string($key) && in_array($key, $allowed, true),
        )));
    }

    /** @param  array<int, mixed>  $widgets */
    public function savePersonal(User $user, array $widgets, array $preferences = []): void
    {
        DashboardLayout::query()->updateOrCreate(
            ['owner_type' => DashboardLayout::USER, 'user_id' => $user->getKey()],
            ['widgets' => $this->sanitize($user, $widgets), 'preferences' => $this->cleanPreferences($preferences), 'updated_by' => $user->getKey()],
        );
    }

    public function resetPersonal(User $user): void
    {
        DashboardLayout::query()->where('owner_type', DashboardLayout::USER)->where('user_id', $user->getKey())->delete();
    }

    /**
     * The company default is stored against the full catalogue of the administrator saving it; each viewer's own
     * permissions still filter it on load.
     *
     * @param  array<int, mixed>  $widgets
     */
    public function saveDefault(User $admin, array $widgets, array $preferences = []): void
    {
        $existing = DashboardLayout::query()->where('owner_type', DashboardLayout::DEFAULT)->whereNull('user_id')->first();
        $values = ['widgets' => $this->sanitize($admin, $widgets), 'preferences' => $this->cleanPreferences($preferences), 'updated_by' => $admin->getKey()];

        $existing === null
            ? DashboardLayout::query()->create(['owner_type' => DashboardLayout::DEFAULT, 'user_id' => null] + $values)
            : $existing->update($values);
    }

    /** @return array{scope: string, unit: int|null} */
    private function cleanPreferences(array $preferences): array
    {
        return [
            'scope' => ($preferences['scope'] ?? 'all') === 'mine' ? 'mine' : 'all',
            'unit' => isset($preferences['unit']) && is_numeric($preferences['unit']) ? (int) $preferences['unit'] : null,
        ];
    }
}
