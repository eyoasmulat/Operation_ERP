<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Services\Employees\EmployeeLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeTrainingController extends Controller
{
    public function store(Request $request, EmployeeProfile $employee, EmployeeLifecycleService $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(EmployeeTrainingRecord::KINDS)],
            'title' => ['required', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:255'],
            'completed_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:completed_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($data, $employee, $request, $lifecycle): void {
            $record = EmployeeTrainingRecord::query()->create([...$data, 'employee_profile_id' => $employee->id, 'created_by' => $request->user()->id]);

            $lifecycle->logEvent($employee->id, 'training.added', $request->user(), ['kind' => $record->kind, 'title' => $record->title]);
        });

        return back()->with('status', 'Record added.');
    }

    public function destroy(Request $request, EmployeeProfile $employee, EmployeeTrainingRecord $trainingRecord, EmployeeLifecycleService $lifecycle): RedirectResponse
    {
        DB::transaction(function () use ($employee, $trainingRecord, $request, $lifecycle): void {
            $trainingRecord->delete();

            $lifecycle->logEvent($employee->id, 'training.removed', $request->user(), ['kind' => $trainingRecord->kind, 'title' => $trainingRecord->title]);
        });

        return back()->with('status', 'Record removed. It is kept in the history.');
    }
}
