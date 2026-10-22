<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_milestones', function (Blueprint $table): void {
            $table->decimal('progress_weight', 10, 2)->default(1)->after('sort_order');
        });

        Schema::table('project_deliverables', function (Blueprint $table): void {
            $table->decimal('progress_weight', 10, 2)->default(1)->after('status');
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->decimal('progress_weight', 10, 2)->default(1)->after('status');
        });

        Schema::create('project_scope_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('status', 20)->default('pending');
            $table->text('business_justification')->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_scope_changes');
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('progress_weight'));
        Schema::table('project_deliverables', fn (Blueprint $table) => $table->dropColumn('progress_weight'));
        Schema::table('project_milestones', fn (Blueprint $table) => $table->dropColumn('progress_weight'));
    }
};
