<?php

namespace Database\Seeders;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class TestEmployeesSeeder extends Seeder
{
    public function run(): void
    {
        $idSequence = app(IdSequenceService::class);
        $unitService = app(OrganizationalUnitService::class);
        $firstAdmin = User::query()->first();

        // 1. Define unit roles pools for each unit
        $unitRolePools = [
            'HR' => ['HR Manager', 'HR Officer', 'Employee'],
            'MKT' => ['Marketing Manager', 'Employee'],
            'CCT' => ['Team Leader', 'Employee'],
            'PROD' => ['Operations Manager', 'Team Leader', 'Employee'],
            'VID' => ['Team Leader', 'Employee'],
            'DEV' => ['Team Leader', 'Project Member', 'Employee'],
            'BPO' => ['Customer Support Specialist', 'Team Leader', 'Employee'],
            'CAP' => ['Customer Support Specialist', 'Employee'],
            'SALE' => ['Sales Manager', 'Account Executive', 'Sales Development Representative', 'Employee'],
            'IT' => ['System Administrator', 'IT Support Officer', 'Employee'],
            'MGT' => ['Company Administrator', 'Executive', 'Department Head', 'Team Leader', 'Employee'],
            'PMO' => ['Project Manager', 'Project Member', 'Employee'],
        ];

        $roleMap = Role::query()->pluck('id', 'name')->all();

        foreach ($unitRolePools as $unitCode => $roleNames) {
            $unit = OrganizationalUnit::query()->where('code', $unitCode)->first();
            if (! $unit) {
                continue;
            }

            foreach ($roleNames as $roleName) {
                if (isset($roleMap[$roleName])) {
                    OrganizationalUnitRole::updateOrCreate(
                        ['organizational_unit_id' => $unit->id, 'role_id' => $roleMap[$roleName]],
                        [
                            'reason' => "Default role pool for {$unit->name}",
                            'revoked_at' => null,
                            'include_descendants' => false,
                            'starts_at' => now()->subMonth(),
                        ]
                    );
                }
            }
        }

        // 2. Define 56 employees distributed across all 12 units to reach ~6 employees per unit
        $newEmployees = [
            // Human Resource (3 existing + 3 new = 6 total)
            [
                'unit_code' => 'HR',
                'name' => 'Marcus Vance',
                'email' => 'marcus.vance@erp.com',
                'job_title' => 'Senior HR Specialist',
                'phone' => '+251 91 123 4501',
                'roles' => ['HR Officer', 'Employee'],
            ],
            [
                'unit_code' => 'HR',
                'name' => 'Elena Rostova',
                'email' => 'elena.rostova@erp.com',
                'job_title' => 'Talent Acquisition Lead',
                'phone' => '+251 91 123 4502',
                'roles' => ['HR Officer', 'Employee'],
            ],
            [
                'unit_code' => 'HR',
                'name' => 'Samuel Kassa',
                'email' => 'samuel.kassa@erp.com',
                'job_title' => 'Payroll & Benefits Officer',
                'phone' => '+251 91 123 4503',
                'roles' => ['HR Officer', 'Employee'],
            ],

            // Marketing (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'MKT',
                'name' => 'Maya Lin',
                'email' => 'maya.lin@erp.com',
                'job_title' => 'Senior Brand Strategist',
                'phone' => '+251 91 123 4504',
                'roles' => ['Marketing Manager', 'Employee'],
            ],
            [
                'unit_code' => 'MKT',
                'name' => 'David Kim',
                'email' => 'david.kim@erp.com',
                'job_title' => 'Digital Marketing Specialist',
                'phone' => '+251 91 123 4505',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'MKT',
                'name' => 'Sarah Jenkins',
                'email' => 'sarah.jenkins@erp.com',
                'job_title' => 'SEO & Growth Lead',
                'phone' => '+251 91 123 4506',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'MKT',
                'name' => 'Aaron Brooks',
                'email' => 'aaron.brooks@erp.com',
                'job_title' => 'Social Media Manager',
                'phone' => '+251 91 123 4507',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'MKT',
                'name' => 'Chloe Dubois',
                'email' => 'chloe.dubois@erp.com',
                'job_title' => 'Marketing Data Analyst',
                'phone' => '+251 91 123 4508',
                'roles' => ['Employee'],
            ],

            // Content Creation Team (2 existing + 4 new = 6 total)
            [
                'unit_code' => 'CCT',
                'name' => "Liam O'Connor",
                'email' => 'liam.oconnor@erp.com',
                'job_title' => 'Senior Copywriter',
                'phone' => '+251 91 123 4509',
                'roles' => ['Team Leader', 'Employee'],
            ],
            [
                'unit_code' => 'CCT',
                'name' => 'Rachel Green',
                'email' => 'rachel.green@erp.com',
                'job_title' => 'Graphic Designer',
                'phone' => '+251 91 123 4510',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'CCT',
                'name' => 'Tsegaye Alemu',
                'email' => 'tsegaye.alemu@erp.com',
                'job_title' => 'Multimedia Producer',
                'phone' => '+251 91 123 4511',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'CCT',
                'name' => 'Nicole Kidman',
                'email' => 'nicole.kidman@erp.com',
                'job_title' => 'Technical Writer',
                'phone' => '+251 91 123 4512',
                'roles' => ['Employee'],
            ],

            // Production (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'PROD',
                'name' => 'Jordan Rivera',
                'email' => 'jordan.rivera@erp.com',
                'job_title' => 'Production Supervisor',
                'phone' => '+251 91 123 4513',
                'roles' => ['Operations Manager', 'Employee'],
            ],
            [
                'unit_code' => 'PROD',
                'name' => 'Fatima Zahra',
                'email' => 'fatima.zahra@erp.com',
                'job_title' => 'Quality Assurance Lead',
                'phone' => '+251 91 123 4514',
                'roles' => ['Team Leader', 'Employee'],
            ],
            [
                'unit_code' => 'PROD',
                'name' => 'Kevin Zhang',
                'email' => 'kevin.zhang@erp.com',
                'job_title' => 'Workflow Coordinator',
                'phone' => '+251 91 123 4515',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'PROD',
                'name' => 'Daniel Tesfaye',
                'email' => 'daniel.tesfaye@erp.com',
                'job_title' => 'Operations Analyst',
                'phone' => '+251 91 123 4516',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'PROD',
                'name' => 'Amara Okafor',
                'email' => 'amara.okafor@erp.com',
                'job_title' => 'Logistics Specialist',
                'phone' => '+251 91 123 4517',
                'roles' => ['Employee'],
            ],

