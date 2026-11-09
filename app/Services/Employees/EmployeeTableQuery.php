<?php

namespace App\Services\Employees;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EmployeeTableQuery
{
    /**
     * @return Builder<EmployeeProfile>
     */
    public function baseQuery(User $actor): Builder
    {
        return EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->with(['organizationalUnit:id,name', 'manager:id,full_name'])
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<EmployeeProfile>  $query
     * @param  array{
     *     status?: ?string,
     *     unit?: ?int,
     *     archived?: bool
     * }  $filters
     * @return Builder<EmployeeProfile>
     */
    public function applyFilters(Builder $query, array $filters, User $actor): Builder
    {
        $archived = ($filters['archived'] ?? false) && $actor->can('employees.delete');

        if ($archived) {
            $query->onlyTrashed();
        }

        if (! empty($filters['status'])) {
            $query->where('employment_status', $filters['status']);
        }

        if (! empty($filters['unit'])) {
            $query->where('organizational_unit_id', $filters['unit']);
        }

        return $query;
    }

    /**
     * @param  Builder<EmployeeProfile>  $query
     * @return Builder<EmployeeProfile>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(full_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(employee_number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(work_email, \'\')) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(job_title, \'\')) LIKE ?', [$like]);
        });
    }
}
