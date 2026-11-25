<?php

namespace App\Reports;

use App\Models\OrganizationalUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/** Everything a report needs to know about who runs it and with which filters. */
final class ReportContext
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'last_week' => 'Last week',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30_days' => 'Last 30 days',
        'next_30_days' => 'Next 30 days',
        'this_quarter' => 'This quarter',
        'this_year' => 'This year',
        'all' => 'All dates',
        'custom' => 'Custom range',
    ];

    /**
     * @param  list<int>|null  $unitIds  the chosen unit and everything below it
     */
    public function __construct(
        public readonly User $user,
        public readonly CarbonImmutable $today,
        public readonly string $preset,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
        public readonly ?int $unitId,
        public readonly ?array $unitIds,
        public readonly ?int $projectId,
        public readonly ?int $userId,
        public readonly int $limit,
        public readonly ?string $taskStatus = null,
        public readonly ?string $ticketPriority = null,
        public readonly ?string $ticketStatus = null,
        public readonly ?int $ticketCategoryId = null,
        public readonly ?string $ticketWorkflowArea = null,
        public readonly ?string $meetingStatus = null,
        public readonly ?string $meetingType = null,
        public readonly ?string $actionItemStatus = null,
        public readonly ?string $commitmentStatus = null,
        public readonly ?string $carryOverStatus = null,
        public readonly ?string $deliveryHealth = null,
        public readonly ?string $milestoneStatus = null,
        public readonly ?string $milestoneOutcome = null,
        public readonly ?int $pipelineStageId = null,
        public readonly ?string $dealStatus = null,
        public readonly ?int $leadSourceId = null,
        public readonly ?int $organizationId = null,
        public readonly ?string $schoolStage = null,
        public readonly ?string $schoolStatus = null,
        public readonly ?string $kycStatus = null,
        public readonly ?int $schoolTypeId = null,
        public readonly ?string $checklistStatus = null,
        public readonly ?string $district = null,
        public readonly ?int $campaignId = null,
        public readonly ?string $contractStatus = null,
        public readonly ?string $timesheetStatus = null,
        public readonly ?string $documentStatus = null,
        public readonly ?string $confidentiality = null,
        public readonly ?string $campaignStatus = null,
        public readonly ?string $projectStatus = null,
    ) {
    }

    /** @param  array<string, mixed>  $input */
    public static function make(User $user, Report $report, array $input, int $limit): self
    {
        $today = CarbonImmutable::parse(now()->toDateString());
        $filters = $report->filters();
        $preset = $report->defaultPreset();
        $from = null;
        $to = null;

        if (in_array('date', $filters, true)) {
            $from = $to = self::parseDate($input['date'] ?? null) ?? $today;
            $preset = 'custom';
        } elseif (in_array('period', $filters, true)) {
            $candidate = (string) ($input['preset'] ?? '');

            // If explicit from/to dates are provided, treat as custom range
            if (!empty($input['from']) || !empty($input['to'])) {
                $preset = 'custom';
            } elseif (array_key_exists($candidate, self::PRESETS)) {
                $preset = $candidate;
            } else {
                $preset = $report->defaultPreset();
            }

            if ($preset === 'custom') {
                [$defaultFrom, $defaultTo] = self::range($report->defaultPreset() === 'custom' ? 'this_month' : $report->defaultPreset(), $today);
                $from = self::parseDate($input['from'] ?? null) ?? $defaultFrom;
                $to = self::parseDate($input['to'] ?? null) ?? $defaultTo;

                if ($from !== null && $to !== null && $from->greaterThan($to)) {
                    [$from, $to] = [$to, $from];
                }
            } else {
                [$from, $to] = self::range($preset, $today);
            }
        }

        $unitId = in_array('unit', $filters, true) ? self::parseId($input['unit_id'] ?? null) : null;
        $unitIds = $unitId === null ? null : array_values(array_map('intval', OrganizationalUnit::expandWithDescendants([$unitId])));
        $taskStatus = in_array('task_status', $filters, true) && !empty($input['task_status']) ? (string) $input['task_status'] : null;
        $ticketPriority = in_array('ticket_priority', $filters, true) && !empty($input['ticket_priority']) ? (string) $input['ticket_priority'] : null;
        $ticketStatus = in_array('ticket_status', $filters, true) && !empty($input['ticket_status']) ? (string) $input['ticket_status'] : null;
        $ticketCategoryId = in_array('ticket_category', $filters, true) ? self::parseId($input['ticket_category_id'] ?? null) : null;
        $ticketWorkflowArea = in_array('workflow_area', $filters, true) && !empty($input['workflow_area']) ? (string) $input['workflow_area'] : null;
        $meetingStatus = in_array('meeting_status', $filters, true) && !empty($input['meeting_status']) ? (string) $input['meeting_status'] : null;
        $meetingType = in_array('meeting_type', $filters, true) && !empty($input['meeting_type']) ? (string) $input['meeting_type'] : null;
        $actionItemStatus = in_array('action_item_status', $filters, true) && !empty($input['action_item_status']) ? (string) $input['action_item_status'] : null;
        $commitmentStatus = in_array('commitment_status', $filters, true) && !empty($input['commitment_status']) ? (string) $input['commitment_status'] : null;
        $carryOverStatus = in_array('carry_over_status', $filters, true) && !empty($input['carry_over_status']) ? (string) $input['carry_over_status'] : null;
        $deliveryHealth = in_array('delivery_health', $filters, true) && !empty($input['delivery_health']) ? (string) $input['delivery_health'] : null;
        $milestoneStatus = in_array('milestone_status', $filters, true) && !empty($input['milestone_status']) ? (string) $input['milestone_status'] : null;
        $milestoneOutcome = in_array('milestone_outcome', $filters, true) && !empty($input['milestone_outcome']) ? (string) $input['milestone_outcome'] : null;
        $pipelineStageId = in_array('pipeline_stage', $filters, true) ? self::parseId($input['pipeline_stage_id'] ?? null) : null;
        $dealStatus = in_array('deal_status', $filters, true) && !empty($input['deal_status']) ? (string) $input['deal_status'] : null;
        $leadSourceId = in_array('lead_source', $filters, true) ? self::parseId($input['lead_source_id'] ?? null) : null;
        $organizationId = in_array('organization', $filters, true) ? self::parseId($input['organization_id'] ?? null) : null;
        $schoolStage = in_array('school_stage', $filters, true) && !empty($input['school_stage']) ? (string) $input['school_stage'] : null;
        $schoolStatus = in_array('school_status', $filters, true) && !empty($input['school_status']) ? (string) $input['school_status'] : null;
        $kycStatus = in_array('kyc_status', $filters, true) && !empty($input['kyc_status']) ? (string) $input['kyc_status'] : null;
        $schoolTypeId = in_array('school_type', $filters, true) ? self::parseId($input['school_type_id'] ?? null) : null;
        $checklistStatus = in_array('checklist_status', $filters, true) && !empty($input['checklist_status']) ? (string) $input['checklist_status'] : null;
        $district = in_array('district', $filters, true) && !empty($input['district']) ? (string) $input['district'] : null;
        $campaignId = in_array('campaign', $filters, true) ? self::parseId($input['campaign_id'] ?? null) : null;
        $contractStatus = in_array('contract_status', $filters, true) && !empty($input['contract_status']) ? (string) $input['contract_status'] : null;
        $timesheetStatus = in_array('timesheet_status', $filters, true) && !empty($input['timesheet_status']) ? (string) $input['timesheet_status'] : null;
        $documentStatus = in_array('document_status', $filters, true) && !empty($input['document_status']) ? (string) $input['document_status'] : null;
        $confidentiality = in_array('confidentiality', $filters, true) && !empty($input['confidentiality']) ? (string) $input['confidentiality'] : null;
        $campaignStatus = in_array('campaign_status', $filters, true) && !empty($input['campaign_status']) ? (string) $input['campaign_status'] : null;
        $projectStatus = in_array('project_status', $filters, true) && !empty($input['project_status']) ? (string) $input['project_status'] : null;

        return new self(
            user: $user,
            today: $today,
            preset: $preset,
            from: $from,
            to: $to,
            unitId: $unitId,
            unitIds: $unitIds,
            projectId: in_array('project', $filters, true) ? self::parseId($input['project_id'] ?? null) : null,
            userId: in_array('user', $filters, true) ? self::parseId($input['user_id'] ?? null) : null,
            limit: $limit,
            taskStatus: $taskStatus,
            ticketPriority: $ticketPriority,
            ticketStatus: $ticketStatus,
            ticketCategoryId: $ticketCategoryId,
            ticketWorkflowArea: $ticketWorkflowArea,
            meetingStatus: $meetingStatus,
            meetingType: $meetingType,
            actionItemStatus: $actionItemStatus,
            commitmentStatus: $commitmentStatus,
            carryOverStatus: $carryOverStatus,
            deliveryHealth: $deliveryHealth,
            milestoneStatus: $milestoneStatus,
            milestoneOutcome: $milestoneOutcome,
            pipelineStageId: $pipelineStageId,
            dealStatus: $dealStatus,
            leadSourceId: $leadSourceId,
            organizationId: $organizationId,
            schoolStage: $schoolStage,
            schoolStatus: $schoolStatus,
            kycStatus: $kycStatus,
            schoolTypeId: $schoolTypeId,
            checklistStatus: $checklistStatus,
            district: $district,
            campaignId: $campaignId,
            contractStatus: $contractStatus,
            timesheetStatus: $timesheetStatus,
            documentStatus: $documentStatus,
            confidentiality: $confidentiality,
            campaignStatus: $campaignStatus,
            projectStatus: $projectStatus,
        );
    }

    /** The same context without unit / project / person filters (used to fill the filter lists). */
    public function neutral(): self
    {
        return new self(
            user: $this->user,
            today: $this->today,
            preset: $this->preset,
            from: $this->from,
            to: $this->to,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: $this->limit,
        );
    }

    public function hasPeriod(): bool
    {
        return $this->from !== null && $this->to !== null;
    }

    public function fromDate(): ?string
    {
        return $this->from?->toDateString();
    }

    public function toDate(): ?string
    {
        return $this->to?->toDateString();
    }

    public function fromTs(): ?string
    {
        return $this->from?->format('Y-m-d') . ' 00:00:00';
    }

    public function toTs(): ?string
    {
        return $this->to?->format('Y-m-d') . ' 23:59:59';
    }

    public function todayDate(): string
    {
        return $this->today->toDateString();
    }

    /** Number of days in the period, at least 1. */
    public function periodDays(): int
    {
        if (!$this->hasPeriod()) {
            return 1;
        }

        return max(1, (int) round($this->from->diffInDays($this->to, true)) + 1);
    }

    /**
     * The period of the same length directly before this one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function previousPeriod(): ?array
    {
        if (!$this->hasPeriod()) {
            return null;
        }

        $days = $this->periodDays();
        $end = $this->from->subDay();

        return [$end->subDays($days - 1), $end];
    }

    public function periodLabel(): string
    {
        if (!$this->hasPeriod()) {
            return 'All dates';
        }

        return $this->from->equalTo($this->to)
            ? $this->from->format('D j M Y')
            : $this->from->format('j M Y') . ' – ' . $this->to->format('j M Y');
    }

    /** Restrict a date column (or a timestamp column) to the period. */
    public function applyPeriod(Builder $query, string $column, bool $timestamp = false): Builder
    {
        if (!$this->hasPeriod()) {
            return $query;
        }

        return $timestamp
            ? $query->where($column, '>=', $this->fromTs())->where($column, '<=', $this->toTs())
            : $query->where($column, '>=', $this->fromDate())->where($column, '<=', $this->toDate());
    }

    /** @return array<string, mixed> */
    public function toFilterArray(): array
    {
        return [
            'preset' => $this->preset,
            'from' => $this->fromDate(),
            'to' => $this->toDate(),
            'date' => $this->fromDate(),
            'unit_id' => $this->unitId,
            'project_id' => $this->projectId,
            'user_id' => $this->userId,
            'task_status' => $this->taskStatus,
            'ticket_priority' => $this->ticketPriority,
            'ticket_status' => $this->ticketStatus,
            'ticket_category_id' => $this->ticketCategoryId,
            'workflow_area' => $this->ticketWorkflowArea,
            'meeting_status' => $this->meetingStatus,
            'meeting_type' => $this->meetingType,
            'action_item_status' => $this->actionItemStatus,
            'commitment_status' => $this->commitmentStatus,
            'carry_over_status' => $this->carryOverStatus,
            'delivery_health' => $this->deliveryHealth,
            'milestone_status' => $this->milestoneStatus,
            'milestone_outcome' => $this->milestoneOutcome,
            'pipeline_stage_id' => $this->pipelineStageId,
            'deal_status' => $this->dealStatus,
            'lead_source_id' => $this->leadSourceId,
            'organization_id' => $this->organizationId,
            'school_stage' => $this->schoolStage,
            'school_status' => $this->schoolStatus,
            'kyc_status' => $this->kycStatus,
            'school_type_id' => $this->schoolTypeId,
            'checklist_status' => $this->checklistStatus,
            'district' => $this->district,
            'campaign_id' => $this->campaignId,
            'contract_status' => $this->contractStatus,
            'timesheet_status' => $this->timesheetStatus,
            'document_status' => $this->documentStatus,
            'confidentiality' => $this->confidentiality,
            'campaign_status' => $this->campaignStatus,
            'project_status' => $this->projectStatus,
        ];
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    public static function range(string $preset, CarbonImmutable $t): array
    {
        return match ($preset) {
            'today' => [$t, $t],
            'yesterday' => [$t->subDay(), $t->subDay()],
            'this_week' => [$t->startOfWeek(CarbonInterface::MONDAY), $t->endOfWeek(CarbonInterface::SUNDAY)->startOfDay()],
            'last_week' => [
                $t->subWeek()->startOfWeek(CarbonInterface::MONDAY),
                $t->subWeek()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ],
            'last_month' => [
                $t->subMonthNoOverflow()->startOfMonth(),
                $t->subMonthNoOverflow()->endOfMonth()->startOfDay(),
            ],
            'last_30_days' => [$t->subDays(29), $t],
            'next_30_days' => [$t, $t->addDays(29)],
            'this_quarter' => [$t->startOfQuarter(), $t->endOfQuarter()->startOfDay()],
            'this_year' => [$t->startOfYear(), $t->endOfYear()->startOfDay()],
            'all' => [null, null],
            default => [$t->startOfMonth(), $t->endOfMonth()->startOfDay()],
        };
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function parseId(mixed $value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0 ? (int) $value : null;
    }
}
