<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Services\Crm\SchoolOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolKycController extends Controller
{
    public function __construct(
        private readonly SchoolOnboardingService $service,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $schools = CrmSchool::query()
            ->accessibleBy($request->user(), 'crm_customers.view')
            ->get(['id', 'kyc_status']);

        return Inertia::render('crm/schools/kyc', [
            'filters' => [
                'kyc_status' => (string) $request->query('kyc_status', ''),
            ],
            'stats' => [
                ['label' => 'Not Sent', 'value' => $schools->where('kyc_status', 'not_sent')->count()],
                ['label' => 'KYC Sent (Awaiting School)', 'value' => $schools->where('kyc_status', 'sent')->count()],
                ['label' => 'KYC Received (To Verify)', 'value' => $schools->where('kyc_status', 'received')->count()],
                ['label' => 'Verified', 'value' => $schools->where('kyc_status', 'verified')->count()],
            ],
        ]);
    }

    public function send(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $this->service->sendKyc($school, $request->user());

        return back()->with('success', 'KYC marked as requested / sent.');
    }

    public function submit(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $data = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string'],
            'bank_manager_name' => ['nullable', 'string', 'max:255'],
            'bank_manager_phone' => ['nullable', 'string', 'max:64'],
            'bank_manager_branch_name' => ['nullable', 'string', 'max:255'],
            'district_name' => ['nullable', 'string', 'max:255'],
            'district_manager_name' => ['nullable', 'string', 'max:255'],
            'district_manager_phone' => ['nullable', 'string', 'max:64'],
            'total_student_count' => ['nullable', 'integer', 'min:0'],
            'grade_from' => ['nullable', 'string', 'max:32'],
            'grade_to' => ['nullable', 'string', 'max:32'],
            'kyc_notes' => ['nullable', 'string'],
            'branches' => ['nullable', 'array'],
            'branches.*.name' => ['required_with:branches', 'string', 'max:255'],
            'branches.*.address' => ['nullable', 'string'],
            'branches.*.contact_name' => ['nullable', 'string', 'max:255'],
            'branches.*.contact_phone' => ['nullable', 'string', 'max:64'],
            'branches.*.student_count' => ['nullable', 'integer', 'min:0'],
            'branches.*.grade_from' => ['nullable', 'string', 'max:32'],
            'branches.*.grade_to' => ['nullable', 'string', 'max:32'],
        ]);

        $this->service->submitKyc($school, $data, $request->user());

        return back()->with('success', 'KYC details and branches recorded.');
    }

    public function verify(Request $request, CrmSchool $school): RedirectResponse
    {
        $this->authorize('update', $school);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->service->verifyKyc($school, $data['notes'] ?? null, $request->user());

        return back()->with('success', 'School KYC verified and onboarding stage updated.');
    }
}
