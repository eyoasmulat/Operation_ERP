<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'customer_id')) {
                $table->foreignId('customer_id')->nullable()->after('contact_id')->constrained('customers')->restrictOnDelete();
            }
            if (! Schema::hasColumn('leads', 'raw_intake')) {
                $table->json('raw_intake')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'customer_id')) {
                $table->dropConstrainedForeignId('customer_id');
            }
            if (Schema::hasColumn('leads', 'raw_intake')) {
                $table->dropColumn('raw_intake');
            }
        });
    }
};
