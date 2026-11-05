<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_field_definitions', function (Blueprint $table) {
            if (! Schema::hasColumn('custom_field_definitions', 'is_searchable')) {
                $table->boolean('is_searchable')->default(false)->index()->after('is_active');
            }
            if (! Schema::hasColumn('custom_field_definitions', 'validation_rules')) {
                $table->json('validation_rules')->nullable()->after('is_searchable');
            }
            if (! Schema::hasColumn('custom_field_definitions', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')->nullable()->after('validation_rules')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('custom_field_options', function (Blueprint $table) {
            if (! Schema::hasColumn('custom_field_options', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('sort_order');
            }
            $table->unique(['definition_id', 'value'], 'cf_options_definition_value_unique');
        });

        Schema::table('custom_field_values', function (Blueprint $table) {
            if (! Schema::hasColumn('custom_field_values', 'option_id')) {
                $table->foreignId('option_id')->nullable()->after('value_boolean')->constrained('custom_field_options')->nullOnDelete();
            }
            if (! Schema::hasColumn('custom_field_values', 'value_json')) {
                $table->json('value_json')->nullable()->after('option_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('custom_field_values', function (Blueprint $table) {
            if (Schema::hasColumn('custom_field_values', 'value_json')) {
                $table->dropColumn('value_json');
            }
            if (Schema::hasColumn('custom_field_values', 'option_id')) {
                $table->dropConstrainedForeignId('option_id');
            }
        });

        Schema::table('custom_field_options', function (Blueprint $table) {
            $table->dropUnique('cf_options_definition_value_unique');
        });

        Schema::table('custom_field_definitions', function (Blueprint $table) {
            if (Schema::hasColumn('custom_field_definitions', 'created_by_user_id')) {
                $table->dropConstrainedForeignId('created_by_user_id');
            }
            if (Schema::hasColumn('custom_field_definitions', 'validation_rules')) {
                $table->dropColumn('validation_rules');
            }
            if (Schema::hasColumn('custom_field_definitions', 'is_searchable')) {
                $table->dropColumn('is_searchable');
            }
        });
    }
};
