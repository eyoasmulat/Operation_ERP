<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The criteria every review is rated against. A starter set is seeded below.
        Schema::create('performance_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained('employee_profiles')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date');
            $table->string('status', 20)->default('draft'); // draft | in_progress | completed
            $table->unsignedTinyInteger('overall_rating')->nullable(); // 1-5, chosen by the manager (never calculated)
            $table->text('manager_comments')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_profile_id', 'period_end']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('performance_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->cascadeOnDelete();
            $table->foreignId('performance_criterion_id')->constrained('performance_criteria')->restrictOnDelete();
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['performance_review_id', 'performance_criterion_id'], 'performance_ratings_review_criterion_unique');
        });

        Schema::create('performance_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('performance_review_id')->constrained('performance_reviews')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('target', 255); // the measurable target, e.g. "Resolve 95% of tickets within 2 days"
            $table->date('deadline');
            $table->string('status', 20)->default('open'); // open | achieved | missed
            $table->timestamps();

            $table->index(['performance_review_id', 'deadline']);
        });

        $now = now();
        $criteria = [
            ['Quality of work', 'Accuracy, thoroughness and standard of output.'],
            ['Productivity', 'Volume of work delivered and use of time.'],
            ['Communication', 'Clarity and timeliness when working with others.'],
            ['Teamwork', 'Collaboration, support and reliability within the team.'],
            ['Initiative', 'Ownership, problem solving and willingness to improve things.'],
            ['Reliability', 'Meets deadlines, attendance and follow-through.'],
        ];

        DB::table('performance_criteria')->insert(array_map(
            fn (array $row, int $index) => [
                'name' => $row[0],
                'description' => $row[1],
                'sort_order' => $index + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $criteria,
            array_keys($criteria),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_goals');
        Schema::dropIfExists('performance_ratings');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('performance_criteria');
    }
};
