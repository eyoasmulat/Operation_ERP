<?php

namespace App\Services\Dashboard;

use App\Authorization\AccessResolver;
use App\Authorization\UnitLeadScope;
use App\Events\DashboardInvalidated;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WeeklyCommitment;
use Illuminate\Database\Eloquent\Model;

final class DashboardRealtime
{
    private const DASHBOARD_PERMISSIONS = [
        'tasks.view',
        'projects.view',
        'tickets.view',
        'weekly_plans.view',
        'weekly_plans.approve_plan',
        'weekly_plans.review_commitment',
        'crm_leads.view',
        'crm_opportunities.view',
        'crm_activities.view',
        'employees.view',
        'leave.view',
        'leave.approve',
        'meetings.view',
        'documents.view',
        'inventory.items_view',
        'procurement_requisitions.view',
        'procurement_requisitions.approve',
        'procurement_orders.view',
    ];

    private const USER_FOREIGN_KEYS = [
        'user_id',
        'assignee_user_id',
        'owner_user_id',
        'lead_user_id',
        'reporter_user_id',
        'reviewer_user_id',
        'created_by',
        'updated_by',
        'requested_by_user_id',
        'approved_by',
        'reviewed_by',
    ];

    public function __construct(
        private readonly AccessResolver $access,
        private readonly UnitLeadScope $leadScope,
    ) {}

    /**
     * Private channels the given viewer is authorized to subscribe to for live dashboard nudges.
     *
     * @return list<string>
     */
    public function channelsFor(User $user): array
    {
        $channels = ['dashboard.user.'.$user->getKey()];

        foreach ($this->allowedUnitIds($user) as $unitId) {
            $channels[] = 'dashboard.unit.'.$unitId;
        }

        if ($this->canListenGlobal($user)) {
            $channels[] = 'dashboard.global';
        }

        return array_values(array_unique($channels));
    }

    public function canListenUnit(User $user, int $unitId): bool
    {
        if ($this->canListenGlobal($user)) {
            return true;
        }

        return in_array($unitId, $this->allowedUnitIds($user), true);
    }

    public function canListenGlobal(User $user): bool
    {
        foreach (self::DASHBOARD_PERMISSIONS as $permission) {
            if ($this->access->reach($user, $permission)->unrestricted) {
                return true;
            }
        }

        return false;
    }

    public function invalidateForModel(Model $model, string $domain): void
    {
        $unitIds = [];
        $userIds = [];

        $directUnit = $model->getAttribute('organizational_unit_id');
        if (is_numeric($directUnit) && (int) $directUnit > 0) {
            $unitIds[] = (int) $directUnit;
        }

        if ($model instanceof WeeklyCommitment && $model->weekly_plan_id !== null) {
            $plan = $model->relationLoaded('plan') ? $model->plan : $model->plan()->first(['id', 'organizational_unit_id', 'owner_user_id', 'reviewer_user_id']);
            if ($plan !== null) {
                if ($plan->organizational_unit_id !== null) {
                    $unitIds[] = (int) $plan->organizational_unit_id;
                }
                if ($plan->owner_user_id !== null) {
                    $userIds[] = (int) $plan->owner_user_id;
                }
                if ($plan->reviewer_user_id !== null) {
                    $userIds[] = (int) $plan->reviewer_user_id;
                }
            }
        }

        if ($model instanceof LeaveRequest && $model->employee_profile_id !== null) {
            $emp = $model->relationLoaded('employee')
                ? $model->employee
                : EmployeeProfile::withTrashed()->find($model->employee_profile_id, ['id', 'user_id', 'organizational_unit_id']);
            if ($emp !== null) {
                if ($emp->organizational_unit_id !== null) {
                    $unitIds[] = (int) $emp->organizational_unit_id;
                }
                if ($emp->user_id !== null) {
                    $userIds[] = (int) $emp->user_id;
                }
            }
        }

        foreach (self::USER_FOREIGN_KEYS as $column) {
            $val = $model->getAttribute($column);
            if (is_numeric($val) && (int) $val > 0) {
                $userIds[] = (int) $val;
            }
        }

        $this->dispatchInvalidation($domain, $unitIds, $userIds);
    }

    /**
     * @param  list<int>  $unitIds
     * @param  list<int>  $userIds
     */
    public function dispatchInvalidation(string $domain, array $unitIds = [], array $userIds = []): void
    {
        $channels = ['dashboard.global'];

        if ($unitIds !== []) {
            foreach (OrganizationalUnit::expandWithAncestors($unitIds) as $id) {
                $channels[] = 'dashboard.unit.'.(int) $id;
            }
        }

        foreach ($userIds as $id) {
            if ((int) $id > 0) {
                $channels[] = 'dashboard.user.'.(int) $id;
            }
        }

        $channels = array_values(array_unique($channels));

        rescue(fn () => event(new DashboardInvalidated($domain, $channels)), null, true);
    }

    /** @return list<int> */
    private function allowedUnitIds(User $user): array
    {
        $unitIds = [];

        $employeeId = EmployeeProfile::query()
            ->where('user_id', $user->getKey())
            ->value('id');

        if ($employeeId !== null) {
            $memberUnits = OrganizationalMembership::query()
                ->where('employee_profile_id', $employeeId)
                ->whereNull('ended_at')
                ->pluck('organizational_unit_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            array_push($unitIds, ...$memberUnits);
        }

        $ledUnits = $this->leadScope->ledUnitIds($user);
        if ($ledUnits !== []) {
            array_push($unitIds, ...OrganizationalUnit::expandWithDescendants($ledUnits));
        }

        return array_values(array_unique($unitIds));
    }
}
