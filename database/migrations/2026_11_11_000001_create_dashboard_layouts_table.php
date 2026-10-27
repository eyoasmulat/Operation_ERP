<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_layouts', function (Blueprint $table) {
            $table->id();
            // user = one person's own layout; default = the company-wide starting layout.
            $table->string('owner_type', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            // Ordered widget keys only. Never data, never a permission decision: the server re-filters on every load.
            $table->json('widgets');
            // Saved display preferences: {"scope":"all|mine","unit":null|int}.
            $table->json('preferences')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['owner_type', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_layouts');
    }
};
