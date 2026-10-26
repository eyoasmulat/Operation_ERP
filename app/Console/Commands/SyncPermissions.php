<?php

namespace App\Console\Commands;

use App\Authorization\PermissionSynchronizer;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Copy the permissions registered in code into the database; grants brand-new ones to the Company Administrator role and detaches removed ones from roles/users (permission rows themselves are never deleted)';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();

        $this->info("Permissions synced: {$result['created']} created, {$result['updated']} updated.");

        if ($result['detached'] > 0) {
            $this->info("Detached {$result['detached']} assignment(s) for permissions no longer registered in code.");
        }

        if ($result['granted_to_administrator'] > 0) {
            $role = (string) config('authorization.initial_administrator_role', 'Company Administrator');
            $this->info("Granted {$result['granted_to_administrator']} new permission(s) to \"{$role}\".");
        }

        if ($result['unregistered'] !== []) {
            $this->warn('In the database but no longer registered in code (rows left; detached from roles/users):');

            foreach ($result['unregistered'] as $name) {
                $this->line("  - {$name}");
            }
        }

        return self::SUCCESS;
    }
}
