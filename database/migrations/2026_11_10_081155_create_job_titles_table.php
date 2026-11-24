<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_titles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        if (Schema::hasTable('employee_profiles')) {
            $now = now();
            $existingTitles = DB::table('employee_profiles')
                ->whereNotNull('job_title')
                ->where('job_title', '!=', '')
                ->distinct()
                ->pluck('job_title');

            foreach ($existingTitles as $title) {
                $trimmed = trim((string) $title);
                if ($trimmed === '') {
                    continue;
                }

                DB::table('job_titles')->insertOrIgnore([
                    'name' => $trimmed,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_titles');
    }
};
