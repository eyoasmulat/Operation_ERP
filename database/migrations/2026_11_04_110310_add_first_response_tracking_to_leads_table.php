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
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('first_response_at')->nullable();
            $table->string('first_response_channel', 32)->nullable();
            $table->foreignId('first_response_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('last_contacted_at')->nullable();
            $table->string('last_contacted_channel', 32)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('first_response_by');
            $table->dropColumn(['first_response_at', 'first_response_channel', 'last_contacted_at', 'last_contacted_channel']);
        });
    }
};
