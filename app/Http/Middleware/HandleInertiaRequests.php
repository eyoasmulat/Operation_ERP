<?php

namespace App\Http\Middleware;

use App\Authorization\AccessResolver;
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
        ];
    }
}
