<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_saved_records', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('saved_at');
            $table->unsignedBigInteger('submitted_by')->nullable()->after('submitted_at');

            $table->timestamp('approved_at')->nullable()->after('submitted_by');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');

            $table->timestamp('rejected_at')->nullable()->after('approved_by');
            $table->unsignedBigInteger('rejected_by')->nullable()->after('rejected_at');
            $table->text('rejection_reason')->nullable()->after('rejected_by');

            $table->timestamp('finalized_at')->nullable()->after('rejection_reason');
            $table->unsignedBigInteger('finalized_by')->nullable()->after('finalized_at');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_saved_records', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_at',
                'submitted_by',
                'approved_at',
                'approved_by',
                'rejected_at',
                'rejected_by',
                'rejection_reason',
                'finalized_at',
                'finalized_by',
            ]);
        });
    }
};
