<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Employees\EmployeeLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EmployeeDocumentController extends Controller
{
    public function store(
        Request $request,
        EmployeeProfile $employee,
        EmployeeLifecycleService $lifecycle
    ): RedirectResponse {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'expires_on' => ['nullable', 'date'],
            'file' => [
                'required',
                'file',
                'max:' . (int) config('hr.documents.max_kb'),
                'mimes:' . implode(',', (array) config('hr.documents.mimes')),
            ],
        ]);

        $file = $request->file('file');

        $path = $file->store('employee-documents', 'local');

        try {
            DB::transaction(function () use (
                $data,
                $file,
                $path,
                $employee,
                $request,
                $lifecycle
            ): void {
                $document = EmployeeDocument::query()->create([
                    'employee_profile_id' => $employee->id,
                    'category' => $data['category'],
                    'title' => $data['title'],
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'size' => (int) $file->getSize(),
                    'expires_on' => $data['expires_on'] ?? null,
                    'uploaded_by' => $request->user()->id,
                ]);

                $lifecycle->logEvent(
                    $employee->id,
                    'document.uploaded',
                    $request->user(),
                    [
                        'category' => $document->category,
                        'title' => $document->title,
                    ]
                );
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        return back()->with('status', 'Document uploaded.');
    }

    public function download(
        EmployeeProfile $employee,
        EmployeeDocument $document
    ): StreamedResponse {
        abort_unless(
            (int) $document->employee_profile_id === (int) $employee->id,
            404
        );

        abort_if(
            $document->trashed()
            || ! Storage::disk('local')->exists($document->path),
            404
        );

        app(AuditAccessLogger::class)->downloaded(
            'employee.document_downloaded',
            $document,
            request()->user(),
            [
                'filename' => $document->original_name,
                'employee_profile_id' => $employee->id,
            ]
        );

        return Storage::disk('local')->download(
            $document->path,
            $document->original_name
        );
    }

    public function destroy(
        Request $request,
        EmployeeProfile $employee,
        EmployeeDocument $document,
        EmployeeLifecycleService $lifecycle
    ): RedirectResponse {
        abort_unless(
            (int) $document->employee_profile_id === (int) $employee->id,
            404
        );

        DB::transaction(function () use (
            $employee,
            $document,
            $request,
            $lifecycle
        ): void {
            $document->delete();

            $lifecycle->logEvent(
                $employee->id,
                'document.removed',
                $request->user(),
                [
                    'category' => $document->category,
                    'title' => $document->title,
                ]
            );
        });

        return back()->with(
            'status',
            'Document removed. The file is retained.'
        );
    }
}
