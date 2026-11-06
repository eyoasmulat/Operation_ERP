<?php

namespace Database\Seeders;

use App\Models\FollowUpRule;
use App\Models\LeadSource;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\Product;
use Illuminate\Database\Seeder;

class CrmReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            ['code' => 'website', 'name' => 'Website', 'color' => 'blue', 'position' => 1],
            ['code' => 'referral', 'name' => 'Referral', 'color' => 'emerald', 'position' => 2],
            ['code' => 'cold_call', 'name' => 'Cold call', 'color' => 'amber', 'position' => 3],
            ['code' => 'social_media', 'name' => 'Social media', 'color' => 'indigo', 'position' => 4],
            ['code' => 'event_trade_show', 'name' => 'Event / trade show', 'color' => 'purple', 'position' => 5],
            ['code' => 'partner', 'name' => 'Partner', 'color' => 'teal', 'position' => 6],
            ['code' => 'inbound_email', 'name' => 'Inbound email', 'color' => 'cyan', 'position' => 7],
            ['code' => 'other', 'name' => 'Other', 'color' => 'slate', 'position' => 8],
        ];

        foreach ($sources as $source) {
            LeadSource::query()->updateOrInsert(
                ['code' => $source['code']],
                [
                    'name' => $source['name'],
                    'color' => $source['color'],
                    'position' => $source['position'],
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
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
    }
}
