<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Models\LeadSource;
use App\Models\Lookup;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SchoolDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->authorize('viewAny', CrmSchool::class);

        $user = $request->user();
        $baseQuery = CrmSchool::query()->accessibleBy($user, 'crm_customers.view');

        $schools = (clone $baseQuery)
            ->with(['schoolType:id,name,color', 'leadSource:id,name', 'salesOwner:id,name', 'implementationOwner:id,name', 'checklistItems'])
            ->get();

        $totalSchools = $schools->count();
        $activeGoLive = $schools->filter(fn (CrmSchool $s) => $s->status === 'active' || $s->onboarding_stage === 'go_live')->count();
        $inOnboarding = $schools->filter(fn (CrmSchool $s) => $s->status === 'onboarding' && $s->onboarding_stage !== 'go_live')->count();
        $kycReceived = $schools->where('kyc_status', 'received')->count();
        $kycSent = $schools->where('kyc_status', 'sent')->count();
        $totalStudents = (int) $schools->sum('total_student_count');

        $overdueSchoolsList = $schools
            ->filter(fn (CrmSchool $s) => $s->isOverdue())
            ->map(function (CrmSchool $school): array {
                $today = now()->toDateString();
                $overdueItems = $school->checklistItems
                    ->whereNotIn('status', ['completed', 'skipped'])
                    ->filter(fn ($item) => $item->due_date !== null && $item->due_date->toDateString() < $today)
                    ->values();

                return [
                    'id' => $school->id,
                    'number' => $school->number,
                    'code' => $school->code,
                    'name' => $school->name,
                    'onboarding_stage' => $school->onboarding_stage,
                    'stage_label' => $school->stageLabel(),
                    'overdue_stage_label' => $school->overdueStageLabel() ?? 'Stuck in '.$school->stageLabel().' Overdue',
                    'overdue_items_count' => $overdueItems->count(),
                    'earliest_due_date' => $overdueItems->min(fn ($i) => $i->due_date?->toDateString()),
                    'sales_owner' => $school->salesOwner?->name,
                    'implementation_owner' => $school->implementationOwner?->name,
                ];
            })
            ->values();

        $customerIds = $schools->pluck('customer_id')->filter()->unique()->values()->all();
        $openTicketsCount = $customerIds === []
            ? 0
            : Ticket::query()
                ->whereIn('customer_id', $customerIds)
                ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                ->count();

        $stageMap = CrmSchool::stageLabelMap();
        $schoolsByStage = [];

        foreach ($stageMap as $stageKey => $label) {
            $count = $schools->where('onboarding_stage', $stageKey)->count();
            $schoolsByStage[] = [
                'key' => (string) $stageKey,
                'label' => (string) $label,
                'count' => $count,
                'percent' => $totalSchools > 0 ? (int) round(($count / $totalSchools) * 100) : 0,
            ];
        }

        $statusesConfig = (array) config('crm_schools.statuses', []);
        $schoolsByStatus = [];

        foreach ($statusesConfig as $statusKey => $label) {
            $schoolsByStatus[] = [
                'key' => (string) $statusKey,
                'label' => (string) $label,
                'count' => $schools->where('status', $statusKey)->count(),
            ];
        }

        $schoolTypes = Lookup::query()->where('type', 'school_types')->orderBy('position')->get(['id', 'name', 'color']);
        $schoolsByType = $schoolTypes->map(fn (Lookup $type): array => [
            'id' => $type->id,
            'label' => $type->name,
            'color' => $type->color ?? 'blue',
            'count' => $schools->where('school_type_id', $type->id)->count(),
        ])->values()->all();

        $untypedCount = $schools->whereNull('school_type_id')->count();
        if ($untypedCount > 0) {
            $schoolsByType[] = [
                'id' => 0,
                'label' => 'Unspecified',
                'color' => 'slate',
                'count' => $untypedCount,
            ];
        }

        $leadSources = LeadSource::query()->orderBy('position')->get(['id', 'name']);
        $schoolsByLeadSource = $leadSources
            ->map(fn (LeadSource $source): array => [
                'id' => $source->id,
                'label' => $source->name,
                'count' => $schools->where('lead_source_id', $source->id)->count(),
            ])
            ->filter(fn (array $row) => $row['count'] > 0)
            ->values()
            ->all();

        $goLiveTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->subMonths($i);
            $monthKey = $month->format('Y-m');
            $count = $schools->filter(function (CrmSchool $s) use ($monthKey): bool {
                $date = $s->go_live_at ?? ($s->onboarding_stage === 'go_live' ? $s->updated_at : null);

                return $date !== null && $date->format('Y-m') === $monthKey;
            })->count();

            $goLiveTrend[] = [
                'month' => $month->format('M Y'),
                'count' => $count,
            ];
        }

        return Inertia::render('crm/schools/dashboard', [
            'kpis' => [
                'total_schools' => $totalSchools,
                'active_go_live' => $activeGoLive,
                'in_onboarding' => $inOnboarding,
                'kyc_received' => $kycReceived,
                'kyc_sent' => $kycSent,
                'overdue_stages' => $overdueSchoolsList->count(),
                'open_tickets' => $openTicketsCount,
                'total_students' => $totalStudents,
            ],
            'schoolsByStage' => $schoolsByStage,
            'schoolsByStatus' => $schoolsByStatus,
            'schoolsByType' => $schoolsByType,
            'schoolsByLeadSource' => $schoolsByLeadSource,
            'goLiveTrend' => $goLiveTrend,
            'overdueSchools' => $overdueSchoolsList,
        ]);
    }
}
