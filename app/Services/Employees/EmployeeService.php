<?php

namespace App\Services\Employees;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class EmployeeService
{
    public const SENSITIVE_FIELDS = ['date_of_birth', 'home_address'];

    private const FIELDS = [
        'employee_number', 'full_name', 'work_email', 'phone', 'job_title', 'employment_status',
        'reporting_manager_id', 'start_date', 'end_date', 'skills',
    ];

    public function __construct(
        private readonly OrganizationalUnitService $units,
        private readonly IdSequenceService $ids,
        private readonly OperationalNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): EmployeeProfile
    {
        $this->assertManagerIsValid(null, $data['reporting_manager_id'] ?? null);

        $profile = DB::transaction(function () use ($data, $actor): EmployeeProfile {
            // Left blank, the number comes from the shared ID sequence (released again if the save fails).
            if (trim((string) ($data['employee_number'] ?? '')) === '') {
                $data['employee_number'] = $this->ids->next('employee');
            }

            $profile = new EmployeeProfile(Arr::only($data, [...self::FIELDS, ...self::SENSITIVE_FIELDS]));
            $profile->save();

            if (! empty($data['organizational_unit_id'])) {
                $this->units->assignPrimaryUnit($profile, OrganizationalUnit::query()->findOrFail($data['organizational_unit_id']), $actor);
            }

            return $profile;
        });

        $this->notifier->employeeCreated($profile);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(EmployeeProfile $profile, array $data, ?User $actor = null): EmployeeProfile
    {
        if (array_key_exists('reporting_manager_id', $data)) {
            $this->assertManagerIsValid($profile, $data['reporting_manager_id']);
        }

        return DB::transaction(function () use ($profile, $data, $actor): EmployeeProfile {
            $profile->fill(Arr::only($data, [...self::FIELDS, ...self::SENSITIVE_FIELDS]))->save();

            if (array_key_exists('organizational_unit_id', $data)) {
                $new = empty($data['organizational_unit_id']) ? null : (int) $data['organizational_unit_id'];
                $current = $profile->organizational_unit_id === null ? null : (int) $profile->organizational_unit_id;

                if ($new !== $current) {
                    $this->units->assignPrimaryUnit($profile, $new === null ? null : OrganizationalUnit::query()->findOrFail($new), $actor);
                }
            }

            return $profile;
        });
    }

    public function archive(EmployeeProfile $profile): void
    {
        $profile->delete();
    }

    public function restore(EmployeeProfile $profile): void
    {
        $profile->restore();
    }

    /**
     * The reporting line must exist, must not include archived people, and must never loop.
     */
    private function assertManagerIsValid(?EmployeeProfile $employee, int|string|null $managerId): void
    {
        if ($managerId === null || $managerId === '') {
            return;
        }

        $manager = EmployeeProfile::query()->find($managerId);

        if ($manager === null) {
            throw new InvalidArgumentException('The chosen manager does not exist or has been archived.');
        }

        $seen = [];
        $cursor = $manager;

        while ($cursor !== null) {
            if ($employee !== null && (int) $cursor->getKey() === (int) $employee->getKey()) {
                throw new InvalidArgumentException('That would make someone their own manager, directly or through the reporting line.');
            }

            if (isset($seen[$cursor->getKey()])) {
                break;
            }

            $seen[$cursor->getKey()] = true;
            $cursor = $cursor->reporting_manager_id === null
                ? null
                : EmployeeProfile::withTrashed()->find($cursor->reporting_manager_id);
        }
    }
}
