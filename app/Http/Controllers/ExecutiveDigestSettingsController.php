<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateExecutiveDigestSettingsRequest;
use App\Jobs\ExecutiveDigest\SendExecutiveDigestTestMailJob;
use App\Models\Role;
use App\Models\User;
use App\Services\ExecutiveDigest\ExecutiveDigestSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExecutiveDigestSettingsController extends Controller
{
    public function index(Request $request, ExecutiveDigestSettingsService $settings): Response
    {
        $setting = $settings->current();

        return Inertia::render('settings/executive-digest', [
            'settings' => [
                'enabled' => $setting->enabled,
                'send_at' => substr((string) $setting->send_at, 0, 5),
                'sections' => $setting->sections,
                'thresholds' => $setting->thresholds,
                'recipient_role_ids' => $setting->recipient_role_ids,
                'recipient_user_ids' => $setting->recipient_user_ids,
            ],
            'sections' => config('executive_digest.sections'),
            'roles' => Role::query()
                ->where('is_active', true)
                ->whereHas('permissions', fn ($query) => $query->where('name', 'executive_digest.receive'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'users' => User::query()
                ->activeWithAnyPermission(['executive_digest.receive'])
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ])->values(),
            'timezone' => $settings->timezone(),
            'currency' => config('finance.currency', 'ETB'),
            'can_update' => $request->user()?->can('system_settings.update') ?? false,
        ]);
    }

    public function update(
        UpdateExecutiveDigestSettingsRequest $request,
        ExecutiveDigestSettingsService $settings,
    ): RedirectResponse {
        $settings->update($request->validated(), $request->user());

        return back()->with('status', 'Executive digest settings saved.');
    }

    public function sendTest(
        Request $request,
        ExecutiveDigestSettingsService $settings,
    ): RedirectResponse {
        $setting = $settings->current();
        $now = CarbonImmutable::now($settings->timezone());

        SendExecutiveDigestTestMailJob::dispatch(
            (int) $request->user()->getKey(),
            (string) $request->user()->email,
            $now->toDateString(),
            $setting->sections ?? [],
            $setting->thresholds ?? [],
        )->afterCommit();

        return back()->with('status', 'A test digest was queued for your account email address.');
    }
}
