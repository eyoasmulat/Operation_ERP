<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\OrganizationalUnit;
use App\Services\Organization\OrgUnitExportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrgUnitExportController extends Controller
{
    public function __invoke(
        Request $request,
        OrgUnitExportService $exportService
    ): StreamedResponse {
        $actor = $request->user();
        abort_unless($actor->can('viewAny', OrganizationalUnit::class), 403);

        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', '');
        $search = mb_strtolower(trim(is_array($request->input('search'))
            ? (string) ($request->input('search.value') ?: '')
            : (string) ($request->input('search') ?: '')));

        $query = OrganizationalUnit::query()
            ->with(['parent:id,name', 'lead:id,full_name'])
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(code) LIKE ?', ["%{$search}%"])
            ))
            ->orderBy('name');

        $format = strtolower((string) $request->input('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $filename = 'org-units-export-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }
}
