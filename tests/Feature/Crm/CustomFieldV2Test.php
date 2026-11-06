<?php

namespace Tests\Feature\Crm;

use App\Enums\CrmEntityType;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\Lead;
use App\Services\Crm\CustomFieldService;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CustomFieldV2Test extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private CustomFieldService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
        $this->service = app(CustomFieldService::class);
    }

    public function test_multi_select_stores_in_value_json_and_rejects_inactive_or_foreign_options(): void
    {
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Technologies',
            'key' => 'technologies',
            'field_type' => CustomFieldType::MultiSelect,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $optPhp = $definition->options()->create(['label' => 'PHP', 'value' => 'php', 'is_active' => true, 'sort_order' => 0]);
        $optJs = $definition->options()->create(['label' => 'JavaScript', 'value' => 'js', 'is_active' => true, 'sort_order' => 1]);
        $optInactive = $definition->options()->create(['label' => 'COBOL', 'value' => 'cobol', 'is_active' => false, 'sort_order' => 2]);

        $otherDef = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Other Field',
            'key' => 'other_field',
            'field_type' => CustomFieldType::Select,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $foreignOpt = $otherDef->options()->create(['label' => 'Foreign', 'value' => 'foreign', 'is_active' => true]);

        $lead = Lead::factory()->create();

        // Valid save
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'technologies' => [$optPhp->id, $optJs->id],
        ]);

        $val = CustomFieldValue::query()
            ->where('definition_id', $definition->id)
            ->where('entity_id', $lead->id)
            ->first();

        $this->assertNotNull($val);
        $this->assertSame([$optPhp->id, $optJs->id], $val->value_json);
        $this->assertNull($val->value_text);
        $this->assertNull($val->value_number);
        $this->assertNull($val->option_id);

        // Reject inactive option
        $this->expectException(ValidationException::class);
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'technologies' => [$optPhp->id, $optInactive->id],
        ]);
    }

    public function test_multi_select_rejects_foreign_option_id(): void
    {
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Skills',
            'key' => 'skills',
            'field_type' => CustomFieldType::MultiSelect,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $otherDef = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Other',
            'key' => 'other_skills',
            'field_type' => CustomFieldType::MultiSelect,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $foreignOpt = $otherDef->options()->create(['label' => 'Foreign', 'value' => 'foreign', 'is_active' => true]);

        $lead = Lead::factory()->create();

        $this->expectException(ValidationException::class);
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'skills' => [$foreignOpt->id],
        ]);
    }

    public function test_single_value_column_cleared_on_update(): void
    {
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Notes',
            'key' => 'custom_notes',
            'field_type' => CustomFieldType::Text,
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $lead = Lead::factory()->create();

        // Save text value
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'custom_notes' => 'Initial Note',
        ]);

        $val = CustomFieldValue::query()
            ->where('definition_id', $definition->id)
            ->where('entity_id', $lead->id)
            ->first();

        $this->assertSame('Initial Note', $val->value_text);
        $this->assertNull($val->value_number);
        $this->assertNull($val->value_date);
        $this->assertNull($val->value_boolean);
        $this->assertNull($val->option_id);
        $this->assertNull($val->value_json);

        // Update value to empty, resets column
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'custom_notes' => '',
        ]);

        $fresh = $val->fresh();
        $this->assertNull($fresh->value_text);
        $this->assertNull($fresh->value_number);
        $this->assertNull($fresh->value_date);
        $this->assertNull($fresh->value_boolean);
        $this->assertNull($fresh->option_id);
        $this->assertNull($fresh->value_json);
    }

    public function test_validation_rules_for_text_and_number_fields(): void
    {
        $lead = Lead::factory()->create();

        // 1. Text with min_length, max_length, regex
        $codeDef = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Promo Code',
            'key' => 'promo_code',
            'field_type' => CustomFieldType::Text,
            'is_required' => false,
            'is_active' => true,
            'validation_rules' => [
                'min_length' => 3,
                'max_length' => 6,
                'regex' => '^[A-Z0-9]+$',
            ],
            'sort_order' => 1,
        ]);

        // Valid code
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'promo_code' => 'SAVE10',
        ]);
        $this->assertSame('SAVE10', $this->service->valuesFor(CrmEntityType::Lead, $lead->id)['promo_code']);

        // Too short
        try {
            $this->service->saveValues(CrmEntityType::Lead, $lead->id, ['promo_code' => 'AB']);
            $this->fail('Expected min_length validation failure');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('custom_fields.promo_code', $e->errors());
        }

        // Invalid regex
        try {
            $this->service->saveValues(CrmEntityType::Lead, $lead->id, ['promo_code' => 'code!']);
            $this->fail('Expected regex validation failure');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('custom_fields.promo_code', $e->errors());
        }

        // 2. Number with min and max
        $scoreDef = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Credit Score',
            'key' => 'credit_score',
            'field_type' => CustomFieldType::Number,
            'is_required' => false,
            'is_active' => true,
            'validation_rules' => [
                'min' => 300,
                'max' => 850,
            ],
            'sort_order' => 2,
        ]);

        // Valid score
        $this->service->saveValues(CrmEntityType::Lead, $lead->id, [
            'credit_score' => 720,
        ]);
        $this->assertEquals(720, $this->service->valuesFor(CrmEntityType::Lead, $lead->id)['credit_score']);

        // Out of bounds
        try {
            $this->service->saveValues(CrmEntityType::Lead, $lead->id, ['credit_score' => 900]);
            $this->fail('Expected max score validation failure');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('custom_fields.credit_score', $e->errors());
        }
    }

    public function test_apply_search_matches_only_searchable_definitions(): void
    {
        $searchableField = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'License Number',
            'key' => 'license_num',
            'field_type' => CustomFieldType::Text,
            'is_searchable' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $nonSearchableField = CustomFieldDefinition::query()->create([
            'entity_type' => CrmEntityType::Lead,
            'name' => 'Internal Tag',
            'key' => 'internal_tag',
            'field_type' => CustomFieldType::Text,
            'is_searchable' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $leadA = Lead::factory()->create(['first_name' => 'Alpha']);
        $leadB = Lead::factory()->create(['first_name' => 'Beta']);

        // Lead A has "SPECIAL-XYZ" in searchable field
        $this->service->saveValues(CrmEntityType::Lead, $leadA->id, [
            'license_num' => 'SPECIAL-XYZ',
        ]);

        // Lead B has "SPECIAL-XYZ" in non-searchable field
        $this->service->saveValues(CrmEntityType::Lead, $leadB->id, [
            'internal_tag' => 'SPECIAL-XYZ',
        ]);

        $results = CustomFieldService::applySearch(Lead::query(), CrmEntityType::Lead, 'SPECIAL-XYZ')->get();

        $this->assertCount(1, $results);
        $this->assertTrue($results->contains('id', $leadA->id));
        $this->assertFalse($results->contains('id', $leadB->id));
    }
}
