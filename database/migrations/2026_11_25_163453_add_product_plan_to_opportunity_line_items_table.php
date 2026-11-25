<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunity_line_items', function (Blueprint $table): void {
            $table->foreignId('product_plan_id')
                ->nullable()
                ->after('product_id')
                ->constrained('product_plans')
                ->nullOnDelete();
            $table->string('plan_name', 100)
                ->nullable()
                ->after('product_plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('opportunity_line_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_plan_id');
            $table->dropColumn('plan_name');
        });
    }
};
