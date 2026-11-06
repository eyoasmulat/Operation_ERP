<?php

namespace App\Http\Requests\Crm;

use App\Enums\CrmEntityType;
use App\Services\Crm\FollowUpService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFollowUpRuleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'trigger_entity' => ['required', Rule::enum(CrmEntityType::class)],
            'trigger_event' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $triggers = FollowUpService::supportedTriggers();
                    $entity = is_string($this->input('trigger_entity')) ? $this->input('trigger_entity') : ($this->input('trigger_entity')?->value ?? null);
                    $allowed = $triggers[$entity] ?? [];
                    if (! in_array($value, $allowed, true)) {
                        $fail("The selected trigger event is invalid for the entity '{$entity}'.");
                    }
                },
            ],
            'activity_subject' => ['required', 'string', 'max:255'],
            'due_days' => ['required', 'integer', 'min:1', 'max:365'],
            'delay_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'actions' => ['nullable', 'array'],
            'actions.*.action_type' => ['nullable', 'string', 'max:50'],
            'actions.*.subject' => ['nullable', 'string', 'max:255'],
            'actions.*.due_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
