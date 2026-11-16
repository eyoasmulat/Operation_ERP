<?php

namespace App\Http\Controllers;

use App\Models\BusinessDocument;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DocumentTaxonomyController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(
            $request->user()->can('documents.update'),
            403
        );

        return Inertia::render('documents/taxonomy', [
            'types' => DocumentType::orderBy('name')->get(),
            'categories' => DocumentCategory::orderBy('name')->get(),
        ]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->can('documents.update'),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                'unique:document_types,name',
            ],
        ]);

        DocumentType::create([
            'name' => trim($data['name']),
            'slug' => $this->uniqueSlug(
                DocumentType::class,
                $data['name']
            ),
            'is_active' => true,
        ]);

        return back()->with(
            'status',
            'Document type added successfully.'
        );
    }

    public function updateType(
        Request $request,
        DocumentType $type
    ): RedirectResponse {
        abort_unless(
            $request->user()->can('documents.update'),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('document_types', 'name')
                    ->ignore($type->id),
            ],
            'is_active' => ['required', 'boolean'],
        ]);

        $type->update([
            'name' => trim($data['name']),
            'is_active' => $data['is_active'],
        ]);

        return back()->with(
            'status',
            'Document type updated successfully.'
        );
    }

    public function storeCategory(
        Request $request
    ): RedirectResponse {
        abort_unless(
            $request->user()->can('documents.update'),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                'unique:document_categories,name',
            ],
        ]);

        DocumentCategory::create([
            'name' => trim($data['name']),
            'slug' => $this->uniqueSlug(
                DocumentCategory::class,
                $data['name']
            ),
            'is_active' => true,
        ]);

        return back()->with(
            'status',
            'Document category added successfully.'
        );
    }

    public function updateCategory(
        Request $request,
        DocumentCategory $category
    ): RedirectResponse {
        abort_unless(
            $request->user()->can('documents.update'),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('document_categories', 'name')
                    ->ignore($category->id),
            ],
            'is_active' => ['required', 'boolean'],
        ]);

        $newName = trim($data['name']);
        $oldName = $category->name;

        DB::transaction(function () use (
            $category,
            $newName,
            $oldName,
            $data
        ): void {
            $category->update([
                'name' => $newName,
                'is_active' => $data['is_active'],
            ]);

            // Documents store the category name, so keep existing documents
            // aligned when an administrator renames a category.
            if ($oldName !== $newName) {
                BusinessDocument::query()
                    ->where('category', $oldName)
                    ->update(['category' => $newName]);
            }
        });

        return back()->with(
            'status',
            'Document category updated successfully.'
        );
    }

    private function uniqueSlug(
        string $model,
        string $name
    ): string {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'option';
        }

        $slug = $base;
        $counter = 1;

        while ($model::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
