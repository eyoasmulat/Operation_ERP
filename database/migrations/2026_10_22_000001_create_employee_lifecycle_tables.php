<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per onboarding or offboarding run. Never deleted: it is employment history.
        Schema::create('employee_lifecycle_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->string('type', 20); // onboarding | offboarding
            $table->string('status', 20)->default('open'); // open | completed | cancelled
            $table->date('effective_date')->nullable(); // start date, or last working day
            $table->text('reason')->nullable(); // departure reason; encrypted by the model, restricted permission
            $table->text('notes')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_profile_id', 'type', 'status'], 'lifecycle_cases_employee_type_status_index');
        });

        Schema::create('employee_lifecycle_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_lifecycle_case_id')->constrained('employee_lifecycle_cases')->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_required')->default(true);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Append-only HR history (who did what to which employee). Complements the central audit
        // trail, which is not implemented yet (see App\Services\Audit\NullAuditTrail).
        Schema::create('employee_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('employee_lifecycle_case_id')->nullable()->constrained('employee_lifecycle_cases')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['employee_profile_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_lifecycle_events');
        Schema::dropIfExists('employee_lifecycle_steps');
        Schema::dropIfExists('employee_lifecycle_cases');
    }
};