            // Video Editors (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'VID',
                'name' => 'Lucas Silva',
                'email' => 'lucas.silva@erp.com',
                'job_title' => 'Lead Motion Designer',
                'phone' => '+251 91 123 4518',
                'roles' => ['Team Leader', 'Employee'],
            ],
            [
                'unit_code' => 'VID',
                'name' => 'Hanna Bekele',
                'email' => 'hanna.bekele@erp.com',
                'job_title' => 'Senior Video Editor',
                'phone' => '+251 91 123 4519',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'VID',
                'name' => 'Oliver Schmidt',
                'email' => 'oliver.schmidt@erp.com',
                'job_title' => 'Sound Engineer',
                'phone' => '+251 91 123 4520',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'VID',
                'name' => 'Zoe Martinez',
                'email' => 'zoe.martinez@erp.com',
                'job_title' => 'Visual Effects Artist',
                'phone' => '+251 91 123 4521',
                'roles' => ['Employee'],
            ],
            [
                'unit_code' => 'VID',
                'name' => 'Ethan Wright',
                'email' => 'ethan.wright@erp.com',
                'job_title' => 'Junior Video Editor',
                'phone' => '+251 91 123 4522',
                'roles' => ['Employee'],
            ],

            // Developers (2 existing + 4 new = 6 total)
            [
                'unit_code' => 'DEV',
                'name' => 'Alex Morgan',
                'email' => 'alex.morgan@erp.com',
                'job_title' => 'Lead Fullstack Engineer',
                'phone' => '+251 91 123 4523',
                'roles' => ['Team Leader', 'Project Member', 'Employee'],
            ],
            [
                'unit_code' => 'DEV',
                'name' => 'Biruk Tadesse',
                'email' => 'biruk.tadesse@erp.com',
                'job_title' => 'Senior Backend Developer',
                'phone' => '+251 91 123 4524',
                'roles' => ['Project Member', 'Employee'],
            ],
            [
                'unit_code' => 'DEV',
                'name' => 'Emily Watson',
                'email' => 'emily.watson@erp.com',
                'job_title' => 'Frontend Specialist',
                'phone' => '+251 91 123 4525',
                'roles' => ['Project Member', 'Employee'],
            ],
            [
                'unit_code' => 'DEV',
                'name' => 'Carlos Mendez',
                'email' => 'carlos.mendez@erp.com',
                'job_title' => 'DevOps & Cloud Engineer',
                'phone' => '+251 91 123 4526',
                'roles' => ['Project Member', 'Employee'],
            ],

            // BPO Services (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'BPO',
                'name' => 'Priya Sharma',
                'email' => 'priya.sharma@erp.com',
                'job_title' => 'BPO Team Lead',
                'phone' => '+251 91 123 4527',
                'roles' => ['Team Leader', 'Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'Thomas Mueller',
                'email' => 'thomas.mueller@erp.com',
                'job_title' => 'Senior Support Specialist',
                'phone' => '+251 91 123 4528',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'Meron Hailu',
                'email' => 'meron.hailu@erp.com',
                'job_title' => 'Quality Assurance Agent',
                'phone' => '+251 91 123 4529',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'James Wilson',
                'email' => 'james.wilson@erp.com',
                'job_title' => 'Inbound Support Agent',
                'phone' => '+251 91 123 4530',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'BPO',
                'name' => 'Aisha Patel',
                'email' => 'aisha.patel@erp.com',
                'job_title' => 'Tier-2 Support Escalation Specialist',
                'phone' => '+251 91 123 4531',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],

            // Client A Pod (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'CAP',
                'name' => 'Nathan Drake',
                'email' => 'nathan.drake@erp.com',
                'job_title' => 'Pod Account Lead',
                'phone' => '+251 91 123 4532',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'CAP',
                'name' => 'Selamawit Desta',
                'email' => 'selamawit.desta@erp.com',
                'job_title' => 'Dedicated Client Specialist',
                'phone' => '+251 91 123 4533',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'CAP',
                'name' => 'Benjamin Clark',
                'email' => 'benjamin.clark@erp.com',
                'job_title' => 'Client Liaison Agent',
                'phone' => '+251 91 123 4534',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'CAP',
                'name' => 'Lisa Wang',
                'email' => 'lisa.wang@erp.com',
                'job_title' => 'Shift Supervisor',
                'phone' => '+251 91 123 4535',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],
            [
                'unit_code' => 'CAP',
                'name' => 'Ryan Cooper',
                'email' => 'ryan.cooper@erp.com',
                'job_title' => 'Junior Pod Associate',
                'phone' => '+251 91 123 4536',
                'roles' => ['Customer Support Specialist', 'Employee'],
            ],

            // Sales (3 existing + 4 new = 7 total)
            [
                'unit_code' => 'SALE',
                'name' => 'Victoria Sterling',
                'email' => 'victoria.sterling@erp.com',
                'job_title' => 'Senior Account Executive',
                'phone' => '+251 91 123 4537',
                'roles' => ['Account Executive', 'Employee'],
            ],
            [
                'unit_code' => 'SALE',
                'name' => 'Dawit Kebede',
                'email' => 'dawit.kebede@erp.com',
                'job_title' => 'Enterprise Sales Executive',
                'phone' => '+251 91 123 4538',
                'roles' => ['Account Executive', 'Employee'],
            ],
            [
                'unit_code' => 'SALE',
                'name' => 'Jonathan Reed',
                'email' => 'jonathan.reed@erp.com',
                'job_title' => 'Senior Sales Development Rep',
                'phone' => '+251 91 123 4539',
                'roles' => ['Sales Development Representative', 'Employee'],
            ],
            [
                'unit_code' => 'SALE',
                'name' => 'Claire Bennett',
                'email' => 'claire.bennett@erp.com',
                'job_title' => 'Inbound SDR Specialist',
                'phone' => '+251 91 123 4540',
                'roles' => ['Sales Development Representative', 'Employee'],
            ],

            // IT & Systems (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'IT',
                'name' => 'Simon Peter',
                'email' => 'simon.peter@erp.com',
                'job_title' => 'Senior System Administrator',
                'phone' => '+251 91 123 4541',
                'roles' => ['System Administrator', 'Employee'],
            ],
            [
                'unit_code' => 'IT',
                'name' => 'Yared Mengistu',
                'email' => 'yared.mengistu@erp.com',
                'job_title' => 'Network Infrastructure Engineer',
                'phone' => '+251 91 123 4542',
                'roles' => ['System Administrator', 'Employee'],
            ],
            [
                'unit_code' => 'IT',
                'name' => 'Oscar Morales',
                'email' => 'oscar.morales@erp.com',
                'job_title' => 'Information Security Analyst',
                'phone' => '+251 91 123 4543',
                'roles' => ['System Administrator', 'Employee'],
            ],
            [
                'unit_code' => 'IT',
                'name' => 'Natalie Portman',
                'email' => 'natalie.portman@erp.com',
                'job_title' => 'IT Helpdesk Technician',
                'phone' => '+251 91 123 4544',
                'roles' => ['IT Support Officer', 'Employee'],
            ],
            [
                'unit_code' => 'IT',
                'name' => 'George Young',
                'email' => 'george.young@erp.com',
                'job_title' => 'Desktop Support Specialist',
                'phone' => '+251 91 123 4545',
                'roles' => ['IT Support Officer', 'Employee'],
            ],

            // Management (0 existing + 6 new = 6 total)
            [
                'unit_code' => 'MGT',
                'name' => 'Elizabeth Warren',
                'email' => 'elizabeth.warren@erp.com',
                'job_title' => 'Chief Operating Officer',
                'phone' => '+251 91 123 4546',
                'roles' => ['Company Administrator', 'Executive', 'Employee'],
            ],
            [
                'unit_code' => 'MGT',
                'name' => 'Robert Vance',
                'email' => 'robert.vance@erp.com',
                'job_title' => 'Managing Director',
                'phone' => '+251 91 123 4547',
                'roles' => ['Executive', 'Employee'],
            ],
            [
                'unit_code' => 'MGT',
                'name' => 'Abebe Bikila',
                'email' => 'abebe.bikila@erp.com',
                'job_title' => 'General Manager',
                'phone' => '+251 91 123 4548',
                'roles' => ['Department Head', 'Employee'],
            ],
            [
                'unit_code' => 'MGT',
                'name' => 'Diana Prince',
                'email' => 'diana.prince@erp.com',
                'job_title' => 'VP of Strategic Operations',
                'phone' => '+251 91 123 4549',
                'roles' => ['Executive', 'Department Head', 'Employee'],
            ],
            [
                'unit_code' => 'MGT',
                'name' => 'Christian Taylor',
                'email' => 'christian.taylor@erp.com',
                'job_title' => 'Regional Director',
                'phone' => '+251 91 123 4550',
                'roles' => ['Department Head', 'Employee'],
            ],
            [
                'unit_code' => 'MGT',
                'name' => 'Maya Angelou',
                'email' => 'maya.angelou@erp.com',
                'job_title' => 'Corporate Strategy Lead',
                'phone' => '+251 91 123 4551',
                'roles' => ['Team Leader', 'Employee'],
            ],

            // Project Managers (1 existing + 5 new = 6 total)
            [
                'unit_code' => 'PMO',
                'name' => 'Victor Vance',
                'email' => 'victor.vance@erp.com',
                'job_title' => 'Senior Technical Project Manager',
                'phone' => '+251 91 123 4552',
                'roles' => ['Project Manager', 'Employee'],
            ],
            [
                'unit_code' => 'PMO',
                'name' => 'Leah Solomon',
                'email' => 'leah.solomon@erp.com',
                'job_title' => 'Agile Scrum Master',
                'phone' => '+251 91 123 4553',
                'roles' => ['Project Manager', 'Employee'],
            ],
            [
                'unit_code' => 'PMO',
                'name' => 'Arthur Pendelton',
                'email' => 'arthur.pendelton@erp.com',
                'job_title' => 'Client Delivery Manager',
                'phone' => '+251 91 123 4554',
                'roles' => ['Project Manager', 'Employee'],
            ],
            [
                'unit_code' => 'PMO',
                'name' => 'Beth Harmon',
                'email' => 'beth.harmon@erp.com',
                'job_title' => 'Project Operations Specialist',
                'phone' => '+251 91 123 4555',
                'roles' => ['Project Member', 'Employee'],
            ],
            [
                'unit_code' => 'PMO',
                'name' => 'Daniel Craig',
                'email' => 'daniel.craig@erp.com',
                'job_title' => 'PMO Associate',
                'phone' => '+251 91 123 4556',
                'roles' => ['Project Member', 'Employee'],
            ],
        ];

        foreach ($newEmployees as $data) {
            $unit = OrganizationalUnit::query()->where('code', $data['unit_code'])->first();
            if (! $unit) {
                continue;
            }

            // Check if user already exists
            $user = User::query()->firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                ]
            );

            // Check if profile exists
            $profile = EmployeeProfile::query()->where('user_id', $user->id)->first();
            if (! $profile) {
                $employeeNumber = $idSequence->next('employee');
                $profile = EmployeeProfile::create([
                    'user_id' => $user->id,
                    'employee_number' => $employeeNumber,
                    'full_name' => $data['name'],
                    'work_email' => $data['email'],
                    'job_title' => $data['job_title'],
                    'employment_status' => 'active',
                    'organizational_unit_id' => $unit->id,
                    'phone' => $data['phone'],
                    'start_date' => now()->subMonths(6)->toDateString(),
                ]);
            }

            // Resolve role IDs
            $selectedRoleIds = [];
            foreach ($data['roles'] as $roleName) {
                if (isset($roleMap[$roleName])) {
                    $selectedRoleIds[] = $roleMap[$roleName];
                }
            }

            // Add member to unit with roles
            $membership = $unit->memberships()
                ->where('employee_profile_id', $profile->id)
                ->whereNull('ended_at')
                ->first();

            if (! $membership) {
                $unitService->addMember($unit, $profile, primary: true, roleIds: $selectedRoleIds, actor: $firstAdmin);
            } else {
                // Ensure roles are synced
                $membership->roles()->sync($selectedRoleIds);
                foreach ($selectedRoleIds as $rId) {
                    $roleObj = Role::query()->find($rId);
                    if ($roleObj && ! $user->hasRole($roleObj)) {
                        $user->assignRole($roleObj);
                    }
                }
            }
        }
    }
}
