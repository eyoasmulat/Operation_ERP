<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->string('type', 32);
            $table->foreignId('parent_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->string('normal_balance', 16);
            $table->char('currency', 3)->default('ETB');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active'], 'finance_accounts_type_active_idx');
            $table->index('parent_id', 'finance_accounts_parent_idx');
        });

        Schema::create('finance_tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->decimal('rate', 6, 4);
            $table->string('type', 32)->default('vat');
            $table->boolean('is_inclusive')->default(false);
            $table->foreignId('tax_account_id')->nullable()->constrained('finance_accounts')->restrictOnDelete();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active'], 'finance_tax_rates_type_active_idx');
        });

        Schema::create('finance_fiscal_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->unsignedSmallInteger('fiscal_year');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_on', 'ends_on'], 'finance_fiscal_periods_status_range_idx');
            $table->index('fiscal_year', 'finance_fiscal_periods_year_idx');
        });

        Schema::create('finance_cost_centers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('annual_budget', 15, 2)->nullable();
            $table->char('currency', 3)->default('ETB');
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('organizational_unit_id', 'finance_cost_centers_unit_idx');
            $table->index('project_id', 'finance_cost_centers_project_idx');
            $table->index('is_active', 'finance_cost_centers_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_cost_centers');
        Schema::dropIfExists('finance_fiscal_periods');
        Schema::dropIfExists('finance_tax_rates');
        Schema::dropIfExists('finance_accounts');
    }
};
