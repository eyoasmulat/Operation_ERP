<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('outcome', 255)->nullable()->after('status');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('due_at');
            $table->string('location')->nullable()->after('duration_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['outcome', 'duration_minutes', 'location']);
        });
    }
};
