<?php

namespace Database\Seeders;

use App\Models\FollowUpRule;
use App\Models\LeadSource;
use App\Models\NumberSequence;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class CrmReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'lead' => 'LEAD-',
            'organization' => 'ORG-',
            'contact' => 'CON-',
            'customer' => 'CUS-',
            'opportunity' => 'OPP-',
            'activity' => 'ACT-',
            'ticket' => 'TCK-',
        ] as $entity => $prefix) {
            NumberSequence::query()->firstOrCreate(
                ['entity' => $entity],
                ['prefix' => $prefix, 'padding' => 6, 'last_value' => 0],
            );
        }

        foreach (['Website', 'Referral', 'Cold call', 'Exhibition', 'Other'] as $name) {
            LeadSource::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        $stages = [
            ['name' => 'Qualification', 'slug' => 'qualification', 'sort_order' => 1, 'win_probability' => 10],
            ['name' => 'Proposal', 'slug' => 'proposal', 'sort_order' => 2, 'win_probability' => 40],
            ['name' => 'Negotiation', 'slug' => 'negotiation', 'sort_order' => 3, 'win_probability' => 70],
            ['name' => 'Won', 'slug' => 'won', 'sort_order' => 4, 'win_probability' => 100, 'is_won' => true],
            ['name' => 'Lost', 'slug' => 'lost', 'sort_order' => 5, 'win_probability' => 0, 'is_lost' => true],
        ];

        foreach ($stages as $stage) {
            PipelineStage::query()->firstOrCreate(['slug' => $stage['slug']], $stage);
        }

        $bySlug = PipelineStage::query()->pluck('id', 'slug');
        $allowed = [
            'qualification' => ['proposal', 'lost'],
            'proposal' => ['negotiation', 'lost'],
            'negotiation' => ['won', 'lost'],
            'lost' => ['qualification'],
        ];

        foreach ($allowed as $from => $tos) {
            foreach ($tos as $to) {
                PipelineStageTransition::query()->firstOrCreate([
                    'from_stage_id' => $bySlug[$from],
                    'to_stage_id' => $bySlug[$to],
                ]);
            }
        }

        FollowUpRule::query()->firstOrCreate(
            ['name' => 'Lead created follow-up'],
            [
                'trigger_entity' => 'lead',
                'trigger_event' => 'created',
                'activity_subject' => 'Follow up with new lead',
                'due_days' => 2,
                'is_active' => true,
            ],
        );

        FollowUpRule::query()->firstOrCreate(
            ['name' => 'Lead contacted follow-up'],
            [
                'trigger_entity' => 'lead',
                'trigger_event' => 'status:contacted',
                'activity_subject' => 'Second contact attempt',
                'due_days' => 3,
                'is_active' => true,
            ],
        );

        Product::query()->firstOrCreate(
            ['sku' => 'SVC-IMPL'],
            ['name' => 'Implementation service', 'type' => 'service', 'unit_price' => 5000, 'currency' => 'USD', 'is_active' => true],
        );
        Product::query()->firstOrCreate(
            ['sku' => 'SVC-SUP'],
            ['name' => 'Support retainer', 'type' => 'service', 'unit_price' => 1200, 'currency' => 'USD', 'is_active' => true],
        );

        $owner = User::query()->first();

        if ($owner !== null) {
            Project::query()->firstOrCreate(
                ['code' => 'PRJ-001'],
                ['name' => 'Pilot rollout', 'status' => 'active', 'owner_id' => $owner->id],
            );
        }
    }
}
