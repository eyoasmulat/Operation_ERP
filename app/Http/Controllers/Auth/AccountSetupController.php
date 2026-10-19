<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Services\Accounts\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountSetupController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        return Inertia::render('auth/set-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(SetPasswordRequest $request, AccountService $accounts): RedirectResponse
    {
        $accepted = $accounts->acceptInvitation(
            $request->string('email')->toString(),
            $request->string('token')->toString(),
            $request->string('password')->toString(),
        );

        if (! $accepted) {
            throw ValidationException::withMessages([
                'email' => 'This invitation link is invalid or has expired. Ask an administrator to send a new one.',
            ]);
        }

        return redirect()->route('login')->with('status', 'Your password has been set. You can now sign in.');
    }
}
