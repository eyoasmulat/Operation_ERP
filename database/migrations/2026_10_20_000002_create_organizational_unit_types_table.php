<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizational_unit_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('label');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $types = [
            'department' => 'Department',
            'division' => 'Division',
            'branch' => 'Branch',
            'team' => 'Team',
            'business_unit' => 'Business unit',
            'working_group' => 'Working group',
            'project' => 'Project',
        ];

        // Types already typed in by hand keep working: they become managed types.
        foreach (DB::table('organizational_units')->distinct()->pluck('type') as $existing) {
            $key = (string) $existing;

            if ($key !== '' && ! isset($types[$key])) {
                $types[$key] = Str::headline($key);
            }
        }

        DB::table('organizational_unit_types')->insert(
            collect($types)->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all(),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('organizational_unit_types');
    }
};
