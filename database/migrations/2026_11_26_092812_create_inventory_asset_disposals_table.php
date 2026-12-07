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
        Schema::create('inventory_asset_disposals', function (Blueprint $table) {
            $table->id();
            $table->string('disposal_no', 50)->unique();
            $table->foreignId('asset_id')->constrained('inventory_assets')->onDelete('cascade');
            $table->string('reason', 255); // obsolete, damaged_beyond_repair, lost, end_of_life, sold, donated
            $table->dateTime('disposed_at');
            $table->string('condition', 50); // working, damaged, unusable
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->string('method', 100)->nullable(); // recycled, sold, donated, destroyed, returned_to_vendor
            $table->decimal('disposal_value', 15, 4)->nullable();
            $table->string('recipient', 255)->nullable();
            $table->string('document_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('disposal_no');
            $table->index('asset_id');
            $table->index('disposed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_asset_disposals');
    }
};
