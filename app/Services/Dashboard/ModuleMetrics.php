<?php

namespace App\Services\Dashboard;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use Illuminate\Database\Eloquent\Builder;


final class ModuleMetrics
{
    public function __construct(private readonly StatusSemantics $s) {}

    public function register(MetricRegistry $r): void
    {
        $notFiltered = 'Not narrowed by the department or "only mine" filters';

        $r->register(new Metric('crm.new_leads', 'New CRM leads', 'CRM', 'crm_leads.view', '/crm/leads',
            fn (DashboardContext $c) => Lead::query()->accessibleBy($c->user, 'crm_leads.view')->where('status', LeadStatus::New->value),
            ['status' => LeadStatus::New->value], carriesMine: false, carriesUnit: false, tone: 'primary', hint: $notFiltered));

        $r->register(new Metric('crm.followups_open', 'Open CRM follow-ups', 'CRM', 'crm_activities.view', '/crm/activities',
            fn (DashboardContext $c) => Activity::query()->accessibleBy($c->user, 'crm_activities.view')
                ->where('type', ActivityType::FollowUp->value)
                ->where('status', ActivityStatus::Open->value),
            ['status' => ActivityStatus::Open->value, 'type' => ActivityType::FollowUp->value], carriesMine: false, carriesUnit: false, tone: 'warning', hint: $notFiltered));

        $r->register(new Metric('crm.followups_overdue', 'Overdue CRM follow-ups', 'CRM', 'crm_activities.view', '/crm/activities',
            fn (DashboardContext $c) => Activity::query()->accessibleBy($c->user, 'crm_activities.view')
                ->where('type', ActivityType::FollowUp->value)
                ->where('status', ActivityStatus::Open->value)
                ->where('due_at', '<', now()),
            ['status' => ActivityStatus::Open->value, 'type' => ActivityType::FollowUp->value], carriesMine: false, carriesUnit: false, tone: 'danger',
            hint: $notFiltered.'. The list is sorted by due date, so overdue ones come first'));

        $r->register(new Metric('hr.leave_pending', 'Leave requests pending', 'HR', 'leave.view', '/leave',
            function (DashboardContext $c): Builder {
                $q = LeaveRequest::query()
                    ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($c->user, 'leave.view'))
                    ->where('status', LeaveRequest::PENDING);

                if ($c->unitId !== null) {
                    $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $c->unitId));
                }

                return $q;
            },
            ['status' => LeaveRequest::PENDING], carriesMine: false, tone: 'primary'));

        $scheduled = $this->s->keys('meetings', 'scheduled') ?: ['scheduled'];

        $r->register(new Metric('meetings.scheduled', 'Scheduled meetings', 'Meetings', 'meetings.view', '/meetings',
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
            ['status' => $scheduled[0]]));

        $r->register(new Metric('meetings.actions_open', 'Open meeting action items', 'Meetings', 'meetings.view', '/meetings',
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
            [], carriesMine: false, tone: 'warning', hint: 'Counts action items; the link opens the meetings that hold them'));
    }
}
