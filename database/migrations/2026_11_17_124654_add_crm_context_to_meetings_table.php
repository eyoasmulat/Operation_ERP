<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('crm_context_type', 30)->nullable()->after('project_id');
            $table->foreignId('lead_id')->nullable()->after('crm_context_type')->constrained('leads')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->after('lead_id')->constrained('organizations')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->after('organization_id')->constrained('customers')->nullOnDelete();

            $table->index('crm_context_type');
            $table->index('lead_id');
            $table->index('organization_id');
            $table->index('customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropForeign(['lead_id']);
            $table->dropForeign(['organization_id']);
            $table->dropForeign(['customer_id']);
            $table->dropColumn(['crm_context_type', 'lead_id', 'organization_id', 'customer_id']);
        });
    }
};
