<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_documents', function (Blueprint $table): void {
            $table->string('url', 2000)->nullable()->after('path');

            // A link document has no stored file, so the file columns must accept null.
            $table->string('path')->nullable()->change();
            $table->string('original_name')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('business_documents', function (Blueprint $table): void {
            $table->dropColumn('url');
        });

        // Link documents carry no file; backfill before restoring the NOT NULL constraints.
        DB::table('business_documents')->whereNull('path')->update(['path' => '']);
        DB::table('business_documents')->whereNull('original_name')->update(['original_name' => '']);

        Schema::table('business_documents', function (Blueprint $table): void {
            $table->string('path')->default('')->change();
            $table->string('original_name')->default('')->change();
        });
    }
};
