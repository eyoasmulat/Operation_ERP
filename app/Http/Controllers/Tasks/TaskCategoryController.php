<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\TaskCategory;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaskCategoryController extends Controller
{
    public function __construct(
        private readonly AuditTrail $audit,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('tasks.manage_settings'), 403);

        $categories = TaskCategory::query()
            ->withCount('tasks')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (TaskCategory $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'weight' => (int) $c->weight,
                'is_active' => (bool) $c->is_active,
                'sort_order' => (int) $c->sort_order,
                'tasks_count' => (int) $c->tasks_count,
            ])
            ->values()
            ->all();

        return Inertia::render('tasks/categories/index', [
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('tasks.manage_settings'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('task_categories', 'name')],
            'weight' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $category = TaskCategory::query()->create([
            'name' => trim($data['name']),
            'weight' => (int) $data['weight'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->audit->record('task_category.created', $category, null, $category->only(['name', 'weight', 'is_active', 'sort_order']), null, $request->user());

        return back()->with('status', "Task category \"{$category->name}\" created.");
    }

    public function update(Request $request, TaskCategory $category): RedirectResponse
    {
        abort_unless($request->user()->can('tasks.manage_settings'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('task_categories', 'name')->ignore($category->id)],
            'weight' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $before = $category->only(['name', 'weight', 'is_active', 'sort_order']);

        $category->fill([
            'name' => trim($data['name']),
            'weight' => (int) $data['weight'],
            'is_active' => (bool) $data['is_active'],
            'sort_order' => (int) ($data['sort_order'] ?? $category->sort_order ?? 0),
        ]);

        if ($category->isDirty()) {
            $category->save();
            $this->audit->record('task_category.updated', $category, $before, $category->only(['name', 'weight', 'is_active', 'sort_order']), null, $request->user());
        }

        return back()->with('status', "Task category \"{$category->name}\" updated. Existing tasks keep their frozen snapshot weight.");
    }

    public function destroy(Request $request, TaskCategory $category): RedirectResponse
    {
        abort_unless($request->user()->can('tasks.manage_settings'), 403);

        if ($category->tasks()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'This category is already linked to existing tasks. Deactivate it instead so historical provenance is preserved.',
            ]);
        }

        $before = $category->only(['name', 'weight', 'is_active', 'sort_order']);
        $name = $category->name;
        $this->audit->record('task_category.deleted', $category, $before, null, null, $request->user());
        $category->delete();

        return back()->with('status', "Task category \"{$name}\" removed.");
    }
}
