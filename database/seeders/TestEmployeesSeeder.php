<?php

namespace Database\Seeders;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds one test employee/user for every role in RoleCatalogSeeder across all 20
 * cascaded organizational units from OrganizationalStructureSeeder, wiring unit
 * memberships and unit leads so every approval, scope and notification path can
 * be tested out of the box (password: "password").
 */
class TestEmployeesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OrganizationalStructureSeeder::class);

        $idSequence = app(IdSequenceService::class);
        $unitService = app(OrganizationalUnitService::class);
        $guard = (string) config('auth.defaults.guard', 'web');
        $actor = User::query()->where('email', 'superadmin@erp.com')->first() ?? User::query()->first();

        $roleMap = Role::query()
            ->where('guard_name', $guard)
            ->pluck('id', 'name')
            ->all();

        $passwordHash = Hash::make('password');

        // Ensure the primary superadmin also has an EmployeeProfile + EXEC membership when present.
        if ($actor !== null) {
            $execUnit = OrganizationalUnit::query()->where('code', 'EXEC')->first();
            $adminProfile = EmployeeProfile::query()->where('user_id', $actor->id)->first();
            if ($adminProfile === null && $execUnit !== null) {
                $adminProfile = EmployeeProfile::query()->create([
                    'user_id' => $actor->id,
                    'employee_number' => $idSequence->next('employee'),
                    'full_name' => $actor->name,
                    'work_email' => $actor->email,
                    'job_title' => 'Company Administrator',
                    'employment_status' => 'active',
                    'organizational_unit_id' => $execUnit->id,
                    'start_date' => now()->subYear()->toDateString(),
                ]);
                $adminRoleId = $roleMap['Company Administrator'] ?? null;
                $unitService->addMember(
                    $execUnit,
                    $adminProfile,
                    primary: true,
                    roleIds: $adminRoleId !== null ? [$adminRoleId] : [],
                    actor: $actor,
                );
            }
        }

        // 28 dedicated test users covering all 28 roles & all 20 units (+ superadmin = 29 total).
        $roster = [
            // ── Tier 1: EXEC ────────────────────────────────────────────────────
            [
                'unit_code' => 'EXEC',
                'name' => 'Abebe Bikila',
                'email' => 'executive@erp.com',
                'job_title' => 'Chief Executive Officer',
                'phone' => '+251 91 100 0001',
                'roles' => ['Executive'],
                'unit_lead' => true,
            ],

            // ── Tier 2: Functional Divisions ────────────────────────────────────
            [
                'unit_code' => 'CORP',
                'name' => 'Selamawit Tadesse',
                'email' => 'corp.head@erp.com',
                'job_title' => 'Director of Corporate Services',
                'phone' => '+251 91 100 0002',
                'roles' => ['Department Head'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'COMM',
                'name' => 'Samuel Getachew',
                'email' => 'comm.head@erp.com',
                'job_title' => 'Director of Commercial & Growth',
                'phone' => '+251 91 100 0003',
                'roles' => ['Department Head'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'DELIV',
                'name' => 'Robel Mulugeta',
                'email' => 'operations.manager@erp.com',
                'job_title' => 'Director of Operations & Delivery',
                'phone' => '+251 91 100 0004',
                'roles' => ['Operations Manager'],
                'unit_lead' => true,
            ],

            // ── Tier 3: Corporate & Shared Services ─────────────────────────────
            [
                'unit_code' => 'FIN',
                'name' => 'Dawit Mekonnen',
                'email' => 'finance.manager@erp.com',
                'job_title' => 'Finance Manager',
                'phone' => '+251 91 100 0005',
                'roles' => ['Finance Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'FIN',
                'name' => 'Hana Girma',
                'email' => 'accountant@erp.com',
                'job_title' => 'Senior Accountant',
                'phone' => '+251 91 100 0006',
                'roles' => ['Accountant'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'PROC',
                'name' => 'Yohannes Tesfaye',
                'email' => 'procurement.manager@erp.com',
                'job_title' => 'Procurement Manager',
                'phone' => '+251 91 100 0007',
                'roles' => ['Procurement Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'PROC',
                'name' => 'Meron Kebede',
                'email' => 'procurement.officer@erp.com',
                'job_title' => 'Procurement Officer',
                'phone' => '+251 91 100 0008',
                'roles' => ['Procurement Officer'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'INV',
                'name' => 'Solomon Bekele',
                'email' => 'warehouse.manager@erp.com',
                'job_title' => 'Warehouse & Inventory Manager',
                'phone' => '+251 91 100 0009',
                'roles' => ['Warehouse Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'INV-WH',
                'name' => 'Kassahun Alemu',
                'email' => 'store.keeper@erp.com',
                'job_title' => 'Lead Store Keeper',
                'phone' => '+251 91 100 0010',
                'roles' => ['Store Keeper'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'HR',
                'name' => 'Tigist Hailu',
                'email' => 'hr.manager@erp.com',
                'job_title' => 'HR Manager',
                'phone' => '+251 91 100 0011',
                'roles' => ['HR Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'HR',
                'name' => 'Rahel Assefa',
                'email' => 'hr.officer@erp.com',
                'job_title' => 'HR Officer',
                'phone' => '+251 91 100 0012',
                'roles' => ['HR Officer'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'HR',
                'name' => 'Bereket Tsegaye',
                'email' => 'payroll.officer@erp.com',
                'job_title' => 'Payroll Officer',
                'phone' => '+251 91 100 0013',
                'roles' => ['Payroll Officer'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'IT',
                'name' => 'Elias Worku',
                'email' => 'sysadmin@erp.com',
                'job_title' => 'System Administrator',
                'phone' => '+251 91 100 0014',
                'roles' => ['System Administrator'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'IT',
                'name' => 'Nahom Dereje',
                'email' => 'it.support@erp.com',
                'job_title' => 'IT Support Officer',
                'phone' => '+251 91 100 0015',
                'roles' => ['IT Support Officer'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'AUD',
                'name' => 'Lidia Fekadu',
                'email' => 'internal.auditor@erp.com',
                'job_title' => 'Internal Auditor',
                'phone' => '+251 91 100 0016',
                'roles' => ['Internal Auditor'],
                'unit_lead' => true,
            ],

            // ── Tier 3: Commercial & Growth ─────────────────────────────────────
            [
                'unit_code' => 'SLS',
                'name' => 'Elena Rostova',
                'email' => 'sales.manager@erp.com',
                'job_title' => 'Sales Manager',
                'phone' => '+251 91 100 0017',
                'roles' => ['Sales Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'SLS-ENT',
                'name' => 'Marcus Vance',
                'email' => 'account.executive@erp.com',
                'job_title' => 'Account Executive',
                'phone' => '+251 91 100 0018',
                'roles' => ['Account Executive'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'SLS-SDR',
                'name' => 'Bethelhem Negash',
                'email' => 'sdr@erp.com',
                'job_title' => 'Sales Development Representative',
                'phone' => '+251 91 100 0019',
                'roles' => ['Sales Development Representative'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'MKT',
                'name' => 'Mekdes Desta',
                'email' => 'marketing.manager@erp.com',
                'job_title' => 'Marketing Manager',
                'phone' => '+251 91 100 0020',
                'roles' => ['Marketing Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'SUP',
                'name' => 'Natnael Lemma',
                'email' => 'support.lead@erp.com',
                'job_title' => 'Support Team Leader',
                'phone' => '+251 91 100 0021',
                'roles' => ['Team Leader'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'SUP',
                'name' => 'Sara Ayele',
                'email' => 'support.specialist@erp.com',
                'job_title' => 'Customer Support Specialist',
                'phone' => '+251 91 100 0022',
                'roles' => ['Customer Support Specialist'],
                'unit_lead' => false,
            ],

            // ── Tier 3: Operations, Projects & BPO ──────────────────────────────
            [
                'unit_code' => 'OPS',
                'name' => 'Daniel Haile',
                'email' => 'project.manager@erp.com',
                'job_title' => 'Project Manager',
                'phone' => '+251 91 100 0023',
                'roles' => ['Project Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'OPS-PMO',
                'name' => 'Beth Harmon',
                'email' => 'project.member@erp.com',
                'job_title' => 'Project Delivery Specialist',
                'phone' => '+251 91 100 0024',
                'roles' => ['Project Member'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'OPS-PMO',
                'name' => 'Abel Teshome',
                'email' => 'employee@erp.com',
                'job_title' => 'Operations Associate',
                'phone' => '+251 91 100 0025',
                'roles' => ['Employee'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'Hiwot Sisay',
                'email' => 'bpo.manager@erp.com',
                'job_title' => 'BPO Manager',
                'phone' => '+251 91 100 0026',
                'roles' => ['BPO Manager'],
                'unit_lead' => true,
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'Tariku Zewdu',
                'email' => 'bpo.lead@erp.com',
                'job_title' => 'BPO Team Lead',
                'phone' => '+251 91 100 0027',
                'roles' => ['BPO Team Lead'],
                'unit_lead' => false,
            ],
            [
                'unit_code' => 'BPO-SD',
                'name' => 'Mahlet Kassaye',
                'email' => 'bpo.agent@erp.com',
                'job_title' => 'BPO Service Desk Agent',
                'phone' => '+251 91 100 0028',
                'roles' => ['BPO Agent'],
                'unit_lead' => true,
            ],
        ];

        $createdUsers = 0;

        foreach ($roster as $data) {
            $unit = OrganizationalUnit::query()->where('code', $data['unit_code'])->first();
            if ($unit === null) {
                continue;
            }

            $user = User::query()->firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $passwordHash,
                    'email_verified_at' => now(),
                ],
            );

            if ($user->wasRecentlyCreated) {
                $createdUsers++;
            }

            $profile = EmployeeProfile::query()->where('user_id', $user->id)->first();
            if ($profile === null) {
                $profile = EmployeeProfile::query()->create([
                    'user_id' => $user->id,
                    'employee_number' => $idSequence->next('employee'),
                    'full_name' => $data['name'],
                    'work_email' => $data['email'],
                    'job_title' => $data['job_title'],
                    'employment_status' => 'active',
                    'organizational_unit_id' => $unit->id,
                    'phone' => $data['phone'],
                    'start_date' => now()->subMonths(6)->toDateString(),
                ]);
            }

            $roleIds = [];
            foreach ($data['roles'] as $roleName) {
                if (isset($roleMap[$roleName])) {
                    $roleIds[] = $roleMap[$roleName];
                }
            }

            $membership = $unit->memberships()
                ->where('employee_profile_id', $profile->id)
                ->whereNull('ended_at')
                ->first();

            if ($membership === null) {
                $unitService->addMember($unit, $profile, primary: true, roleIds: $roleIds, actor: $actor);
            } else {
                $membership->roles()->sync($roleIds);
                $user->syncRoles(Role::query()->whereIn('id', $roleIds)->get());
            }

            if (! empty($data['unit_lead']) && (int) $unit->lead_employee_profile_id !== (int) $profile->id) {
                $unitService->update($unit, ['lead_employee_profile_id' => $profile->id], $actor);
            }
        }

        $this->command?->info(sprintf(
            'Seeded test roster: %d new user(s), %d total users across %d organizational units and %d roles.',
            $createdUsers,
            User::query()->count(),
            OrganizationalUnit::query()->count(),
            Role::query()->where('guard_name', $guard)->count(),
        ));
    }
}
