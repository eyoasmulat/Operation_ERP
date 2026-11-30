<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('finance_accounts', 'is_cash_account')) {
            Schema::table('finance_accounts', function (Blueprint $table): void {
                $table->boolean('is_cash_account')->default(false)->after('is_system');
                $table->index(['type', 'is_cash_account'], 'finance_accounts_type_cash_idx');
            });
        }

        // Backfill existing Cash & Bank accounts:
        // 1. System Cash & Bank root account (1000)
        $cashRootId = DB::table('finance_accounts')->where('code', '1000')->value('id');
        if ($cashRootId !== null) {
            DB::table('finance_accounts')->where('id', $cashRootId)->update(['is_cash_account' => true]);

            // 2. Direct sub-accounts of Cash & Bank (1000)
            DB::table('finance_accounts')
                ->where('type', 'asset')
                ->where('parent_id', $cashRootId)
                ->update(['is_cash_account' => true]);
        }

        // 3. Any Asset GL account already linked to a FinanceBankAccount
        if (Schema::hasTable('finance_bank_accounts')) {
            $bankGlIds = DB::table('finance_bank_accounts')
                ->whereNotNull('gl_account_id')
                ->pluck('gl_account_id')
                ->all();

            if ($bankGlIds !== []) {
                DB::table('finance_accounts')
                    ->where('type', 'asset')
                    ->whereIn('id', $bankGlIds)
                    ->update(['is_cash_account' => true]);
            }
        }

        // 4. Non-system Asset accounts explicitly named Cash or Bank (excluding receivable/tax accounts)
        DB::table('finance_accounts')
            ->where('type', 'asset')
            ->where('is_system', false)
            ->whereNotIn('code', ['1100', '1150', '1160'])
            ->where(function ($q): void {
                $q->whereRaw('LOWER(name) LIKE ?', ['%cash%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%bank%']);
            })
            ->update(['is_cash_account' => true]);

        // 5. Explicitly ensure system receivable/tax accounts are never flagged as cash
        DB::table('finance_accounts')
            ->whereIn('code', ['1100', '1150', '1160'])
            ->update(['is_cash_account' => false]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('finance_accounts', 'is_cash_account')) {
            Schema::table('finance_accounts', function (Blueprint $table): void {
                $table->dropIndex('finance_accounts_type_cash_idx');
                $table->dropColumn('is_cash_account');
            });
        }
    }
};
