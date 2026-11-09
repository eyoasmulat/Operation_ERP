<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\EmployeeLifecycleCase;
use App\Models\EmployeeLifecycleTemplate;
use App\Services\Employees\LifecycleTemplateExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LifecycleTemplateExportController extends Controller
{
    public function __invoke(
        Request $request,
        LifecycleTemplateExportService $exportService
    ): StreamedResponse {
        $format = (string) $request->input('format', 'csv');
        $type = in_array($request->query('type'), [EmployeeLifecycleCase::ONBOARDING, EmployeeLifecycleCase::OFFBOARDING], true) ? (string) $request->query('type') : '';
        $status = (string) $request->query('status');
        $search = $request->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($request->input('search')) ? $request->input('search') : '';
        }

        $query = EmployeeLifecycleTemplate::query()
            ->withCount(['cases', 'steps'])
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false));

        if ($search && is_string($search)) {
            $like = '%'.Str::lower($search).'%';
            $query->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                ->orWhereRaw('LOWER(description) LIKE ?', [$like]));
        }

        $query->orderBy('type')->orderBy('name');

        $filename = 'lifecycle-templates-'.now()->format('Y-m-d-His').'.'.$format;

        if ($format === 'xlsx') {
            return $exportService->streamXlsx($query, $filename);
        }

        return $exportService->streamCsv($query, $filename);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $actor = auth()->user();
        abort_unless($actor, 403);
        abort_unless($actor->can('employees.manage_lifecycle_templates'), 403);

        $sanitized = basename($filename);
        $path = storage_path('app/exports/'.$sanitized);

        abort_unless(file_exists($path), 404, 'Export file not found.');

        return response()->download($path, $sanitized);
    }
}
