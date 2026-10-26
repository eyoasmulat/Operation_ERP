<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('self_assessment_due')->nullable();
            $table->date('manager_due');
            $table->date('approval_due');
            $table->boolean('requires_self_assessment')->default(true);
            $table->string('status', 10)->default('draft'); // draft | open | closed
            $table->string('scope_type', 10)->default('all'); // all | units | employees
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'period_end']);
        });

        Schema::create('performance_cycle_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_cycle_id')->constrained('performance_cycles')->cascadeOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->cascadeOnDelete();
            $table->foreignId('employee_profile_id')->nullable()->constrained('employee_profiles')->cascadeOnDelete();
            $table->timestamps();

            $table->index('performance_cycle_id');
        });

        Schema::create('performance_cycle_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_cycle_id')->constrained('performance_cycles')->cascadeOnDelete();
            $table->foreignId('performance_criterion_id')->constrained('performance_criteria')->restrictOnDelete();

            $table->unique(['performance_cycle_id', 'performance_criterion_id'], 'performance_cycle_criteria_unique');
        });

        Schema::table('performance_criteria', function (Blueprint $table) {
            $table->boolean('applies_to_self')->default(true)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('performance_criteria', fn (Blueprint $table) => $table->dropColumn('applies_to_self'));
        Schema::dropIfExists('performance_cycle_criteria');
        Schema::dropIfExists('performance_cycle_participants');
        Schema::dropIfExists('performance_cycles');
    }
};
