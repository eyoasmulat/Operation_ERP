<?php

namespace App\Services\Dashboard;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\LeadStatus;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Procurement\RequisitionStatus;
use App\Enums\TransferStatus;
use App\Models\Activity;
use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\Opportunity;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Services\Documents\DocumentAccess;
use Illuminate\Database\Eloquent\Builder;

final class ModuleMetrics
{
    public function __construct(private readonly StatusSemantics $s) {}

    public function register(MetricRegistry $r): void
    {
        $notFiltered = 'Not narrowed by the department or "only mine" filters';

        $r->register(new Metric(
            'crm.new_leads',
            'New CRM leads',
            'CRM',
            'crm_leads.view',
            '/crm/leads',
            fn (DashboardContext $c) => Lead::query()->accessibleBy($c->user, 'crm_leads.view')->where('status', LeadStatus::New->value),
            ['status' => LeadStatus::New->value],
            carriesMine: false,
            carriesUnit: false,
            tone: 'primary',
            hint: $notFiltered
        ));

        $r->register(new Metric(
            'crm.leads_qualified',
            'Qualified CRM leads',
            'CRM',
            'crm_leads.view',
            '/crm/leads',
            fn (DashboardContext $c) => Lead::query()->accessibleBy($c->user, 'crm_leads.view')->where('status', LeadStatus::Qualified->value),
            ['status' => LeadStatus::Qualified->value],
            carriesMine: false,
            carriesUnit: false,
            tone: 'success',
            hint: $notFiltered
        ));

        $r->register(new Metric(
            'crm.opportunities_open',
            'Open CRM opportunities',
            'CRM',
            'crm_opportunities.view',
            '/crm/opportunities',
            fn (DashboardContext $c) => Opportunity::query()->accessibleBy($c->user, 'crm_opportunities.view')->whereNull('won_at')->whereNull('lost_at'),
            ['status' => 'open'],
            carriesMine: false,
            carriesUnit: false,
            tone: 'primary',
            hint: $notFiltered
        ));

        $r->register(new Metric(
            'crm.followups_open',
            'Open CRM follow-ups',
            'CRM',
            'crm_activities.view',
            '/crm/activities',
            fn (DashboardContext $c) => Activity::query()->accessibleBy($c->user, 'crm_activities.view')
                ->where('type', ActivityType::FollowUp->value)
                ->where('status', ActivityStatus::Open->value),
            ['status' => ActivityStatus::Open->value, 'type' => ActivityType::FollowUp->value],
            carriesMine: false,
            carriesUnit: false,
            tone: 'warning',
            hint: $notFiltered
        ));

        $r->register(new Metric(
            'crm.followups_overdue',
            'Overdue CRM follow-ups',
            'CRM',
            'crm_activities.view',
            '/crm/activities',
            fn (DashboardContext $c) => Activity::query()->accessibleBy($c->user, 'crm_activities.view')
                ->where('type', ActivityType::FollowUp->value)
                ->where('status', ActivityStatus::Open->value)
                ->where('due_at', '<', now()),
            ['status' => ActivityStatus::Open->value, 'type' => ActivityType::FollowUp->value],
            carriesMine: false,
            carriesUnit: false,
            tone: 'danger',
            hint: $notFiltered.'. The list is sorted by due date, so overdue ones come first'
        ));

        $r->register(new Metric(
            'hr.leave_pending',
            'Leave requests pending',
            'HR',
            'leave.view',
            '/leave',
            function (DashboardContext $c): Builder {
                $q = LeaveRequest::query()
                    ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($c->user, 'leave.view'))
                    ->where('status', LeaveRequest::PENDING);

                if ($c->unitId !== null) {
                    $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $c->unitId));
                }

                return $q;
            },
            ['status' => LeaveRequest::PENDING],
            carriesMine: false,
            tone: 'primary'
        ));

        $r->register(new Metric(
            'hr.employees_active',
            'Active employees',
            'HR',
            'employees.view',
            '/employees',
            function (DashboardContext $c): Builder {
                $q = EmployeeProfile::query()->accessibleBy($c->user, 'employees.view')
                    ->where('employment_status', 'active');

                if ($c->unitId !== null) {
                    $q->where('organizational_unit_id', $c->unitId);
                }

                return $q;
            },
            ['status' => 'active'],
            carriesMine: false,
            tone: 'primary'
        ));

        $scheduled = $this->s->keys('meetings', 'scheduled') ?: ['scheduled'];

        $r->register(new Metric(
            'meetings.scheduled',
            'Scheduled meetings',
            'Meetings',
            'meetings.view',
            '/meetings',
            function (DashboardContext $c) use ($scheduled): Builder {
                $q = Meeting::query()->visibleTo($c->user)->whereIn('meetings.status', $scheduled);

                if ($c->unitId !== null) {
                    $q->where('meetings.organizational_unit_id', $c->unitId);
                }

                if ($c->mine) {
                    $q->where(fn (Builder $w) => $w
                        ->where('meetings.organizer_user_id', $c->user->id)
                        ->orWhereHas('participants', fn (Builder $p) => $p->where('user_id', $c->user->id)));
                }

                return $q;
            },
            ['status' => $scheduled[0]]
        ));

        $r->register(new Metric(
            'meetings.actions_open',
            'Open meeting action items',
            'Meetings',
            'meetings.view',
            '/meetings',
            function (DashboardContext $c): Builder {
                $q = MeetingActionItem::query()
                    ->where('status', 'open')
                    ->whereHas('meeting', fn (Builder $m) => $m->visibleTo($c->user));

                if ($c->unitId !== null) {
                    $q->whereHas('meeting', fn (Builder $m) => $m->where('meetings.organizational_unit_id', $c->unitId));
                }

                if ($c->mine) {
                    $q->where('owner_user_id', $c->user->id);
                }

                return $q;
            },
            [],
            carriesMine: false,
            tone: 'warning',
            hint: 'Counts action items; the link opens the meetings that hold them'
        ));

        // Controlled documents. Built on DocumentAccess, the same visibility the document list uses.
        $documents = function (DashboardContext $c): Builder {
            $q = app(DocumentAccess::class)->visibleTo($c->user);

            if ($c->unitId !== null) {
                $q->where('business_documents.organizational_unit_id', $c->unitId);
            }

            if ($c->mine) {
                $q->where('business_documents.owner_id', $c->user->id);
            }

            return $q;
        };

        $r->register(new Metric(
            'documents.awaiting_review',
            'Documents awaiting my review',
            'Approvals',
            'documents.view',
            '/documents',
            fn (DashboardContext $c) => $documents($c)
                ->where('business_documents.status', config('documents.statuses.in_review', 'in_review'))
                ->where('business_documents.reviewer_user_id', $c->user->id),
            ['awaiting' => 1],
            carriesMine: false,
            tone: 'primary'
        ));

        $r->register(new Metric(
            'documents.expiring',
            'Documents expiring or expired',
            'Documents',
            'documents.view',
            '/documents',
            fn (DashboardContext $c) => $documents($c)
                ->whereNotNull('business_documents.expires_on')
                ->whereDate('business_documents.expires_on', '<=', $c->today->addDays((int) config('documents.reminders.expiry_days', 30))->toDateString()),
            ['expiring' => 1],
            tone: 'warning',
            hint: 'Expiring within '.(int) config('documents.reminders.expiry_days', 30).' days, or already expired'
        ));

        $r->register(new Metric(
            'documents.review_due',
            'Documents due for review',
            'Documents',
            'documents.view',
            '/documents',
            fn (DashboardContext $c) => $documents($c)
                ->whereNotNull('business_documents.review_due_on')
                ->whereDate('business_documents.review_due_on', '<=', $c->today->addDays((int) config('documents.reminders.review_days', 14))->toDateString()),
            ['review_due' => 1],
            tone: 'warning'
        ));

        $r->register(new Metric(
            'inventory.total_items',
            'Inventory items',
            'Inventory',
            'inventory.items_view',
            '/inventory/items',
            fn (DashboardContext $c) => InventoryItem::query(),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'primary',
        ));

        $r->register(new Metric(
            'inventory.low_stock',
            'Low / out-of-stock items',
            'Inventory',
            'inventory.items_view',
            '/inventory/items',
            fn (DashboardContext $c) => InventoryItem::query()
                ->whereRaw('reorder_level IS NOT NULL AND quantity <= reorder_level'),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'warning',
        ));

        $r->register(new Metric(
            'inventory.pending_transfers',
            'Pending stock transfers',
            'Inventory',
            'inventory.transfers_view',
            '/inventory/transfers',
            fn (DashboardContext $c) => InventoryTransfer::query()
                ->where('status', TransferStatus::Draft),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'primary',
        ));

        $r->register(new Metric(
            'procurement.pending_requisitions',
            'Pending requisitions',
            'Procurement',
            'procurement_requisitions.view',
            '/procurement/requisitions',
            fn (DashboardContext $c) => ProcurementRequisition::query()
                ->where('status', RequisitionStatus::Submitted),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'warning',
        ));

        $r->register(new Metric(
            'procurement.open_orders',
            'Open purchase orders',
            'Procurement',
            'procurement_orders.view',
            '/procurement/orders',
            fn (DashboardContext $c) => ProcurementOrder::query()
                ->whereIn('status', [
                    PurchaseOrderStatus::Issued,
                    PurchaseOrderStatus::PartiallyReceived,
                ]),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'primary',
        ));

        $r->register(new Metric(
            'procurement.awaiting_receipt',
            'POs awaiting receipt',
            'Procurement',
            'procurement_orders.view',
            '/procurement/orders',
            fn (DashboardContext $c) => ProcurementOrder::query()
                ->where('status', PurchaseOrderStatus::Issued),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'warning',
        ));

        $r->register(new Metric(
            'procurement.overdue_deliveries',
            'Overdue deliveries',
            'Procurement',
            'procurement_orders.view',
            '/procurement/orders',
            fn (DashboardContext $c) => ProcurementOrder::query()
                ->whereIn('status', [PurchaseOrderStatus::Issued, PurchaseOrderStatus::PartiallyReceived])
                ->whereNotNull('expected_delivery_date')
                ->where('expected_delivery_date', '<', now()->toDateString()),
            [],
            carriesMine: false,
            carriesUnit: false,
            tone: 'danger',
        ));
    }
}
