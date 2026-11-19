<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermissionGrant;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class AccessReviewController extends Controller
{
    private const CHANGE_EVENTS = ['user.roles_changed', 'account.deactivated', 'account.reactivated', 'grant.allow_created', 'grant.deny_created', 'grant.revoked', 'grant.expired'];

    private const SCOPE_LABELS = [
        'own' => 'Own records only',
        'unit' => 'Department only',
        'unit_tree' => 'Department & sub-units',
        'all' => 'Entire company',
    ];

    public function index(Request $request): Response
    {
        $expiring = UserPermissionGrant::query()
            ->with(['user:id,name', 'permission:id,name'])
            ->whereNull('revoked_at')->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->orderBy('expires_at')->limit(100)->get()
            ->map(fn(UserPermissionGrant $g) => [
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
                ->map(fn(Role $r) => ['id' => $r->id, 'name' => $r->name, 'data_scope' => $r->data_scope instanceof \BackedEnum ? $r->data_scope->value : (string) $r->data_scope])->all(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = $this->period($request);

        $users = User::query()->whereNull('deactivated_at')
            ->with(['roles:id,name,data_scope', 'permissionGrants' => fn($q) => $q->whereNull('revoked_at')->with('permission:id,name')]);

        return DataTables::eloquent($users)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && !$request->has('columns')) {
                    $like = '%' . mb_strtolower($keyword) . '%';
                    $query->where(fn($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
                }
            }, true)
            ->addColumn('user', fn(User $u) => '<div class="font-medium text-foreground">' . e($u->name) . '</div><div class="text-xs text-muted-foreground">' . e($u->email) . '</div>')
            ->addColumn('roles', fn(User $u) => e($u->roles->pluck('name')->implode(', ') ?: '—'))
            ->addColumn('ceilings', function (User $u): string {
                if ($u->roles->isEmpty()) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                return '<div class="flex flex-wrap gap-1.5">' . $u->roles->map(function ($r): string {
                    $raw = $r->data_scope instanceof \BackedEnum ? $r->data_scope->value : (string) $r->data_scope;
                    $scopeLabel = self::SCOPE_LABELS[$raw] ?? Str::headline($raw);

                    return '<span class="inline-flex items-center rounded-md bg-secondary px-2 py-0.5 text-xs text-foreground">'
                        . '<span class="font-medium">' . e($r->name) . '</span>:&nbsp;' . e($scopeLabel)
                        . '</span>';
                })->implode('') . '</div>';
            })
            ->addColumn('direct', fn(User $u) => $this->formatGrants($u->permissionGrants->whereNull('expires_at')))
            ->addColumn('temporary', fn(User $u) => $this->formatGrants($u->permissionGrants->whereNotNull('expires_at'), withExpiry: true))
            ->addColumn('changes', function (User $u) use ($from, $to): string {
                $count = DB::table('activity_log')
                    ->where('subject_type', $u->getMorphClass())->where('subject_id', $u->getKey())->whereIn('event', self::CHANGE_EVENTS)
                    ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->count();

                if ($count === 0) {
                    return '<span class="text-xs text-muted-foreground">No changes</span>';
                }

                return '<span class="text-xs font-semibold text-foreground">' . $count . ' ' . Str::plural('change', $count) . '</span>';
            })
            ->filterColumn('user', function (Builder $q, string $keyword): void {
                $like = '%' . mb_strtolower($keyword) . '%';
                $q->where(fn($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
            })
            ->rawColumns(['user', 'ceilings', 'direct', 'temporary', 'changes'])
            ->only(['user', 'roles', 'ceilings', 'direct', 'temporary', 'changes'])
            ->toJson();
    }

    /** @param iterable<int, UserPermissionGrant> $grants */
    private function formatGrants(iterable $grants, bool $withExpiry = false): string
    {
        $badges = [];

        foreach ($grants as $grant) {
            $isAllow = $grant->effect === 'allow';
            $effectLabel = $isAllow ? 'Allowed' : 'Denied';
            $perm = Str::headline(str_replace('.', ' ', (string) ($grant->permission?->name ?? 'Permission')));
            $suffix = $withExpiry && $grant->expires_at ? ' (until ' . $grant->expires_at->toDateString() . ')' : '';

            $badges[] = DataTableHtml::badge($effectLabel . ': ' . $perm . $suffix, $isAllow ? 'green' : 'red');
        }

        if ($badges === []) {
            return '<span class="text-xs text-muted-foreground">—</span>';
        }

        return '<div class="flex flex-wrap gap-1.5">' . implode('', $badges) . '</div>';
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
