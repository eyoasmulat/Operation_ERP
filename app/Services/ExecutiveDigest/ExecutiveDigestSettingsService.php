<?php

namespace App\Services\ExecutiveDigest;

use App\Models\ExecutiveDigestSetting;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Settings\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExecutiveDigestSettingsService
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly SettingsService $systemSettings,
    ) {}

    public function current(): ExecutiveDigestSetting
    {
        return ExecutiveDigestSetting::query()->firstOrCreate(
            ['id' => 1],
            $this->defaults(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return config('executive_digest.defaults');
    }

    public function timezone(): string
    {
        return (string) $this->systemSettings->get('company.timezone');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, User $actor): ExecutiveDigestSetting
    {
        return DB::transaction(function () use ($data, $actor): ExecutiveDigestSetting {
            $setting = ExecutiveDigestSetting::query()->lockForUpdate()->firstOrCreate(
                ['id' => 1],
                $this->defaults(),
            );
            $before = $setting->only([
                'enabled',
                'send_at',
                'sections',
                'thresholds',
                'recipient_role_ids',
                'recipient_user_ids',
            ]);

            $setting->fill([
                'enabled' => $data['enabled'],
                'send_at' => $data['send_at'].':00',
                'sections' => array_values(array_unique($data['sections'])),
                'thresholds' => [
                    'cost_center_budget_percent' => (int) $data['cost_center_budget_percent'],
                    'escalation_pending_hours' => (int) $data['escalation_pending_hours'],
                ],
                'recipient_role_ids' => array_values(array_unique(array_map('intval', $data['recipient_role_ids'] ?? []))),
                'recipient_user_ids' => array_values(array_unique(array_map('intval', $data['recipient_user_ids'] ?? []))),
                'updated_by' => $actor->getKey(),
            ]);
            $setting->save();

            $this->audit->record(
                'executive_digest.settings_updated',
                $setting,
                $before,
                $setting->only([
                    'enabled',
                    'send_at',
                    'sections',
                    'thresholds',
                    'recipient_role_ids',
                    'recipient_user_ids',
                ]),
                $data['reason'] ?? null,
                $actor,
            );

            return $setting->refresh();
        });
    }

    public function isDue(CarbonInterface $now): bool
    {
        $setting = $this->current();

        return $setting->enabled
            && $now->format('H:i') >= Carbon::parse((string) $setting->send_at)->format('H:i');
    }
}
