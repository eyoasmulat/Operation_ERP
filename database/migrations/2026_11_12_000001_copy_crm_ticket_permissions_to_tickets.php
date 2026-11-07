<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gives everyone who could use CRM client tickets the matching general ticket
 * permissions, so nobody loses access when the CRM ticket screens are removed.
 * Only copies: the old crm_tickets.* permissions are removed by the next migration.
 */
return new class extends Migration
{
    private const MAP = [
        'crm_tickets.view' => ['tickets.view'],
        'crm_tickets.create' => ['tickets.create'],
        'crm_tickets.update' => ['tickets.update', 'tickets.change_status'],
        'crm_tickets.assign' => ['tickets.assign'],
        'crm_tickets.delete' => ['tickets.delete'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::MAP as $old => $targets) {
            foreach (DB::table('permissions')->where('name', $old)->get() as $oldPermission) {
                foreach ($targets as $targetName) {
                    $newId = DB::table('permissions')
                        ->where('name', $targetName)
                        ->where('guard_name', $oldPermission->guard_name)
                        ->value('id');

                    if (! $newId) {
                        logger()->warning("Permission {$targetName} does not exist; not copied from {$old}.");

                        continue;
                    }

                    // Roles.
                    foreach (DB::table('role_has_permissions')->where('permission_id', $oldPermission->id)->pluck('role_id') as $roleId) {
                        DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $newId, 'role_id' => $roleId]);
                    }

                    // Per-role data scope (own / unit / all ...).
                    foreach (DB::table('role_permission_scopes')->where('permission_id', $oldPermission->id)->get() as $scope) {
                        $exists = DB::table('role_permission_scopes')
                            ->where('role_id', $scope->role_id)->where('permission_id', $newId)->exists();

                        if (! $exists) {
                            DB::table('role_permission_scopes')->insert([
                                'role_id' => $scope->role_id,
                                'permission_id' => $newId,
                                'data_scope' => $scope->data_scope,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }

                    // Permissions given directly to a user.
                    foreach (DB::table('model_has_permissions')->where('permission_id', $oldPermission->id)->get() as $row) {
                        DB::table('model_has_permissions')->insertOrIgnore([
                            'permission_id' => $newId,
                            'model_type' => $row->model_type,
                            'model_id' => $row->model_id,
                        ]);
                    }

                    // Temporary / scoped user grants (skip the old crm_ticket_assignee scope: it has no equivalent id space).
                    $grants = DB::table('user_permission_grants')
                        ->where('permission_id', $oldPermission->id)
                        ->where(fn ($q) => $q->whereNull('scope_type')->orWhere('scope_type', 'organizational_unit'))
                        ->get();

                    foreach ($grants as $grant) {
                        $exists = DB::table('user_permission_grants')
                            ->where('user_id', $grant->user_id)
                            ->where('permission_id', $newId)
                            ->where('effect', $grant->effect)
                            ->where('scope_type', $grant->scope_type)
                            ->where('scope_id', $grant->scope_id)
                            ->exists();

                        if (! $exists) {
                            $copy = (array) $grant;
                            unset($copy['id']);
                            $copy['permission_id'] = $newId;
                            DB::table('user_permission_grants')->insert($copy);
                        }
                    }
                }
            }
        }

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        // Copy only; nothing to undo safely (the copied rows may since have been edited).
    }
};
