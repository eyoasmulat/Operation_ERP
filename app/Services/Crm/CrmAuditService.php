<?php

namespace App\Services\Crm;

use App\Models\CrmAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CrmAuditService
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(Model $model, string $action, ?User $user, array $properties = []): void
    {
        $safe = $this->withoutSecrets($properties);

        CrmAuditLog::query()->create([
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'action' => $action,
            'user_id' => $user?->id,
            'properties' => $safe === [] ? null : $safe,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function withoutSecrets(array $properties): array
    {
        $blocked = ['password', 'password_confirmation', 'remember_token', 'token', 'content', 'file'];

        return collect($properties)
            ->reject(fn ($value, $key) => in_array((string) $key, $blocked, true))
            ->all();
    }
}
