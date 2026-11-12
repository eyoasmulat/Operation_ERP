<?php
namespace App\Http\Controllers\Hr;
use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\JobTitle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class JobTitleController extends Controller
{
    /**
     * Display the Job Titles page.
     */
    public function index()
    {
        return Inertia::render('hr/job-titles/index');
    }

    /**
     * Return Job Titles data for Yajra DataTable.
     */
    public function data(Request $request)
    {
        $query = JobTitle::query()
            ->select([
                'id',
                'name',
                'description',
                'is_active',
                'created_at',
            ]);

        return DataTables::eloquent($query)
            ->addColumn('status', function (JobTitle $jobTitle) {
                if ($jobTitle->is_active) {
                    return '<span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">Active</span>';
                }

                return '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">Inactive</span>';
            })
            ->addColumn('actions', function (JobTitle $jobTitle) {
                $id = $jobTitle->id;
                $name = e($jobTitle->name);
                $description = e($jobTitle->description ?? '');
                $isActive = $jobTitle->is_active ? '1' : '0';

                return <<<HTML
                    <button
                        type="button"
                        data-action="row-menu"
                        data-id="{$id}"
                        data-name="{$name}"
                        data-description="{$description}"
                        data-is-active="{$isActive}"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-md hover:bg-muted"
                        aria-label="Job title actions"
                    >
                        <span class="text-lg font-bold">⋮</span>
                    </button>
                HTML;
            })
            ->rawColumns(['status', 'actions'])
            ->toJson();
    }

    /**
     * Create a new Job Title.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:job_titles,name',
            ],
            'description' => [
                'nullable',
                'string',
            ],
        ]);

        JobTitle::create([
            ...$validated,
            'is_active' => true,
        ]);

        return back()->with(
            'success',
            'Job title created successfully.'
        );
    }

    /**
     * Update an existing Job Title.
     */
    public function update(Request $request, JobTitle $jobTitle)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('job_titles', 'name')->ignore($jobTitle->id),
            ],
            'description' => [
                'nullable',
                'string',
            ],
        ]);

        $jobTitle->update($validated);

        return back()->with(
            'success',
            'Job title updated successfully.'
        );
    }

    /**
     * Activate or deactivate a Job Title.
     */
    public function toggleStatus(JobTitle $jobTitle)
    {
        // Allow activation without checking employee assignments.
        if (! $jobTitle->is_active) {
            $jobTitle->update([
                'is_active' => true,
            ]);

            return back()->with(
                'success',
                'Job title activated successfully.'
            );
        }

        // Check whether any existing employee uses this job title.
        $employeeCount = EmployeeProfile::query()
            ->where('job_title', $jobTitle->name)
            ->count();

        // Do not allow deactivation while employees are assigned.
        if ($employeeCount > 0) {
            return back()->with(
                'error',
                "Cannot deactivate '{$jobTitle->name}'. {$employeeCount} employee(s) are currently assigned to this job title. Reassign those employees first."
            );
        }

        $jobTitle->update([
            'is_active' => false,
        ]);

        return back()->with(
            'success',
            'Job title deactivated successfully.'
        );
    }
}
