<?php

namespace App\Http\Controllers\Calendar;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Meeting;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Calendar\CalendarService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function __construct(private readonly CalendarService $calendar) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $targetUserId = $request->query('user_id') ? (int) $request->query('user_id') : (int) $actor->id;

        $targetUser = $actor;
        if ($targetUserId !== (int) $actor->id) {
            $candidate = User::query()->whereNull('deactivated_at')->findOrFail($targetUserId);
            abort_unless($this->calendar->canViewCalendarOf($actor, $candidate), 403, 'You are not authorized to view this calendar.');
            $targetUser = $candidate;
        }

        $viewableUsers = $this->calendar->getViewableUsersFor($actor);

        $month = (string) $request->query('month', now()->format('Y-m'));

        try {
            $cursor = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $cursor = now()->startOfMonth();
            $month = $cursor->format('Y-m');
        }

        $start = $cursor->copy()->subDays(7)->startOfDay();
        $end = $cursor->copy()->endOfMonth()->addDays(14)->endOfDay();

        $events = $this->calendar->getEventsForUser($targetUser, $start, $end, [], $actor);

        $todayStr = now()->toDateString();
        // The "Today" card must stay accurate even when the requested month window
        // excludes today (e.g. a bookmarked ?month= months away), so it is counted
        // from its own [today, today] range instead of the padded month window.
        $todayEventsCount = count($this->calendar->getEventsForUser($targetUser, now()->startOfDay(), now()->endOfDay(), [], $actor));

        $canCreateTicket = $actor->can('create', Ticket::class) || $actor->can('crm_customers.create');
        $createTicketUrl = $actor->can('create', Ticket::class) ? '/tickets/create' : '/crm/tickets/create';

        return Inertia::render('calendar/index', [
            'initialEvents' => $events,
            'month' => $month,
            'today' => $todayStr,
            'counts' => [
                'today' => $todayEventsCount,
            ],
            'viewableUsers' => $viewableUsers,
            'selectedUserId' => $targetUserId !== (int) $actor->id ? $targetUserId : null,
            'selectedUser' => $targetUserId !== (int) $actor->id ? [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'job_title' => $targetUser->employeeProfile?->job_title,
                'unit_name' => $targetUser->employeeProfile?->organizationalUnit?->name,
            ] : null,
            'currentUser' => [
                'id' => $actor->id,
                'name' => $actor->name,
            ],
            'can' => [
                'createMeeting' => $actor->can('create', Meeting::class),
                'createTask' => $actor->can('create', Task::class),
                'createTicket' => $canCreateTicket,
                'createTicketUrl' => $createTicketUrl,
                'createActivity' => $actor->can('crm_activities.create') || $actor->can('create', Activity::class),
            ],
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $actor = $request->user();
        $targetUserId = $request->query('user_id') ? (int) $request->query('user_id') : (int) $actor->id;

        $targetUser = $actor;
        if ($targetUserId !== (int) $actor->id) {
            $candidate = User::query()->whereNull('deactivated_at')->findOrFail($targetUserId);
            abort_unless($this->calendar->canViewCalendarOf($actor, $candidate), 403, 'You are not authorized to view this calendar.');
            $targetUser = $candidate;
        }

        $startStr = $request->query('start');
        $endStr = $request->query('end');
        $monthStr = $request->query('month');

        if ($startStr && $endStr) {
            try {
                $start = Carbon::parse($startStr)->startOfDay();
                $end = Carbon::parse($endStr)->endOfDay();
                if ($start->greaterThan($end)) {
                    [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
                }
                if ($start->diffInDays($end) > 370) {
                    $end = $start->copy()->addDays(370)->endOfDay();
                }
            } catch (\Throwable) {
                $start = now()->startOfMonth()->subDays(7)->startOfDay();
                $end = now()->endOfMonth()->addDays(14)->endOfDay();
            }
        } elseif ($monthStr) {
            try {
                $cursor = Carbon::createFromFormat('Y-m', $monthStr)->startOfMonth();
            } catch (\Throwable) {
                $cursor = now()->startOfMonth();
            }
            $start = $cursor->copy()->subDays(7)->startOfDay();
            $end = $cursor->copy()->endOfMonth()->addDays(14)->endOfDay();
        } else {
            $start = now()->startOfMonth()->subDays(7)->startOfDay();
            $end = now()->endOfMonth()->addDays(14)->endOfDay();
        }

        $rawTypes = $request->query('types');
        $types = is_array($rawTypes) ? $rawTypes : ($rawTypes ? explode(',', (string) $rawTypes) : []);

        $events = $this->calendar->getEventsForUser($targetUser, $start, $end, $types, $actor);

        return response()->json([
            'data' => $events,
            'range' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
            'user_id' => $targetUserId,
        ]);
    }
}
