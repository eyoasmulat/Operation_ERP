<?php

namespace Database\Seeders;

use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Seeds a 3-tier cascaded ERP organizational hierarchy (Division → Department → Team)
 * and links each unit to its roles from RoleCatalogSeeder via OrganizationalUnitRole,
 * enabling `include_descendants` on supervisory roles so grants cascade down the tree.
 *
 * Safe to run repeatedly: existing units and active unit-role grants are updated
 * idempotently without duplicating rows or overwriting manually assigned leads.
 */
class OrganizationalStructureSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleCatalogSeeder::class);

        $guard = (string) config('auth.defaults.guard', 'web');
        $today = now()->toDateString();

        // Format per unit: 'roles' => ['Role Name' => bool $includeDescendants]
        $units = [
            // ── Tier 1: Root Division ───────────────────────────────────────────
            'EXEC' => [
                'name' => 'Executive Leadership',
                'type' => 'division',
                'parent_code' => null,
                'roles' => [
                    'Company Administrator' => false,
                    'Executive' => true,
                    'Employee' => true,
                ],
            ],

            // ── Tier 2: Functional Divisions ────────────────────────────────────
            'CORP' => [
                'name' => 'Corporate & Shared Services',
                'type' => 'division',
                'parent_code' => 'EXEC',
                'roles' => [
                    'Department Head' => true,
                ],
            ],
            'COMM' => [
                'name' => 'Commercial & Growth',
                'type' => 'division',
                'parent_code' => 'EXEC',
                'roles' => [
                    'Department Head' => true,
                ],
            ],
            'DELIV' => [
                'name' => 'Operations & Service Delivery',
                'type' => 'division',
                'parent_code' => 'EXEC',
                'roles' => [
                    'Department Head' => true,
                    'Operations Manager' => true,
                ],
            ],

            // ── Tier 3: Departments & Child Teams under Corporate ───────────────
            'FIN' => [
                'name' => 'Finance & Accounting',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'Finance Manager' => true,
                    'Accountant' => false,
                    'Employee' => false,
                ],
            ],
            'PROC' => [
                'name' => 'Procurement & Supply',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'Procurement Manager' => true,
                    'Procurement Officer' => false,
                    'Employee' => false,
                ],
            ],
            'INV' => [
                'name' => 'Inventory & Warehouse',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'Warehouse Manager' => true,
                    'Store Keeper' => true,
                    'Employee' => false,
                ],
            ],
            'INV-WH' => [
                'name' => 'Main Warehouse Operations',
                'type' => 'team',
                'parent_code' => 'INV',
                'roles' => [
                    'Store Keeper' => false,
                    'Employee' => false,
                ],
            ],
            'HR' => [
                'name' => 'Human Resources & Payroll',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'HR Manager' => true,
                    'HR Officer' => false,
                    'Payroll Officer' => false,
                    'Employee' => false,
                ],
            ],
            'IT' => [
                'name' => 'IT & Systems',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'System Administrator' => false,
                    'IT Support Officer' => false,
                    'Employee' => false,
                ],
            ],
            'AUD' => [
                'name' => 'Internal Audit & Compliance',
                'type' => 'department',
                'parent_code' => 'CORP',
                'roles' => [
                    'Department Head' => true,
                    'Internal Auditor' => true,
                    'Employee' => false,
                ],
            ],

            // ── Tier 3: Departments & Child Teams under Commercial ──────────────
            'SLS' => [
                'name' => 'Sales & Commercial',
                'type' => 'department',
                'parent_code' => 'COMM',
                'roles' => [
                    'Department Head' => true,
                    'Sales Manager' => true,
                    'Account Executive' => false,
                    'Sales Development Representative' => false,
                    'Employee' => false,
                ],
            ],
            'SLS-ENT' => [
                'name' => 'Enterprise Sales Team',
                'type' => 'team',
                'parent_code' => 'SLS',
                'roles' => [
                    'Account Executive' => false,
                    'Employee' => false,
                ],
            ],
            'SLS-SDR' => [
                'name' => 'Lead Generation & SDR Team',
                'type' => 'team',
                'parent_code' => 'SLS',
                'roles' => [
                    'Sales Development Representative' => false,
                    'Employee' => false,
                ],
            ],
            'MKT' => [
                'name' => 'Marketing & Growth',
                'type' => 'department',
                'parent_code' => 'COMM',
                'roles' => [
                    'Department Head' => true,
                    'Marketing Manager' => true,
                    'Employee' => false,
                ],
            ],
            'SUP' => [
                'name' => 'Customer Support & Success',
                'type' => 'department',
                'parent_code' => 'COMM',
                'roles' => [
                    'Department Head' => true,
                    'Team Leader' => true,
                    'Customer Support Specialist' => false,
                    'Employee' => false,
                ],
            ],

            // ── Tier 3: Departments & Child Teams under Delivery ────────────────
            'OPS' => [
                'name' => 'Operations & Project Delivery',
                'type' => 'department',
                'parent_code' => 'DELIV',
                'roles' => [
                    'Department Head' => true,
                    'Operations Manager' => true,
                    'Project Manager' => true,
                    'Team Leader' => true,
                    'Project Member' => false,
                    'Employee' => false,
                ],
            ],
            'OPS-PMO' => [
                'name' => 'Project Management Office',
                'type' => 'team',
                'parent_code' => 'OPS',
                'roles' => [
                    'Project Manager' => false,
                    'Project Member' => false,
                    'Employee' => false,
                ],
            ],
            'BPO' => [
                'name' => 'BPO & Service Desk',
                'type' => 'department',
                'parent_code' => 'DELIV',
                'roles' => [
                    'Department Head' => true,
                    'BPO Manager' => true,
                    'BPO Team Lead' => true,
                    'BPO Agent' => true,
                    'Customer Support Specialist' => false,
                    'Employee' => false,
                ],
            ],
            'BPO-SD' => [
                'name' => 'Service Desk Tier 1',
                'type' => 'team',
                'parent_code' => 'BPO',
                'roles' => [
                    'BPO Agent' => false,
                    'Employee' => false,
                ],
            ],
        ];

        $roleMap = Role::query()
            ->where('guard_name', $guard)
            ->pluck('id', 'name')
            ->all();

        $assignedCount = 0;
        $updatedCount = 0;

        DB::transaction(function () use ($units, $roleMap, $today, &$assignedCount, &$updatedCount): void {
            /** @var array<string, OrganizationalUnit> $createdUnits */
            $createdUnits = [];

            foreach ($units as $code => $definition) {
                $parentId = null;
                if ($definition['parent_code'] !== null) {
                    $parent = $createdUnits[$definition['parent_code']]
                        ?? OrganizationalUnit::query()->where('code', $definition['parent_code'])->first();
                    $parentId = $parent?->id;
                }

                $unit = OrganizationalUnit::query()->firstOrCreate(
                    ['code' => $code],
                    [
                        'name' => $definition['name'],
                        'type' => $definition['type'],
                        'parent_id' => $parentId,
                        'is_active' => true,
                        'starts_on' => $today,
                    ],
                );

                if ($parentId !== null && (int) $unit->parent_id !== (int) $parentId) {
                    $unit->update(['parent_id' => $parentId]);
                }

                $createdUnits[$code] = $unit;

                foreach ($definition['roles'] as $roleName => $includeDescendants) {
                    $roleId = $roleMap[$roleName] ?? null;
                    if ($roleId === null) {
                        throw new InvalidArgumentException("Role [{$roleName}] was not found after RoleCatalogSeeder.");
                    }

                    $existing = OrganizationalUnitRole::query()
                        ->where('organizational_unit_id', $unit->id)
                        ->where('role_id', $roleId)
                        ->whereNull('revoked_at')
                        ->first();

                    if ($existing === null) {
                        OrganizationalUnitRole::query()->create([
                            'organizational_unit_id' => $unit->id,
                            'role_id' => $roleId,
                            'include_descendants' => $includeDescendants,
                            'reason' => "Default role pool for {$unit->name}",
                        ]);
                        $assignedCount++;
                    } elseif ((bool) $existing->include_descendants !== $includeDescendants) {
                        $existing->update(['include_descendants' => $includeDescendants]);
                        $updatedCount++;
                    }
                }
            }
        });

        $this->command?->info(sprintf(
            'Seeded %d cascaded organizational units (%d new role grants, %d updated cascade flags).',
            count($units),
            $assignedCount,
            $updatedCount,
        ));
    }
}
