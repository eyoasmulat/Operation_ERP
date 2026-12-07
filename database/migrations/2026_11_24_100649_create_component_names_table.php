<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('component_names', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::table('salary_components', function (Blueprint $table) {
            $table->foreignId('component_name_id')
                ->nullable()
                ->constrained('component_names')
                ->restrictOnDelete();
        });

        // Migrate existing component names and codes into the master table.
        $existing = DB::table('salary_components')->get();

        foreach ($existing as $component) {
            DB::table('component_names')->updateOrInsert(
                ['code' => $component->code],
                [
                    'name' => $component->name,
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            $master = DB::table('component_names')
                ->where('code', $component->code)
                ->first();

            DB::table('salary_components')
                ->where('id', $component->id)
                ->update(['component_name_id' => $master->id]);
        }
    }

    public function down(): void
    {
        Schema::table('salary_components', function (Blueprint $table) {
            $table->dropConstrainedForeignId('component_name_id');
        });

        Schema::dropIfExists('component_names');
    }
};
