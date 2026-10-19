<?php

namespace App\Http\Controllers;

use App\Exceptions\LastAdministratorException;
use App\Http\Requests\StoreAccountRequest;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('accounts/index', [
            // Explicit allow-list of fields: never the whole model.
            'accounts' => User::query()
                ->orderBy('name')
                ->paginate(15)
                ->through(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->accountStatus(),
                ]),
            'can' => [
                'create' => $actor->can('create', User::class),
                'deactivate' => $actor->can('accounts.deactivate'),
            ],
        ]);
    }

    public function store(StoreAccountRequest $request, AccountService $accounts): RedirectResponse
    {
        $user = $accounts->invite($request->validated(), $request->user());

        $message = $accounts->sendInvitation($user)
            ? "Invitation sent to {$user->email}."
            : "Account created for {$user->email}, but the invitation email could not be sent. Use \"Resend invitation\".";

        return back()->with('status', $message);
    }

    public function resend(User $user, AccountService $accounts): RedirectResponse
    {
        return back()->with('status', $accounts->sendInvitation($user)
            ? "Invitation sent to {$user->email}."
            : 'No invitation was sent: the account is not waiting for an invitation, or email delivery failed.');
    }

    public function deactivate(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        try {
            $accounts->deactivate($user, $request->user());
        } catch (LastAdministratorException $e) {
            return back()->withErrors(['account' => $e->getMessage()]);
        }

        return back()->with('status', "{$user->email} has been deactivated.");
    }

    public function reactivate(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $accounts->reactivate($user, $request->user());

        return back()->with('status', "{$user->email} has been reactivated.");
    }
}
