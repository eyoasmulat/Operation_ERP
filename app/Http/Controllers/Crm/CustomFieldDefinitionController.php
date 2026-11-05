<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreCustomFieldDefinitionRequest;
use App\Http\Requests\Crm\UpdateCustomFieldDefinitionRequest;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomFieldDefinitionController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', CustomFieldDefinition::class);

        return Inertia::render('crm/settings/custom-fields', [
            'definitions' => CustomFieldDefinition::query()
                ->with('options')
                ->orderBy('entity_type')
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function store(StoreCustomFieldDefinitionRequest $request): RedirectResponse
    {
        $this->authorize('create', CustomFieldDefinition::class);

        $maxSort = (int) CustomFieldDefinition::query()
            ->where('entity_type', $request->input('entity_type'))
            ->max('sort_order');

        $data = $request->safe()->except('options');
        $data['sort_order'] = $maxSort + 1;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['created_by_user_id'] = $request->user()?->id;

        $definition = CustomFieldDefinition::query()->create($data);

        if (in_array($definition->field_type, [CustomFieldType::Select, CustomFieldType::MultiSelect], true)) {
            foreach ($request->input('options', []) as $index => $option) {
                if (! empty($option['label']) && ! empty($option['value'])) {
                    $definition->options()->create([
                        'label' => $option['label'],
                        'value' => $option['value'],
                        'sort_order' => $index,
                        'is_active' => $option['is_active'] ?? true,
                    ]);
                }
            }
        }

        return back()->with('success', 'Custom field created.');
    }

    public function update(UpdateCustomFieldDefinitionRequest $request, CustomFieldDefinition $customField): RedirectResponse
    {
        $this->authorize('update', $customField);

        DB::transaction(function () use ($request, $customField) {
            $data = $request->safe()->except('options');
            if ($request->has('is_active')) {
                $data['is_active'] = $request->boolean('is_active');
            }
            if ($request->has('is_required')) {
                $data['is_required'] = $request->boolean('is_required');
            }

            $customField->update($data);

            if ($request->has('options')) {
                $submittedOptions = $request->input('options', []);
                $existingOptions = $customField->options()->get()->keyBy('id');
                $submittedIds = array_filter(array_column($submittedOptions, 'id'));

                // Check deleted options against stored values
                $toDelete = $existingOptions->reject(fn ($opt) => in_array($opt->id, $submittedIds));
                foreach ($toDelete as $opt) {
                    $hasValues = $customField->values()->where('value_text', $opt->value)->exists();
                    if ($hasValues) {
                        throw ValidationException::withMessages([
                            'options' => "Cannot delete option '{$opt->label}' because records have stored values for it. Deactivate the option instead.",
                        ]);
                    }
                    $opt->delete();
                }

                // Process submitted options
                foreach ($submittedOptions as $index => $optionData) {
                    $sortOrder = $optionData['sort_order'] ?? $index;
                    $isActive = isset($optionData['is_active']) ? (bool) $optionData['is_active'] : true;

                    if (! empty($optionData['id']) && $existingOptions->has($optionData['id'])) {
                        /** @var CustomFieldOption $existing */
                        $existing = $existingOptions->get($optionData['id']);
                        $existing->update([
                            'label' => $optionData['label'],
                            'value' => $optionData['value'],
                            'sort_order' => $sortOrder,
                            'is_active' => $isActive,
                        ]);
                    } else {
                        $customField->options()->create([
                            'label' => $optionData['label'],
                            'value' => $optionData['value'],
                            'sort_order' => $sortOrder,
                            'is_active' => $isActive,
                        ]);
                    }
                }
            }
        });

        return back()->with('success', "Custom field '{$customField->name}' updated.");
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->authorize('create', CustomFieldDefinition::class);

        $request->validate([
            'definition_ids' => ['required', 'array'],
            'definition_ids.*' => ['integer', 'exists:custom_field_definitions,id'],
        ]);

        $ids = $request->input('definition_ids');
        DB::transaction(function () use ($ids) {
            foreach ($ids as $index => $id) {
                CustomFieldDefinition::query()
                    ->where('id', $id)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return back()->with('success', 'Custom field ordering saved.');
    }

    public function toggle(Request $request, CustomFieldDefinition $customField): RedirectResponse
    {
        $this->authorize('update', $customField);

        $customField->is_active = ! $customField->is_active;
        $customField->save();

        $status = $customField->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Custom field '{$customField->name}' {$status}.");
    }

    public function destroy(Request $request, CustomFieldDefinition $customField): RedirectResponse
    {
        $this->authorize('delete', $customField);

        if ($customField->values()->exists()) {
            throw ValidationException::withMessages([
                'custom_field' => "Cannot delete custom field '{$customField->name}' because records have stored values for it. Deactivate it instead.",
            ]);
        }

        $name = $customField->name;
        $customField->options()->delete();
        $customField->delete();

        return back()->with('success', "Custom field '{$name}' deleted.");
    }
}
