<?php

namespace App\Http\Controllers\Crm;

use App\Enums\CrmEntityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreFollowUpRuleRequest;
use App\Http\Requests\Crm\UpdateFollowUpRuleRequest;
use App\Models\FollowUpRule;
use App\Services\Crm\FollowUpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FollowUpRuleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.view') || $user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $search = trim((string) $request->input('search', ''));
        $entity = $request->input('entity');
        $status = $request->input('status');

        $rules = FollowUpRule::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('activity_subject', 'like', "%{$search}%")
                        ->orWhere('trigger_event', 'like', "%{$search}%");
                });
            })
            ->when($entity, fn ($q) => $q->where('trigger_entity', $entity))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('trigger_entity')
            ->orderBy('name')
            ->get();

        $entityOptions = array_map(
            fn (CrmEntityType $type) => [
                'value' => $type->value,
                'label' => ucfirst($type->value),
            ],
            CrmEntityType::cases()
        );

        return Inertia::render('crm/settings/follow-ups', [
            'rules' => $rules,
            'supportedTriggers' => FollowUpService::supportedTriggers(),
            'entityTypes' => $entityOptions,
            'filters' => [
                'search' => $search,
                'entity' => $entity,
                'status' => $status,
            ],
            'can' => [
                'manage' => $user->can('crm_settings.manage') || $user->can('system_settings.update'),
            ],
        ]);
    }

    public function store(StoreFollowUpRuleRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        $rule = FollowUpRule::query()->create($data);

        return back()->with('success', "Follow-up rule '{$rule->name}' created.");
    }

    public function update(UpdateFollowUpRuleRequest $request, FollowUpRule $followUpRule): RedirectResponse
    {
        $data = $request->validated();
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $followUpRule->update($data);

        return back()->with('success', "Follow-up rule '{$followUpRule->name}' updated.");
    }

    public function toggle(Request $request, FollowUpRule $followUpRule): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $followUpRule->is_active = ! $followUpRule->is_active;
        $followUpRule->save();

        $status = $followUpRule->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Follow-up rule '{$followUpRule->name}' {$status}.");
    }

    public function destroy(Request $request, FollowUpRule $followUpRule): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('crm_settings.manage') || $user->can('system_settings.update')), 403);

        $name = $followUpRule->name;
        $followUpRule->delete();

        return back()->with('success', "Follow-up rule '{$name}' deleted.");
    }
}
