<?php

namespace Database\Seeders;

use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Role;
use Illuminate\Database\Seeder;

class BpoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleCatalogSeeder::class);

        $parentId = OrganizationalUnit::query()
            ->where('code', 'EXEC')
            ->value('id');

        $unit = OrganizationalUnit::query()->firstOrCreate(
            ['code' => 'BPO'],
            [
                'name' => 'BPO & Service Desk',
                'type' => 'department',
                'parent_id' => $parentId,
                'is_active' => true,
            ],
        );

        $bpoAgentRole = Role::query()
            ->where('name', 'BPO Agent')
            ->where('guard_name', (string) config('auth.defaults.guard', 'web'))
            ->first();

        if ($bpoAgentRole !== null) {
            $alreadyLinked = OrganizationalUnitRole::query()
                ->where('organizational_unit_id', $unit->id)
                ->where('role_id', $bpoAgentRole->id)
                ->whereNull('revoked_at')
                ->exists();

            if (! $alreadyLinked) {
                OrganizationalUnitRole::query()->create([
                    'organizational_unit_id' => $unit->id,
                    'role_id' => $bpoAgentRole->id,
                    'include_descendants' => true,
                    'reason' => 'Default BPO & Service Desk unit role',
                ]);
            }
        }

        $this->command?->info('Seeded BPO & Service Desk unit (code: BPO) and BPO roles (BPO Agent, BPO Team Lead, BPO Manager).');
    }
}
