<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(WorkScheduleSeeder::class);
        $this->call(RoleCatalogSeeder::class);
        $this->call(OrganizationalStructureSeeder::class);
        $this->call(BpoSeeder::class);
        $this->call(FinanceFoundationSeeder::class);

        User::firstOrCreate(
            ['email' => 'test2@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')]
        );

        $this->call(LookupSeeder::class);
        $this->call(CrmReferenceSeeder::class);
        $this->call(NotificationEscalationSeeder::class);
        $this->call(CrmDemoDataSeeder::class);
    }
}
