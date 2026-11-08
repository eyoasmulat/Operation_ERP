<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermissionGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class AccessReviewController extends Controller
{
    private const CHANGE_EVENTS = ['user.roles_changed', 'account.deactivated', 'account.reactivated', 'grant.allow_created', 'grant.deny_created', 'grant.revoked', 'grant.expired'];

    public function index(Request $request): Response
    {
        $expiring = UserPermissionGrant::query()
            ->with(['user:id,name', 'permission:id,name'])
            ->whereNull('revoked_at')->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->orderBy('expires_at')->limit(100)->get()
            ->map(fn (UserPermissionGrant $g) => [
                'id' => $g->id,
                'user' => $g->user?->name,
                'permission' => $g->permission?->name,
                'effect' => $g->effect,
                'expires_at' => $g->expires_at?->toIso8601String(),
            ])->all();

        return Inertia::render('audit/access-review', [
            'filters' => $this->period($request),
            'expiring' => $expiring,
            'roleCeilings' => Role::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'data_scope'])
                ->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->name, 'data_scope' => $r->data_scope instanceof \BackedEnum ? $r->data_scope->value : (string) $r->data_scope])->all(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = $this->period($request);

        $users = User::query()->whereNull('deactivated_at')
            ->with(['roles:id,name,data_scope', 'permissionGrants' => fn ($q) => $q->whereNull('revoked_at')->with('permission:id,name')]);

        return DataTables::eloquent($users)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $like = '%'.mb_strtolower($keyword).'%';
                    $query->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
                }
            }, true)
            ->addColumn('user', fn (User $u) => '<div class="font-medium text-foreground">'.e($u->name).'</div><div class="text-xs text-muted-foreground">'.e($u->email).'</div>')
            ->addColumn('roles', fn (User $u) => e($u->roles->pluck('name')->implode(', ') ?: '—'))
            ->addColumn('ceilings', fn (User $u) => e($u->roles->map(fn ($r) => $r->name.': '.($r->data_scope instanceof \BackedEnum ? $r->data_scope->value : $r->data_scope))->implode('; ') ?: '—'))
            ->addColumn('direct', fn (User $u) => e($u->permissionGrants->whereNull('expires_at')->map(fn ($g) => $g->effect.' '.$g->permission?->name)->implode(', ') ?: '—'))
            ->addColumn('temporary', fn (User $u) => e($u->permissionGrants->whereNotNull('expires_at')->map(fn ($g) => $g->effect.' '.$g->permission?->name.' until '.$g->expires_at?->toDateString())->implode(', ') ?: '—'))
            ->addColumn('changes', fn (User $u) => (string) DB::table('activity_log')
                ->where('subject_type', $u->getMorphClass())->where('subject_id', $u->getKey())->whereIn('event', self::CHANGE_EVENTS)
                ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->count())
            ->filterColumn('user', function (Builder $q, string $keyword): void {
                $like = '%'.mb_strtolower($keyword).'%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
            })
            ->rawColumns(['user'])
            ->only(['user', 'roles', 'ceilings', 'direct', 'temporary', 'changes'])
            ->toJson();
    }

    /** @return array{from: string, to: string} */
    private function period(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [
            'from' => (string) ($data['from'] ?? now()->subDays(30)->toDateString()),
            'to' => (string) ($data['to'] ?? now()->toDateString()),
        ];
    }
}
