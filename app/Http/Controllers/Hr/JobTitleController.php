<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\JobTitle;
use App\Support\DataTableHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $canManage = (bool) $request->user()?->can('employees.manage_settings');

        return DataTables::eloquent($query)
            ->addColumn('status', function (JobTitle $jobTitle) {
                if ($jobTitle->is_active) {
                    return '<span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">Active</span>';
                }

                return '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">Inactive</span>';
            })

            ->addColumn('actions', function (JobTitle $jobTitle) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }
                $data = [
                    'id' => $jobTitle->id,
                    'name' => $jobTitle->name,
                    'description' => $jobTitle->description ?? '',
                    'is-active' => $jobTitle->is_active ? '1' : '0',
                ];

                $buttons = [];

                // EDIT JOB TITLE
                $editIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    .'<path d="m16 4 4 4"/>'
                    .'<path d="M4 20l4.5-1 11-11a2.12 2.12 0 0 0-3-3l-11 11L4 20Z"/>'
                    .'</svg>';

                $buttons[] = DataTableHtml::iconAction(
                    'job-title-edit',
                    $editIcon,
                    'Edit job title',
                    $data
                );

                // ACTIVATE / DEACTIVATE JOB TITLE
                // Exact deactivation icon used by Organizational Units.
                $statusIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    .'<path d="M18.36 6.64A9 9 0 0 1 20.77 15"/>'
                    .'<path d="M6.16 6.16a9 9 0 1 0 12.68 12.68"/>'
                    .'<path d="M12 2v4"/>'
                    .'<path d="m2 2 20 20"/>'
                    .'</svg>';

                if ($jobTitle->is_active) {
                    $buttons[] = DataTableHtml::iconAction(
                        'job-title-deactivate',
                        $statusIcon,
                        'Deactivate job title',
                        $data,
                        'danger'
                    );
                } else {
                    $buttons[] = DataTableHtml::iconAction(
                        'job-title-activate',
                        $statusIcon,
                        'Activate job title',
                        $data,
                        'success'
                    );
                }

                return DataTableHtml::actions($buttons);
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

        DB::transaction(function () use ($jobTitle, $validated): void {
            $previousName = $jobTitle->name;

            $jobTitle->update($validated);

            if ($previousName !== $validated['name']) {
                EmployeeProfile::query()
                    ->where('job_title', $previousName)
                    ->update(['job_title' => $validated['name']]);
            }
        });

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
