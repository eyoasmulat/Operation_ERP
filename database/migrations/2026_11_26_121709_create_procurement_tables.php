<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->string('requisition_number', 40)->unique();
            $table->string('title', 180);
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('finance_cost_centers')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('preferred_vendor_id')->nullable()->constrained('finance_vendors')->nullOnDelete();
            $table->date('needed_by_date')->nullable();
            $table->string('priority', 20)->default('normal');
            $table->string('currency', 3)->default('ETB');
            $table->decimal('estimated_total', 14, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->text('justification')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['cost_center_id', 'status']);
        });

        Schema::create('procurement_requisition_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisition_id')->constrained('procurement_requisitions')->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2);
            $table->string('unit_of_measure', 30)->default('pcs');
            $table->decimal('estimated_unit_price', 14, 2)->default(0);
            $table->decimal('estimated_line_total', 14, 2)->default(0);
            $table->foreignId('expense_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('po_number', 40)->unique();
            $table->foreignId('requisition_id')->nullable()->constrained('procurement_requisitions')->nullOnDelete();
            $table->foreignId('vendor_id')->constrained('finance_vendors')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('finance_cost_centers')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->string('currency', 3)->default('ETB');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->string('delivery_address', 500)->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('finance_bill_id')->nullable()->constrained('finance_bills')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'order_date']);
            $table->index(['vendor_id', 'status']);
            $table->index(['cost_center_id', 'status']);
        });

        Schema::create('procurement_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('procurement_orders')->cascadeOnDelete();
            $table->foreignId('requisition_item_id')->nullable()->constrained('procurement_requisition_items')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity_ordered', 12, 2);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->string('unit_of_measure', 30)->default('pcs');
            $table->decimal('unit_price', 14, 2);
            $table->foreignId('tax_rate_id')->nullable()->constrained('finance_tax_rates')->nullOnDelete();
            $table->decimal('tax_rate_snapshot', 6, 4)->default(0);
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->decimal('line_subtotal', 14, 2)->default(0);
            $table->decimal('line_tax', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('receipt_number', 40)->unique();
            $table->foreignId('purchase_order_id')->constrained('procurement_orders')->cascadeOnDelete();
            $table->date('received_date');
            $table->foreignId('received_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('delivery_note_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['purchase_order_id', 'received_date']);
        });

        Schema::create('procurement_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->constrained('procurement_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('procurement_order_items')->cascadeOnDelete();
            $table->decimal('quantity_received', 12, 2);
            $table->string('condition_notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_receipt_items');
        Schema::dropIfExists('procurement_receipts');
        Schema::dropIfExists('procurement_order_items');
        Schema::dropIfExists('procurement_orders');
        Schema::dropIfExists('procurement_requisition_items');
        Schema::dropIfExists('procurement_requisitions');
    }
};
