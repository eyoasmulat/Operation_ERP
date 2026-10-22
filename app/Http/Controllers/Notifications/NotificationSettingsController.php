<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationEventPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NotificationSettingsController extends Controller
{
    public function __construct(private readonly NotificationEventPolicy $policy) {}

    public function edit(): Response
    {
        return Inertia::render('notifications/settings', [
            'events' => $this->policy->adminCatalog(),
            'recipient_labels' => (array) config('notifications.recipient_labels', []),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $keys = array_keys((array) config('notifications.events', []));

        $data = $request->validate([
            'events' => ['required', 'array'],
            'events.*.event_key' => ['required', 'string', Rule::in($keys)],
            'events.*.enabled' => ['required', 'boolean'],
            'events.*.recipients' => ['nullable', 'array'],
            'events.*.recipients.*' => ['string'],
        ]);

        $this->policy->sync($data['events']);

        return back()->with('status', 'Company notification settings saved.');
    }
}
