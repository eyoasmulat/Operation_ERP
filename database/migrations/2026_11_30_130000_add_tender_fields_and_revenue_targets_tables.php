<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table): void {
            if (! Schema::hasColumn('opportunities', 'deal_type')) {
                $table->string('deal_type', 32)->default('commercial')->after('opportunity_status');
                $table->index('deal_type', 'opportunities_deal_type_idx');
            }
            if (! Schema::hasColumn('opportunities', 'tender_reference')) {
                $table->string('tender_reference', 120)->nullable()->after('deal_type');
                $table->index('tender_reference', 'opportunities_tender_ref_idx');
            }
            if (! Schema::hasColumn('opportunities', 'project_id')) {
                $table->foreignId('project_id')
                    ->nullable()
                    ->after('organizational_unit_id')
                    ->constrained('projects')
                    ->nullOnDelete();
            }
        });

        Schema::create('revenue_target_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('target_number', 40)->unique();
            $table->string('name', 200);
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('finance_fiscal_years')
                ->nullOnDelete();
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('currency', 3)->default('ETB');
            $table->decimal('total_target', 18, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_on', 'ends_on'], 'rev_target_batches_status_window_idx');
        });

        Schema::create('revenue_target_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_batch_id')
                ->constrained('revenue_target_batches')
                ->cascadeOnDelete();
            $table->foreignId('organizational_unit_id')
                ->constrained('organizational_units')
                ->cascadeOnDelete();
            $table->string('deal_type', 32)->default('all');
            $table->decimal('target_amount', 18, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['target_batch_id', 'organizational_unit_id', 'deal_type'], 'rev_target_alloc_batch_unit_type_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_target_allocations');
        Schema::dropIfExists('revenue_target_batches');

        Schema::table('opportunities', function (Blueprint $table): void {
            if (Schema::hasColumn('opportunities', 'project_id')) {
                $table->dropConstrainedForeignId('project_id');
            }
            if (Schema::hasColumn('opportunities', 'tender_reference')) {
                $table->dropIndex('opportunities_tender_ref_idx');
                $table->dropColumn('tender_reference');
            }
            if (Schema::hasColumn('opportunities', 'deal_type')) {
                $table->dropIndex('opportunities_deal_type_idx');
                $table->dropColumn('deal_type');
            }
        });
    }
};
