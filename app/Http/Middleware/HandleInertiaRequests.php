<?php

namespace App\Http\Middleware;

use App\Authorization\AccessResolver;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceFiscalPeriod;
use App\Services\Finance\FinanceSetupService;
use App\Authorization\UnitLeadScope;
use App\Support\CrmOptions;
use App\Support\StatusTones;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                // Explicit allow-list: never hand the whole model to the frontend.
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ] : null,
                'employee_id' => fn () => $user?->employeeProfile()->value('id'),
                'permissions' => fn () => $user ? app(AccessResolver::class)->grantedPermissionNames($user) : [],
                'is_unit_lead' => fn () => $user ? app(UnitLeadScope::class)->hasLeadScope($user) : false,
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'crmOptions' => fn () => $user ? CrmOptions::catalog() : null,
            'statusTones' => fn () => StatusTones::sharedMap(),
            'notifications' => [
                'unread_count' => fn () => $user ? $user->unreadNotifications()->count() : 0,
            ],
            'financeClosedPeriods' => fn () => ($user && $request->is('finance*'))
                ? FinanceFiscalPeriod::query()
                    ->where('status', FiscalPeriodStatus::Closed->value)
                    ->orderBy('starts_on')
                    ->get(['name', 'starts_on', 'ends_on'])
                    ->map(fn (FinanceFiscalPeriod $p): array => [
                        'name' => $p->name,
                        'starts_on' => $p->starts_on->toDateString(),
                        'ends_on' => $p->ends_on->toDateString(),
                    ])
                    ->all()
                : [],
            // Setup checklist state for finance pages (banner + guard UX).
            'financeSetup' => fn () => ($user && $request->is('finance*'))
                ? app(FinanceSetupService::class)->status()
                : null,
        ];
    }
}
