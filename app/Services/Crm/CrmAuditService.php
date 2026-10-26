<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CrmAuditService
{
    public function __construct(private readonly AuditTrail $trail) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(Model $model, string $action, ?User $user, array $properties = []): void
    {
        // "customer.created", "lead.converted", "opportunity.stage_changed" ...
        $event = Str::snake(class_basename($model)).'.'.$action;

        $this->trail->record($event, $model, null, $properties === [] ? null : $properties, null, $user);
    }
}
