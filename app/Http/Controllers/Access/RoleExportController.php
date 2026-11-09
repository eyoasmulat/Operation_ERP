<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RoleExportController extends Controller
{
    public function __invoke(Request $request, RoleExportService $exportService): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('viewAny', Role::class), 403);

        $assignments = config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolesTable = (new Role)->getTable();

        $query = Role::query()
            ->withCount('permissions')
            ->addSelect(['users_count' => DB::table($assignments)
                ->selectRaw('count(*)')
                ->whereColumn("{$assignments}.role_id", "{$rolesTable}.id")
                ->where("{$assignments}.model_type", (new User)->getMorphClass())]);

        $search = is_array($request->input('search'))
            ? ($request->input('search.value') ?: null)
            : ($request->input('search') ?: null);

        if ($search) {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            });
        }

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = 'roles-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }
}

