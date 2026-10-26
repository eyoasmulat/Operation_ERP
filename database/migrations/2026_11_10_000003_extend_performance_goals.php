<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Goals stop being children of one review: they become employee or team objectives that a review (and a
 * cycle) can reference. Existing goals keep their text target and are mapped to the employee of their review.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('performance_goals', function (Blueprint $table) {
            $table->unsignedBigInteger('performance_review_id')->nullable()->change();
            // Legacy free-text target stays for old rows; new goals use measure_type + target_value.
            $table->string('target', 255)->nullable()->change();
            $table->string('goal_type', 10)->default('employee')->after('id'); // employee | team
            $table->foreignId('employee_profile_id')->nullable()->after('goal_type')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->after('employee_profile_id')->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('performance_cycle_id')->nullable()->after('organizational_unit_id')->constrained('performance_cycles')->nullOnDelete();
            $table->foreignId('parent_goal_id')->nullable()->after('performance_cycle_id')->constrained('performance_goals')->nullOnDelete();
            $table->string('measure_type', 12)->default('boolean'); // numeric | percentage | boolean | milestone
            $table->string('unit', 30)->nullable();
            $table->decimal('baseline', 14, 2)->nullable();
            $table->decimal('target_value', 14, 2)->nullable();
            $table->decimal('current_value', 14, 2)->nullable();
            $table->unsignedSmallInteger('weight')->nullable(); // percent of the cycle, 0-100
            $table->date('start_date')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('agreed_at')->nullable();
            $table->foreignId('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['employee_profile_id', 'status']);
            $table->index(['organizational_unit_id', 'status']);
            $table->index(['performance_cycle_id', 'status']);
        });

        // Existing goals were set by the reviewer: they count as agreed.
        DB::statement('UPDATE performance_goals SET employee_profile_id = (SELECT employee_profile_id FROM performance_reviews WHERE performance_reviews.id = performance_goals.performance_review_id)');
        DB::table('performance_goals')->where('status', 'open')->update(['status' => 'agreed', 'agreed_at' => DB::raw('created_at')]);
        DB::table('performance_goals')->whereIn('status', ['achieved', 'missed'])->update(['agreed_at' => DB::raw('created_at'), 'completed_at' => DB::raw('updated_at')]);

        // CHECK constraints and append-only triggers are PostgreSQL-only (tests run on SQLite).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE performance_goals ADD CONSTRAINT performance_goals_owner_check CHECK ((goal_type = 'employee' AND employee_profile_id IS NOT NULL) OR (goal_type = 'team' AND organizational_unit_id IS NOT NULL))");
            DB::statement('ALTER TABLE performance_goals ADD CONSTRAINT performance_goals_weight_check CHECK (weight IS NULL OR weight BETWEEN 0 AND 100)');
        }

        Schema::create('performance_goal_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_goal_id')->constrained('performance_goals')->cascadeOnDelete();
            $table->decimal('value', 14, 2)->nullable(); // numeric/percentage: the new value; boolean: 0 or 1; milestone: percent done
            $table->text('note')->nullable(); // encrypted
            $table->string('evidence_type', 40)->nullable();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['performance_goal_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('CREATE TRIGGER performance_goal_updates_block_mutation BEFORE UPDATE OR DELETE ON performance_goal_updates FOR EACH ROW EXECUTE FUNCTION audit_block_mutation()');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_goal_updates');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE performance_goals DROP CONSTRAINT IF EXISTS performance_goals_owner_check');
            DB::statement('ALTER TABLE performance_goals DROP CONSTRAINT IF EXISTS performance_goals_weight_check');
        }

        Schema::table('performance_goals', function (Blueprint $table) {
            $table->dropIndex(['employee_profile_id', 'status']);
            $table->dropIndex(['organizational_unit_id', 'status']);
            $table->dropIndex(['performance_cycle_id', 'status']);
            $table->dropConstrainedForeignId('employee_profile_id');
            $table->dropConstrainedForeignId('organizational_unit_id');
            $table->dropConstrainedForeignId('performance_cycle_id');
            $table->dropConstrainedForeignId('parent_goal_id');
            $table->dropConstrainedForeignId('proposed_by');
            $table->dropConstrainedForeignId('agreed_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['goal_type', 'measure_type', 'unit', 'baseline', 'target_value', 'current_value', 'weight', 'start_date', 'agreed_at', 'completed_at']);
        });
    }
};
