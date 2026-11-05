<?php

namespace App\Http\Requests\Crm;

use App\Enums\CrmEntityType;
use App\Models\FollowUpRule;
use App\Services\Crm\FollowUpService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFollowUpRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->can('crm_settings.manage') || $user->can('crm_settings.view') || $user->can('system_settings.update'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'trigger_entity' => ['sometimes', 'required', Rule::enum(CrmEntityType::class)],
            'trigger_event' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $triggers = FollowUpService::supportedTriggers();
                    $entity = $this->input('trigger_entity');
                    if (! $entity) {
                        $rule = $this->route('follow_up_rule') ?? $this->route('follow_up');
                        if ($rule instanceof FollowUpRule) {
                            $entity = $rule->trigger_entity instanceof CrmEntityType ? $rule->trigger_entity->value : (string) $rule->trigger_entity;
                        }
                    } elseif ($entity instanceof CrmEntityType) {
                        $entity = $entity->value;
                    }
                    $allowed = $triggers[$entity] ?? [];
                    if (! in_array($value, $allowed, true)) {
                        $fail("The selected trigger event is invalid for the entity '{$entity}'.");
                    }
                },
            ],
            'activity_subject' => ['sometimes', 'required', 'string', 'max:255'],
            'due_days' => ['sometimes', 'required', 'integer', 'min:1', 'max:365'],
            'delay_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'actions' => ['nullable', 'array'],
            'actions.*.action_type' => ['nullable', 'string', 'max:50'],
            'actions.*.subject' => ['nullable', 'string', 'max:255'],
            'actions.*.due_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
