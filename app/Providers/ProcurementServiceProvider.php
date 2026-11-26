<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Policies\Procurement\ProcurementOrderPolicy;
use App\Policies\Procurement\ProcurementRequisitionPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Registers procurement module permissions and policies. Run `php artisan permissions:sync` after deploy. */
class ProcurementServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('procurement_requisitions', [
            'view' => 'View purchase requisitions',
            'create' => 'Create and submit purchase requisitions',
            'update' => 'Edit and cancel draft purchase requisitions',
            'approve' => 'Approve submitted purchase requisitions',
            'reject' => 'Reject submitted purchase requisitions',
        ]);

        $registry->module('procurement_orders', [
            'view' => 'View purchase orders and goods receipts',
            'create' => 'Create draft purchase orders and convert approved requisitions',
            'update' => 'Edit draft purchase orders',
            'issue' => 'Issue purchase orders to vendors',
            'receive' => 'Record goods and service receipts (GRN) against purchase orders',
            'cancel' => 'Cancel draft or unreceived purchase orders',
            'convert_to_bill' => 'Convert received purchase orders into Finance draft vendor bills',
        ]);

        Gate::policy(ProcurementRequisition::class, ProcurementRequisitionPolicy::class);
        Gate::policy(ProcurementOrder::class, ProcurementOrderPolicy::class);
    }
}
