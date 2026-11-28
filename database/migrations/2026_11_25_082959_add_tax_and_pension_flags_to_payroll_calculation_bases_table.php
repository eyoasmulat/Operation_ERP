<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_calculation_bases', function (Blueprint $table) {
            $table->boolean('is_taxable')
                ->default(true)
                ->after('definition');

            $table->boolean('is_pensionable')
                ->default(true)
                ->after('is_taxable');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_calculation_bases', function (Blueprint $table) {
            $table->dropColumn([
                'is_taxable',
                'is_pensionable',
            ]);
        });
    }
};
