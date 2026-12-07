<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_saved_records', function (Blueprint $table) {
            $table->string('period_month', 7)->nullable();
        });

        DB::table('payroll_saved_records')
            ->select('id', 'period_date')
            ->orderBy('id')
            ->each(function ($record) {
                DB::table('payroll_saved_records')
                    ->where('id', $record->id)
                    ->update([
                        'period_month' => substr($record->period_date, 0, 7),
                    ]);
            });

        Schema::table('payroll_saved_records', function (Blueprint $table) {
            $table->unique(
                ['employee_profile_id', 'period_month'],
                'payroll_employee_month_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('payroll_saved_records', function (Blueprint $table) {
            $table->dropUnique('payroll_employee_month_unique');
            $table->dropColumn('period_month');
        });
    }
};
