<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->foreignId('default_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active', 'finance_expense_categories_active_idx');
        });

        Schema::table('finance_expenses', function (Blueprint $table): void {
            $table->foreignId('expense_category_id')
                ->nullable()
                ->after('expense_account_id')
                ->constrained('finance_expense_categories')
                ->restrictOnDelete();
            $table->string('category', 100)->nullable()->change();
        });

        // Seed starter categories and backfill any existing expense claims.
        $defaultAccountId = DB::table('finance_accounts')->where('code', '5000')->value('id');
        $now = now();

        $starters = [
            ['code' => 'TRAVEL', 'name' => 'Travel & Transport', 'legacy' => 'travel'],
            ['code' => 'MEALS', 'name' => 'Meals & Entertainment', 'legacy' => 'meals'],
            ['code' => 'SUPPLIES', 'name' => 'Office Supplies', 'legacy' => 'supplies'],
            ['code' => 'SOFTWARE', 'name' => 'Software & Subscriptions', 'legacy' => 'software'],
            ['code' => 'UTILITIES', 'name' => 'Utilities & Telecom', 'legacy' => 'utilities'],
            ['code' => 'EQUIPMENT', 'name' => 'Equipment & Hardware', 'legacy' => 'equipment'],
            ['code' => 'TRAINING', 'name' => 'Training & Events', 'legacy' => 'training'],
            ['code' => 'OTHER', 'name' => 'Other Operating Expense', 'legacy' => 'other'],
        ];

        $legacyMap = [];
        foreach ($starters as $item) {
            $id = DB::table('finance_expense_categories')->insertGetId([
                'code' => $item['code'],
                'name' => $item['name'],
                'default_account_id' => $defaultAccountId,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $legacyMap[$item['legacy']] = ['id' => $id, 'name' => $item['name']];
        }

        $existingExpenses = DB::table('finance_expenses')->get(['id', 'category']);
        foreach ($existingExpenses as $expense) {
            $key = strtolower((string) $expense->category);
            $matched = $legacyMap[$key] ?? $legacyMap['other'];

            DB::table('finance_expenses')
                ->where('id', $expense->id)
                ->update([
                    'expense_category_id' => $matched['id'],
                    'category' => $matched['name'],
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('finance_expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('expense_category_id');
        });

        Schema::dropIfExists('finance_expense_categories');
    }
};
