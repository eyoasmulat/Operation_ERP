<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Services\Accounts\AccountService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/forgot-password');
    }

    public function store(ForgotPasswordRequest $request, AccountService $accounts): RedirectResponse
    {
        $accounts->sendPasswordResetLink($request->string('email')->toString());

        // Identical answer for unknown, deactivated, pending, throttled and successful requests.
        return back()->with('status', 'If an account exists for that email, a password reset link is on its way.');
    }
}
