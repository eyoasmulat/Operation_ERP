<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MariaDB with explicit_defaults_for_timestamp=OFF silently gives the first
     * `timestamp` column of a table `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`,
     * so `meetings.starts_at` was rewritten to "now" on every row update — changing a
     * meeting's status moved the meeting to the current date/time. Re-declaring the
     * default explicitly keeps the insert default but removes the auto-update clause.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->timestamp('starts_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->timestamp('starts_at')->useCurrent()->useCurrentOnUpdate()->change();
        });
    }
};
