<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configurable onboarding/offboarding checklists. Deactivated, never deleted,
        // so past cases that referenced a template keep a valid foreign key.
        Schema::create('employee_lifecycle_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // onboarding | offboarding
            $table->string('name');
            $table->string('code', 50);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['type', 'code']);
            $table->index(['type', 'is_active']);
        });

        Schema::create('employee_lifecycle_template_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_lifecycle_template_id')
                ->constrained('employee_lifecycle_templates', indexName: 'elts_template_id_fk')
                ->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['employee_lifecycle_template_id', 'position'], 'lifecycle_template_steps_order_index');
        });

        Schema::table('employee_lifecycle_cases', function (Blueprint $table) {
            $table->foreignId('employee_lifecycle_template_id')
                ->nullable()
                ->after('employee_profile_id')
                ->constrained('employee_lifecycle_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_lifecycle_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_lifecycle_template_id');
        });

        Schema::dropIfExists('employee_lifecycle_template_steps');
        Schema::dropIfExists('employee_lifecycle_templates');
    }
};
