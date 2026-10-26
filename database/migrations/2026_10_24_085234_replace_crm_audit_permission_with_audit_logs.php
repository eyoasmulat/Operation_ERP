<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $guard = (string) config('auth.defaults.guard', 'web');
        $rolePivot = (string) config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $modelPivot = (string) config('permission.table_names.model_has_permissions', 'model_has_permissions');

        $oldId = DB::table('permissions')->where('name', 'crm_audit.view')->where('guard_name', $guard)->value('id');
        $newId = DB::table('permissions')->where('name', 'audit_logs.view')->where('guard_name', $guard)->value('id');

        if ($oldId !== null && $newId !== null) {
            foreach (DB::table($rolePivot)->where('permission_id', $oldId)->pluck('role_id') as $roleId) {
                DB::table($rolePivot)->insertOrIgnore([
                    'permission_id' => $newId,
                    'role_id' => $roleId,
                ]);
            }

            foreach (DB::table($modelPivot)->where('permission_id', $oldId)->get(['model_id', 'model_type']) as $row) {
                DB::table($modelPivot)->insertOrIgnore([
                    'permission_id' => $newId,
                    'model_id' => $row->model_id,
                    'model_type' => $row->model_type,
                ]);
            }
        }

        if ($oldId !== null) {
            DB::table($rolePivot)->where('permission_id', $oldId)->delete();
            DB::table($modelPivot)->where('permission_id', $oldId)->delete();
        }

        $adminRoleId = DB::table('roles')
            ->where('name', (string) config('authorization.initial_administrator_role', 'Company Administrator'))
            ->where('guard_name', $guard)
            ->value('id');

        if ($adminRoleId === null) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', $guard)
            ->where(function ($query): void {
                $query->where('name', 'like', 'performance.%')
                    ->orWhere('name', 'audit_logs.view');
            })
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table($rolePivot)->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $adminRoleId,
            ]);
        }
    }

    public function down(): void
    {
        // Irreversible data repair — the CRM-only permission is gone from the catalogue.
    }
};
