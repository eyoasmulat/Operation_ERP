<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('crm_school_checklist_items', function (Blueprint $table): void {
            $table->timestamp('reminded_at')->nullable()->after('remind_days_before');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('crm_school_checklist_items', function (Blueprint $table): void {
            $table->dropColumn('reminded_at');
        });
    }
};
