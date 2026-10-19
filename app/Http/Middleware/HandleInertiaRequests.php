<?php

namespace App\Http\Middleware;

use App\Authorization\AccessResolver;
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
                // Permission NAMES only, to hide menu items. This is a convenience, not
                // security: the server checks every request again.
                'permissions' => fn () => $user ? app(AccessResolver::class)->grantedPermissionNames($user) : [],
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
