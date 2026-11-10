<?php

namespace App\Services\Dashboard;

use App\Models\DashboardLayout;
use App\Models\User;

final class DashboardLayouts
{
    public function __construct(private readonly DashboardService $dashboard)
    {
    }

    /**
     * @return array{widgets: list<string>, preferences: array<string, mixed>, source: string}
     */
    public function resolve(User $user): array
    {
        $allowed = array_keys($this->dashboard->catalogue($user));

        $personal = DashboardLayout::query()->where('owner_type', DashboardLayout::USER)->where('user_id', $user->getKey())->first();
        $default = DashboardLayout::query()->where('owner_type', DashboardLayout::DEFAULT)->whereNull('user_id')->first();

        if ($personal !== null) {
            $keys = array_values(array_filter(
                (array) $personal->widgets,
                fn($key) => is_string($key) && in_array($key, $allowed, true),
            ));
            $source = 'personal';
            $preferences = (array) ($personal->preferences ?? []);
        } elseif ($default !== null) {
            $filteredDefault = array_values(array_filter(
                (array) $default->widgets,
                fn($key) => is_string($key) && in_array($key, $allowed, true),
            ));

            $hasMetrics = count(array_filter($filteredDefault, fn($k) => !str_starts_with($k, 'panel.'))) > 0;
            if (count($filteredDefault) >= 3 || ($hasMetrics && count($filteredDefault) > 0)) {
                $keys = $filteredDefault;
                $source = 'default';
            } else {
                $keys = $this->synthesizePreset($allowed);
                $source = 'built-in';
            }
            $preferences = (array) ($default->preferences ?? []);
        } else {
            $keys = $this->synthesizePreset($allowed);
            $source = 'built-in';
            $preferences = [];
        }

        return [
            'widgets' => array_values(array_unique($keys)),
            'preferences' => $preferences,
            'source' => $source,
        ];
    }

    /**
     * Synthesize an optimal permission-driven layout from the allowed catalogue.
     * Purely dynamic: works for any dynamic role (Software Engineer, Sales, HR, etc.).
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function synthesizePreset(array $allowed): array
    {
        $priorityOrder = [
            // Core Operational / Engineer / Ops KPIs
            'tasks.active',
            'tasks.overdue',
            'tasks.in_progress',
            'tasks.due_soon',
            'projects.active',
            'projects.at_risk',
            'tickets.open',
            'tickets.critical',
            'tickets.overdue',

            // CRM KPIs
            'crm.new_leads',
            'crm.leads_qualified',
            'crm.opportunities_open',
            'crm.followups_open',
            'crm.followups_overdue',

            // HR KPIs
            'hr.employees_active',
            'hr.leave_pending',

            // Meetings & Documents
            'meetings.scheduled',
            'meetings.actions_open',
            'documents.awaiting_review',
            'documents.expiring',

            // Task / Work panels
            'panel.my_work',
            'panel.deadlines',
            'panel.attention',

            // Domain panels
            'panel.crm_recent_leads',
            'panel.crm_followups',
            'panel.hr_pending_leaves',
            'panel.notifications',
            'panel.activity',

            // Charts
            'panel.chart_tasks',
            'panel.chart_tickets',
            'panel.chart_weekly',
            'panel.team_performance',
        ];

        $result = [];
        foreach ($priorityOrder as $key) {
            if (in_array($key, $allowed, true)) {
                $result[] = $key;
            }
        }

        foreach ($allowed as $key) {
            if (!in_array($key, $result, true)) {
                $result[] = $key;
            }
        }

        return $result;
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
            fn($key) => is_string($key) && in_array($key, $allowed, true),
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
            ? DashboardLayout::query()->create(['owner_type' => DashboardLayout::DEFAULT , 'user_id' => null] + $values)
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
