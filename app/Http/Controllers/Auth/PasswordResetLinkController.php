<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Services\Accounts\AccountService;
use App\Services\Audit\ActivityLogAuditTrail;
use App\Services\Audit\AuditEventSubscriber;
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

        // Same entry for every outcome (unknown, deactivated, throttled, sent); only a hash of the email is stored.
        app(ActivityLogAuditTrail::class)->write(
            action: 'auth.password_reset_requested',
            subjectType: null,
            subjectId: null,
            after: ['email_hash' => AuditEventSubscriber::hashEmail($request->string('email')->toString())],
            actor: null,
            failClosed: false,
        );

        // Identical answer for unknown, deactivated, pending, throttled and successful requests.
        return back()->with('status', 'If an account exists for that email, a password reset link is on its way.');
    }
}
