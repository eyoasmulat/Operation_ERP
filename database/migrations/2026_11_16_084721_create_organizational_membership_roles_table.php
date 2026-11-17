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
        Schema::create('organizational_membership_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizational_membership_id')
                ->constrained('organizational_memberships', indexName: 'omr_membership_fk')
                ->cascadeOnDelete();
            $table->foreignId('role_id')
                ->constrained('roles', indexName: 'omr_role_fk')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['organizational_membership_id', 'role_id'], 'omr_member_role_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organizational_membership_roles');
    }
};
