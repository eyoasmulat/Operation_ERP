<?php

namespace App\Http\Controllers;

use App\Exceptions\LastAdministratorException;
use App\Http\Requests\StoreAccountRequest;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('accounts/index', [
            'can' => [
                'create' => $actor->can('create', User::class),
                'deactivate' => $actor->can('accounts.deactivate'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $canInvite = $actor->can('create', User::class);
        $canDeactivate = $actor->can('accounts.deactivate');

        return DataTables::eloquent(User::query())
            ->addColumn('status', fn (User $user) => $this->statusBadge($user->accountStatus()))
            ->addColumn('actions', fn (User $user) => $this->actionButtons($user, $canInvite, $canDeactivate))
            ->rawColumns(['status', 'actions'])
            ->only(['name', 'email', 'status', 'actions'])
            ->toJson();
    }

    private function statusBadge(string $status): string
    {
        $styles = [
            'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            'pending' => 'bg-amber-50 text-amber-700 ring-amber-200',
            'deactivated' => 'bg-slate-100 text-slate-600 ring-slate-200',
        ];

        return '<span class="rounded-full px-2 py-0.5 text-xs font-medium ring-1 '.($styles[$status] ?? $styles['active']).'">'
            .e($status).'</span>';
    }

    private function actionButtons(User $user, bool $canInvite, bool $canDeactivate): string
    {
        $status = $user->accountStatus();
        $buttons = [];

        if ($canInvite && $status === 'pending') {
            $buttons[] = $this->actionButton(route('accounts.resend', ['user' => $user], false), 'Resend invitation', 'text-slate-600 hover:bg-slate-100');
        }

        if ($canDeactivate && $status !== 'deactivated') {
            $buttons[] = $this->actionButton(route('accounts.deactivate', ['user' => $user], false), 'Deactivate', 'text-red-600 hover:bg-red-50');
        }

        if ($canDeactivate && $status === 'deactivated') {
            $buttons[] = $this->actionButton(route('accounts.reactivate', ['user' => $user], false), 'Reactivate', 'text-brand-teal hover:bg-brand-teal-soft');
        }

        return '<div class="inline-flex items-center justify-end gap-1">'.implode('', $buttons).'</div>';
    }

    private function actionButton(string $url, string $label, string $tone): string
    {
        return '<button type="button" data-inertia-post="'.e($url).'" class="rounded-lg px-2.5 py-1 text-xs font-medium transition '.$tone.'">'
            .e($label).'</button>';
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
