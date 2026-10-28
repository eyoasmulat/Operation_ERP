<?php

namespace App\Console\Commands;

use App\Authorization\PermissionSynchronizer;
use App\Models\Role;
use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class ReportsSyncPermissions extends Command
{
    protected $signature = 'reports:sync-permissions {--no-admin : Do not give the new permissions to the initial administrator role}';

    protected $description = 'Create the reports.* permissions in the database and give them to the initial administrator role';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();
        $this->components->info("Permissions synchronised: {$result['created']} created, {$result['updated']} updated.");

        if ($this->option('no-admin')) {
            return self::SUCCESS;
        }

        $name = (string) config('authorization.initial_administrator_role');

        try {
            $role = $name === '' ? null : Role::query()->where('name', $name)->first();

            if ($role === null) {
                $this->components->warn('Initial administrator role not found: give reports.view, reports.export and reports.view_hr to the roles that need them under Roles & Permissions.');

                return self::SUCCESS;
            }

            $role->givePermissionTo(['reports.view', 'reports.export', 'reports.view_hr']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->components->info("Gave reports.view, reports.export and reports.view_hr to \"{$name}\".");
        } catch (Throwable $e) {
            $this->components->warn('Could not give the permissions to the administrator role automatically ('.$e->getMessage().'). Do it under Roles & Permissions.');
        }

        return self::SUCCESS;
    }
}
