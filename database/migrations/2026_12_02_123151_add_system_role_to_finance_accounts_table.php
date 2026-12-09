<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('finance_accounts', 'system_role')) {
            Schema::table('finance_accounts', function (Blueprint $table): void {
                // Optional role tag (e.g. vat_payable) letting a user-created
                // account join tax-summary aggregation. Nullable and non-unique:
                // report roles are multi-instance; control roles (AR, AP) are
                // still resolved by their configured code only.
                $table->string('system_role', 64)->nullable()->after('is_cash_account');
                $table->index('system_role', 'finance_accounts_system_role_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('finance_accounts', 'system_role')) {
            Schema::table('finance_accounts', function (Blueprint $table): void {
                $table->dropIndex('finance_accounts_system_role_idx');
                $table->dropColumn('system_role');
            });
        }
    }
};
