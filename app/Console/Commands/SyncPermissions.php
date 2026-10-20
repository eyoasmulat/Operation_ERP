<?php

namespace App\Console\Commands;

use App\Authorization\PermissionSynchronizer;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Copy the permissions registered in code into the database (creates and updates only, never deletes)';

    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();

        $this->info("Permissions synced: {$result['created']} created, {$result['updated']} updated.");

        if ($result['unregistered'] !== []) {
            $this->warn('In the database but no longer registered in code (left untouched):');

            foreach ($result['unregistered'] as $name) {
                $this->line("  - {$name}");
            }
        }

        return self::SUCCESS;
    }
}
