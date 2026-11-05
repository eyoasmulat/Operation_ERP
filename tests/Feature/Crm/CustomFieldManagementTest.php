<?php

namespace Tests\Feature\Crm;

use App\Enums\CrmEntityType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\Lead;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CustomFieldManagementTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_custom_fields_index_requires_permission(): void
    {
        $this->get(route('crm.custom-fields.index'))->assertRedirect('/login');

        $this->actingAs($this->userWithPermissions(['crm_leads.view']))
            ->get(route('crm.custom-fields.index'))
            ->assertForbidden();

        $this->actingAs($this->crmUser())
            ->get(route('crm.custom-fields.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/settings/custom-fields')
                ->has('definitions'));
    }

    public function test_can_create_a_select_custom_field_with_options(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.custom-fields.store'), [
                'entity_type' => 'lead',
                'name' => 'Lead Rating Tier',
                'key' => 'lead_rating_tier',
                'field_type' => 'select',
                'is_required' => false,
                'options' => [
                    ['label' => 'Tier 1 - Hot', 'value' => 'tier_1'],
                    ['label' => 'Tier 2 - Warm', 'value' => 'tier_2'],
                    ['label' => 'Tier 3 - Cold', 'value' => 'tier_3'],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $definition = CustomFieldDefinition::query()->where('key', 'lead_rating_tier')->firstOrFail();
        $this->assertSame(3, $definition->options()->count());
    }

    public function test_can_create_a_text_custom_field_even_if_empty_options_submitted(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.custom-fields.store'), [
                'entity_type' => 'lead',
                'name' => 'Tax Number',
                'key' => 'tax_number',
                'field_type' => 'text',
                'is_required' => false,
                'options' => [
                    ['label' => '', 'value' => '', 'is_active' => true],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $definition = CustomFieldDefinition::query()->where('key', 'tax_number')->firstOrFail();
        $this->assertSame(0, $definition->options()->count());
    }

    public function test_can_create_a_multi_select_custom_field(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.custom-fields.store'), [
                'entity_type' => 'contact',
                'name' => 'Preferred Channels',
                'key' => 'preferred_channels',
                'field_type' => 'multi_select',
                'is_required' => false,
                'options' => [
                    ['label' => 'Email', 'value' => 'email'],
                    ['label' => 'Phone', 'value' => 'phone'],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $definition = CustomFieldDefinition::query()->where('key', 'preferred_channels')->firstOrFail();
        $this->assertSame(2, $definition->options()->count());
    }

    public function test_can_update_custom_field_and_its_options(): void
    {
        $admin = $this->crmUser();
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Original Name',
            'key' => 'custom_dropdown',
            'field_type' => 'select',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $optA = $definition->options()->create(['label' => 'Option A', 'value' => 'opt_a', 'sort_order' => 0]);
        $optB = $definition->options()->create(['label' => 'Option B', 'value' => 'opt_b', 'sort_order' => 1]);

        // Update name, modify option A, delete option B, add option C
        $this->actingAs($admin)
            ->put(route('crm.custom-fields.update', $definition), [
                'name' => 'Updated Custom Field',
                'is_required' => true,
                'options' => [
                    ['id' => $optA->id, 'label' => 'Option A (Renamed)', 'value' => 'opt_a', 'sort_order' => 0, 'is_active' => true],
                    ['label' => 'Option C (New)', 'value' => 'opt_c', 'sort_order' => 1, 'is_active' => true],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $definition->refresh();
        $this->assertSame('Updated Custom Field', $definition->name);
        $this->assertTrue($definition->is_required);

        $this->assertDatabaseHas('custom_field_options', ['id' => $optA->id, 'label' => 'Option A (Renamed)']);
        $this->assertDatabaseMissing('custom_field_options', ['id' => $optB->id]);
        $this->assertDatabaseHas('custom_field_options', ['definition_id' => $definition->id, 'value' => 'opt_c']);
    }

    public function test_cannot_delete_select_option_that_has_stored_values(): void
    {
        $admin = $this->crmUser();
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Department Size',
            'key' => 'department_size',
            'field_type' => 'select',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $opt1 = $definition->options()->create(['label' => 'Small', 'value' => 'small', 'sort_order' => 0]);
        $opt2 = $definition->options()->create(['label' => 'Large', 'value' => 'large', 'sort_order' => 1]);

        $lead = Lead::factory()->create();
        CustomFieldValue::query()->create([
            'definition_id' => $definition->id,
            'entity_type' => CrmEntityType::Lead,
            'entity_id' => $lead->id,
            'value_text' => 'large',
        ]);

        // Attempting to remove option 'large' (opt2) should be rejected
        $this->actingAs($admin)
            ->put(route('crm.custom-fields.update', $definition), [
                'name' => $definition->name,
                'options' => [
                    ['id' => $opt1->id, 'label' => 'Small', 'value' => 'small', 'sort_order' => 0, 'is_active' => true],
                ],
            ])
            ->assertSessionHasErrors(['options']);

        $this->assertDatabaseHas('custom_field_options', ['id' => $opt2->id]);
    }

    public function test_can_toggle_and_reorder_custom_fields(): void
    {
        $admin = $this->crmUser();
        $f1 = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Field One',
            'key' => 'field_one',
            'field_type' => 'text',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $f2 = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Field Two',
            'key' => 'field_two',
            'field_type' => 'text',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        // Toggle
        $this->actingAs($admin)
            ->patch(route('crm.custom-fields.toggle', $f1))
            ->assertRedirect();
        $this->assertFalse($f1->fresh()->is_active);

        // Reorder
        $this->actingAs($admin)
            ->patch(route('crm.custom-fields.reorder'), [
                'definition_ids' => [$f2->id, $f1->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertEquals(1, $f2->fresh()->sort_order);
        $this->assertEquals(2, $f1->fresh()->sort_order);
    }

    public function test_cannot_delete_custom_field_with_values_but_can_delete_unused(): void
    {
        $admin = $this->crmUser();
        $definition = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Budget',
            'key' => 'budget',
            'field_type' => 'number',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $lead = Lead::factory()->create();
        CustomFieldValue::query()->create([
            'definition_id' => $definition->id,
            'entity_type' => CrmEntityType::Lead,
            'entity_id' => $lead->id,
            'value_number' => 5000,
        ]);

        // Block delete
        $this->actingAs($admin)
            ->delete(route('crm.custom-fields.destroy', $definition))
            ->assertSessionHasErrors(['custom_field']);
        $this->assertDatabaseHas('custom_field_definitions', ['id' => $definition->id]);

        // Create unused field and delete
        $unused = CustomFieldDefinition::query()->create([
            'entity_type' => 'lead',
            'name' => 'Unused Field',
            'key' => 'unused_field',
            'field_type' => 'text',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->actingAs($admin)
            ->delete(route('crm.custom-fields.destroy', $unused))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseMissing('custom_field_definitions', ['id' => $unused->id]);
    }
}
