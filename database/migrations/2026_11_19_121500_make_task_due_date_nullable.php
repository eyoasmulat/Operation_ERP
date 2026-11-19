<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->date('due_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('tasks')
            ->whereNull('due_date')
            ->update(['due_date' => now()->toDateString()]);

        Schema::table('tasks', function (Blueprint $table) {
            $table->date('due_date')->nullable(false)->change();
        });
    }
};
