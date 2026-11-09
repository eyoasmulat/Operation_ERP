<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LeadAssignmentAgentExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Agent Name',
        'Email',
        'Status',
        'Active Leads',
        'Capacity Limit',
        'Workload %',
    ];

    public function __construct(
        private readonly LeadAssignmentService $assignmentService
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'AgentCapacities';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  User  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var User $u */
        $u = $model;
        $defaultCap = $this->assignmentService->maxActiveLeads();
        $capacity = $u->crmCapacity;
        $maxLeads = $capacity?->max_active_leads ?? $defaultCap;
        $activeCount = (int) ($u->active_leads_count ?? 0);
        $isAvailable = $capacity?->is_available ?? true;

        $status = 'Available';
        if (! $isAvailable) {
            $status = 'Unavailable';
        } elseif ($activeCount >= $maxLeads) {
            $status = 'At Capacity';
        }

        $percent = $maxLeads > 0 ? min(100, (int) round(($activeCount / $maxLeads) * 100)) : 0;

        return [
            $u->name,
            $u->email,
            $status,
            $activeCount,
            $maxLeads,
            "{$percent}%",
        ];
    }
}
