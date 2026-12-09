<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateExecutiveDigestSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('system_settings.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'send_at' => ['required', 'date_format:H:i'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['required', 'string', Rule::in(array_keys((array) config('executive_digest.sections')))],
            'cost_center_budget_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'escalation_pending_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'recipient_role_ids' => ['present', 'array'],
            'recipient_role_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')->where('is_active', true),
            ],
            'recipient_user_ids' => ['present', 'array'],
            'recipient_user_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->whereNull('deactivated_at'),
            ],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['recipient_role_ids', 'recipient_user_ids'])) {
                    return;
                }

                foreach ($this->input('recipient_role_ids', []) as $roleId) {
                    $hasPermission = Role::query()
                        ->whereKey($roleId)
                        ->whereHas('permissions', fn ($query) => $query->where('name', 'executive_digest.receive'))
                        ->exists();

                    if (! $hasPermission) {
                        $validator->errors()->add('recipient_role_ids', 'Each selected role must have the Executive Digest permission.');
                        break;
                    }
                }

                foreach ($this->input('recipient_user_ids', []) as $userId) {
                    $user = User::query()->find($userId);

                    if ($user === null || ! $user->can('executive_digest.receive')) {
                        $validator->errors()->add('recipient_user_ids', 'Each selected user must have the Executive Digest permission.');
                        break;
                    }
                }
            },
        ];
    }
}
