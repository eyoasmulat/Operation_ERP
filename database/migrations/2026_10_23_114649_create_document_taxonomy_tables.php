<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('document_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        $types = [
            ['Project Plan', 'project_plan'],
            ['Policy', 'policy'],
            ['SOP', 'sop'],
            ['Meeting Minutes', 'meeting_minutes'],
            ['Spreadsheet', 'spreadsheet'],
            ['PDF', 'pdf'],
            ['Image', 'image'],
            ['Report', 'report'],
            ['Contract', 'contract'],
            ['Other', 'other'],
        ];

        foreach ($types as [$name, $slug]) {
            DB::table('document_types')->insert([
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $categories = [
            ['General', 'general'],
            ['Finance', 'finance'],
            ['Human Resources', 'human-resources'],
            ['Operations', 'operations'],
            ['Projects', 'projects'],
            ['Legal', 'legal'],
            ['Compliance', 'compliance'],
            ['Administration', 'administration'],
            ['Technical', 'technical'],
        ];

        foreach ($categories as [$name, $slug]) {
            DB::table('document_categories')->insert([
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_categories');
        Schema::dropIfExists('document_types');
    }
};
