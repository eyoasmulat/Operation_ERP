<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. organizations (§5.1)
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'legal_name')) {
                $table->string('legal_name', 255)->nullable()->after('name');
            }
            if (! Schema::hasColumn('organizations', 'tax_identifier')) {
                $table->string('tax_identifier', 80)->nullable()->index()->after('legal_name');
            }
            if (! Schema::hasColumn('organizations', 'country_code')) {
                $table->char('country_code', 2)->nullable()->after('country');
            }
            if (! Schema::hasColumn('organizations', 'address_line_1')) {
                $table->string('address_line_1', 255)->nullable()->after('address');
            }
            if (! Schema::hasColumn('organizations', 'address_line_2')) {
                $table->string('address_line_2', 255)->nullable()->after('address_line_1');
            }
            if (! Schema::hasColumn('organizations', 'region')) {
                $table->string('region', 100)->nullable()->after('city');
            }
            if (! Schema::hasColumn('organizations', 'postal_code')) {
                $table->string('postal_code', 20)->nullable()->after('region');
            }
            if (! Schema::hasColumn('organizations', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('postal_code');
            }
            if (! Schema::hasColumn('organizations', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('organizations', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // 2. contacts (§5.2)
        Schema::table('contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('contacts', 'department')) {
                $table->string('department', 100)->nullable()->after('title');
            }
            if (! Schema::hasColumn('contacts', 'mobile_phone')) {
                $table->string('mobile_phone', 50)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('contacts', 'preferred_contact_method')) {
                $table->string('preferred_contact_method', 30)->nullable()->default('email')->after('mobile_phone');
            }
            if (! Schema::hasColumn('contacts', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('preferred_contact_method');
            }
            if (! Schema::hasColumn('contacts', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('contacts', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // 3. customers (§5.3)
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'customer_since')) {
                $table->date('customer_since')->nullable()->after('status');
            }
            if (! Schema::hasColumn('customers', 'account_status_id')) {
                $table->unsignedBigInteger('account_status_id')->nullable()->index()->after('customer_since');
            }
            if (! Schema::hasColumn('customers', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('customers', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // 4. leads (§5.4)
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'qualification_notes')) {
                $table->text('qualification_notes')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('leads', 'requirements')) {
                $table->text('requirements')->nullable()->after('qualification_notes');
            }
            if (! Schema::hasColumn('leads', 'expected_close_date')) {
                $table->date('expected_close_date')->nullable()->after('requirements');
            }
            if (! Schema::hasColumn('leads', 'budget_amount')) {
                $table->decimal('budget_amount', 19, 4)->nullable()->after('expected_close_date');
            }
            if (! Schema::hasColumn('leads', 'budget_min')) {
                $table->decimal('budget_min', 19, 4)->nullable()->after('budget_amount');
            }
            if (! Schema::hasColumn('leads', 'budget_max')) {
                $table->decimal('budget_max', 19, 4)->nullable()->after('budget_min');
            }
            if (! Schema::hasColumn('leads', 'budget_currency')) {
                $table->char('budget_currency', 3)->nullable()->default('ETB')->after('budget_max');
            }
            if (! Schema::hasColumn('leads', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('leads', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // 5. opportunities (§5.5, §5.6)
        Schema::table('opportunities', function (Blueprint $table) {
            if (! Schema::hasColumn('opportunities', 'opportunity_status')) {
                $table->string('opportunity_status', 30)->default('open')->index()->after('pipeline_stage_id');
            }
            if (! Schema::hasColumn('opportunities', 'probability')) {
                $table->decimal('probability', 5, 2)->nullable()->after('estimated_amount');
            }
            if (! Schema::hasColumn('opportunities', 'actual_close_date')) {
                $table->date('actual_close_date')->nullable()->after('expected_close_date');
            }
            if (! Schema::hasColumn('opportunities', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('opportunities', 'updated_by_user_id')) {
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // 6. opportunity_line_items (§6.4)
        Schema::table('opportunity_line_items', function (Blueprint $table) {
            if (! Schema::hasColumn('opportunity_line_items', 'discount_amount')) {
                $table->decimal('discount_amount', 19, 4)->default(0)->after('unit_price');
            }
            if (! Schema::hasColumn('opportunity_line_items', 'line_total')) {
                $table->decimal('line_total', 19, 4)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('opportunity_line_items', 'currency_code')) {
                $table->char('currency_code', 3)->nullable()->after('line_total');
            }
        });

        // 7. contracted_services (§6.5)
        Schema::table('contracted_services', function (Blueprint $table) {
            if (! Schema::hasColumn('contracted_services', 'contract_reference')) {
                $table->string('contract_reference', 120)->nullable()->after('status');
            }
            if (! Schema::hasColumn('contracted_services', 'unit_price')) {
                $table->decimal('unit_price', 19, 4)->nullable()->after('contract_reference');
            }
            if (! Schema::hasColumn('contracted_services', 'currency_code')) {
                $table->char('currency_code', 3)->nullable()->after('unit_price');
            }
        });

        // 8. customer_project junction (§6.6)
        Schema::table('customer_project', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_project', 'relationship_type')) {
                $table->string('relationship_type', 80)->default('primary')->after('project_id');
            }
        });

        // 9. customer_documents (§6.3)
        Schema::table('customer_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_documents', 'checksum')) {
                $table->string('checksum', 128)->nullable()->after('size_bytes');
            }
        });

        // 10. activity_links table (§5.8, §5.9)
        if (! Schema::hasTable('activity_links')) {
            Schema::create('activity_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('leads')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('opportunities')->cascadeOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('contacts')->cascadeOnDelete();
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('ticket_id')->nullable()->constrained('tickets')->cascadeOnDelete();
                $table->string('link_type', 50)->nullable();
                $table->timestamps();

                $table->unique(
                    ['activity_id', 'lead_id', 'customer_id', 'opportunity_id', 'contact_id', 'organization_id', 'ticket_id'],
                    'uq_activity_link_targets'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_links');

        Schema::table('customer_documents', function (Blueprint $table) {
            if (Schema::hasColumn('customer_documents', 'checksum')) {
                $table->dropColumn('checksum');
            }
        });

        Schema::table('customer_project', function (Blueprint $table) {
            if (Schema::hasColumn('customer_project', 'relationship_type')) {
                $table->dropColumn('relationship_type');
            }
        });

        Schema::table('contracted_services', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('contracted_services', 'contract_reference') ? 'contract_reference' : null,
                Schema::hasColumn('contracted_services', 'unit_price') ? 'unit_price' : null,
                Schema::hasColumn('contracted_services', 'currency_code') ? 'currency_code' : null,
            ]));
        });

        Schema::table('opportunity_line_items', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('opportunity_line_items', 'discount_amount') ? 'discount_amount' : null,
                Schema::hasColumn('opportunity_line_items', 'line_total') ? 'line_total' : null,
                Schema::hasColumn('opportunity_line_items', 'currency_code') ? 'currency_code' : null,
            ]));
        });

        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn(array_filter([
                Schema::hasColumn('opportunities', 'opportunity_status') ? 'opportunity_status' : null,
                Schema::hasColumn('opportunities', 'probability') ? 'probability' : null,
                Schema::hasColumn('opportunities', 'actual_close_date') ? 'actual_close_date' : null,
            ]));
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn(array_filter([
                Schema::hasColumn('leads', 'qualification_notes') ? 'qualification_notes' : null,
                Schema::hasColumn('leads', 'requirements') ? 'requirements' : null,
                Schema::hasColumn('leads', 'expected_close_date') ? 'expected_close_date' : null,
                Schema::hasColumn('leads', 'budget_amount') ? 'budget_amount' : null,
                Schema::hasColumn('leads', 'budget_min') ? 'budget_min' : null,
                Schema::hasColumn('leads', 'budget_max') ? 'budget_max' : null,
                Schema::hasColumn('leads', 'budget_currency') ? 'budget_currency' : null,
            ]));
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn(array_filter([
                Schema::hasColumn('customers', 'customer_since') ? 'customer_since' : null,
                Schema::hasColumn('customers', 'account_status_id') ? 'account_status_id' : null,
            ]));
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn(array_filter([
                Schema::hasColumn('contacts', 'department') ? 'department' : null,
                Schema::hasColumn('contacts', 'mobile_phone') ? 'mobile_phone' : null,
                Schema::hasColumn('contacts', 'preferred_contact_method') ? 'preferred_contact_method' : null,
                Schema::hasColumn('contacts', 'is_active') ? 'is_active' : null,
            ]));
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn(array_filter([
                Schema::hasColumn('organizations', 'legal_name') ? 'legal_name' : null,
                Schema::hasColumn('organizations', 'tax_identifier') ? 'tax_identifier' : null,
                Schema::hasColumn('organizations', 'country_code') ? 'country_code' : null,
                Schema::hasColumn('organizations', 'address_line_1') ? 'address_line_1' : null,
                Schema::hasColumn('organizations', 'address_line_2') ? 'address_line_2' : null,
                Schema::hasColumn('organizations', 'region') ? 'region' : null,
                Schema::hasColumn('organizations', 'postal_code') ? 'postal_code' : null,
                Schema::hasColumn('organizations', 'is_active') ? 'is_active' : null,
            ]));
        });
    }
};
