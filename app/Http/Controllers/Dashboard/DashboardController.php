<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardContext;
use App\Services\Dashboard\DashboardLayouts;
use App\Services\Dashboard\DashboardRealtime;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly DashboardLayouts $layouts,
        private readonly DashboardRealtime $realtime,
    ) {}

    public function index(Request $request): Response
    {
        $request->validate([
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
        ]);

        $user = $request->user();
        $layout = $this->layouts->resolve($user);
        $context = DashboardContext::fromRequest($request, $layout['preferences']);

        return Inertia::render('dashboard/index', [
            'dashboard' => fn () => $this->dashboard->build($context, $layout['widgets']),
            'layout' => $layout,
            'catalogue' => fn () => array_values($this->dashboard->catalogue($user)),
            'filters' => [
                'scope' => $context->mine ? 'mine' : 'all',
                'unit' => $context->unitId,
                'created_from' => $context->createdFrom,
                'created_to' => $context->createdTo,
            ],
            'units' => fn () => $this->dashboard->unitOptions($user),
            'settings' => [
                'featured_metric_count' => max(0, (int) config('dashboard.featured_metric_count', 5)),
                'list_limit' => max(1, (int) config('dashboard.list_limit', 5)),
                'on_time_warning_threshold' => min(100, max(0, (int) config('dashboard.on_time_warning_threshold', 80))),
            ],
            'realtime' => fn () => [
                'channels' => $this->realtime->channelsFor($user),
                'poll_seconds' => max(5, (int) config('dashboard.poll_seconds', 10)),
            ],
            'can' => fn () => [
                'configure' => $user->can('dashboard.configure'),
                'manageDefaults' => $user->can('dashboard.manage_defaults'),
            ],
        ]);
    }

    public function saveLayout(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dashboard.configure'), 403);

        $data = $request->validate($this->rules());
        $this->layouts->savePersonal($request->user(), $data['widgets'], $data['preferences'] ?? []);

        return back()->with('success', 'Dashboard saved.');
    }

    public function resetLayout(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dashboard.configure'), 403);

        $this->layouts->resetPersonal($request->user());

        return back()->with('success', 'Dashboard reset to the default layout.');
    }

    public function saveDefault(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dashboard.manage_defaults'), 403);

        $data = $request->validate($this->rules());
        $this->layouts->saveDefault($request->user(), $data['widgets'], $data['preferences'] ?? []);

        return back()->with('success', 'Default dashboard saved.');
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'widgets' => ['required', 'array', 'max:60'],
            'widgets.*' => ['string', 'max:100'],
            'preferences' => ['nullable', 'array'],
            'preferences.scope' => ['nullable', 'in:all,mine'],
            'preferences.unit' => ['nullable', 'integer'],
        ];
    }
}
