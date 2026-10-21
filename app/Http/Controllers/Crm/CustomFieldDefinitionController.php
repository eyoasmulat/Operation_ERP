<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreCustomFieldDefinitionRequest;
use App\Models\CustomFieldDefinition;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CustomFieldDefinitionController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', CustomFieldDefinition::class);

        return Inertia::render('crm/settings/custom-fields', [
            'definitions' => CustomFieldDefinition::query()->with('options')->orderBy('entity_type')->orderBy('sort_order')->get(),
        ]);
    }

    public function store(StoreCustomFieldDefinitionRequest $request): RedirectResponse
    {
        $this->authorize('create', CustomFieldDefinition::class);

        $definition = CustomFieldDefinition::query()->create(
            $request->safe()->except('options'),
        );

        foreach ($request->input('options', []) as $index => $option) {
            $definition->options()->create([
                'label' => $option['label'],
                'value' => $option['value'],
                'sort_order' => $index,
            ]);
        }

        return back()->with('success', 'Custom field created.');
    }
}
