<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\ActivityLogAuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min((int) config('authorization.password_min_length', 12))],
        ]);

        $user = $request->user();

        $user->forceFill(['password' => $validated['password']])->setRememberToken(Str::random(60));
        $user->save();

        app(ActivityLogAuditTrail::class)->write(
            action: 'auth.password_changed',
            subjectType: $user->getMorphClass(),
            subjectId: $user->getKey(),
            actor: $user,
            failClosed: false,
        );

        // Changing a password means "other devices should no longer be trusted": end every other
        // session of this account (database driver). The current session stays signed in.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return back()->with('status', 'Your password has been updated.');
    }
}
