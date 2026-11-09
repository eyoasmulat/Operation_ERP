<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchoolExportController extends Controller
{
    public function __invoke(Request $request, SchoolTableController $tableController): StreamedResponse
    {
        $this->authorize('viewAny', CrmSchool::class);

        $query = CrmSchool::query()
            ->accessibleBy($request->user(), 'crm_customers.view')
            ->with([
                'schoolType:id,name',
                'leadSource:id,name',
                'salesOwner:id,name',
                'implementationOwner:id,name',
                'checklistItems',
            ])
            ->withCount('branches');

        $tableController->applyFilters($query, $request);

        if ($request->filled('search')) {
            $tableController->applySearch($query, (string) $request->input('search'));
        }

        $schools = $query->orderByDesc('id')->get();
        $filename = 'crm-schools-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($schools): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Number',
                'School Code',
                'School Name',
                'School Type',
                'Onboarding Stage',
                'Completion %',
                'Status',
                'KYC Status',
                'Students',
                'Branches',
                'Grades',
                'Contact Name',
                'Contact Email',
                'Contact Phone',
                'Bank Branch',
                'Bank Manager',
                'Bank Manager Phone',
                'District',
                'District Manager',
                'District Manager Phone',
                'Sales Owner',
                'Implementation Owner',
            ]);

            foreach ($schools as $school) {
                fputcsv($handle, [
                    $school->number,
                    $school->code,
                    $school->name,
                    $school->schoolType?->name,
                    $school->stageLabel(),
                    $school->progressPercent().'%',
                    $school->status,
                    $school->kyc_status,
                    $school->total_student_count,
                    $school->branches_count,
                    trim(($school->grade_from ?: '').($school->grade_to ? ' - '.$school->grade_to : '')),
                    $school->contact_name,
                    $school->contact_email,
                    $school->contact_phone,
                    $school->bank_manager_branch_name,
                    $school->bank_manager_name,
                    $school->bank_manager_phone,
                    $school->district_name,
                    $school->district_manager_name,
                    $school->district_manager_phone,
                    $school->salesOwner?->name,
                    $school->implementationOwner?->name,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
