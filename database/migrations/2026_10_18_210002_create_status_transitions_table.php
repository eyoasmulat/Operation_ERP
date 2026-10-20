<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_transitions', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('from_key');
            $table->string('to_key');
            $table->timestamps();

            $table->unique(['type', 'from_key', 'to_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_transitions');
    }
};
