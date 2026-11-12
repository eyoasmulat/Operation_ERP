<?php

namespace App\Http\Controllers;

use App\Exceptions\LastAdministratorException;
use App\Http\Requests\Accounts\AccountTableFilterRequest;
use App\Http\Requests\StoreAccountRequest;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\AccountTableQuery;
use App\Support\DataTableHtml;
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

    public function data(AccountTableFilterRequest $request, AccountTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('viewAny', User::class) || $actor->can('accounts.view'), 403);

        $canInvite = $actor->can('create', User::class);
        $canDeactivate = $actor->can('accounts.deactivate');

        $query = $tableQuery->baseQuery();
        $query = $tableQuery->applyFilters($query, $request->filters());

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($q, $keyword);
                }
            }, true)
            ->editColumn('name', fn (User $user) => DataTableHtml::person($user->name))
            ->addColumn('status', function (User $user): string {
                $status = $user->accountStatus();

                return DataTableHtml::badge($status, match ($status) {
                    'active' => 'green',
                    'pending' => 'amber',
                    default => 'slate',
                });
            })
            ->addColumn('actions', function (User $user) use ($canInvite, $canDeactivate): string {
                $status = $user->accountStatus();
                $buttons = [];

                if ($canInvite && $status === 'pending') {
                    $buttons[] = DataTableHtml::sendAction([
                        'id' => $user->id,
                        'email' => $user->email,
                    ], 'Resend invitation');
                }

                if ($canDeactivate && $status !== 'deactivated') {
                    $buttons[] = DataTableHtml::deactivateAction([
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ], 'Deactivate account');
                }

                if ($canDeactivate && $status === 'deactivated') {
                    $buttons[] = DataTableHtml::reactivateAction([
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ], 'Reactivate account');
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['name', 'status', 'actions'])
            ->only(['name', 'email', 'status', 'actions'])
            ->toJson();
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
