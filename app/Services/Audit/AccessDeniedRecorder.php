<?php

namespace App\Services\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records security.access_denied for 403 responses to signed-in people.
 * Throttled per person, route and minute, and it can never change the response: every failure is swallowed.
 */
final class AccessDeniedRecorder
{
    public function record(Request $request, int $status): void
    {
        if ($status !== 403) {
            return;
        }

        try {
            $user = $request->user();

            if ($user === null) {
                return;
            }

            $route = $request->route()?->getName() ?? $request->method().' '.$request->path();
            $window = (int) config('audit.denied_throttle_seconds', 60);
            $key = sprintf('audit:denied:%s:%s:%s', $user->getKey(), $route, now()->format('YmdHi'));

            if (! Cache::add($key, 1, $window)) {
                return;
            }

            $subject = collect($request->route()?->parameters() ?? [])->filter(fn ($value) => $value instanceof Model)->last();
            $trail = app(ActivityLogAuditTrail::class);

            $trail->write(
                action: 'security.access_denied',
                subjectType: $subject?->getMorphClass(),
                subjectId: $subject?->getKey(),
                after: ['route' => $route, 'method' => $request->method()],
                actor: $user,
                failClosed: false,
                outcome: 'denied',
            );

            $downloadEvent = AuditAccessLogger::DOWNLOAD_ROUTES[$request->route()?->getName()] ?? null;

            if ($downloadEvent !== null && $subject !== null) {
                $trail->write(
                    action: $downloadEvent,
                    subjectType: $subject->getMorphClass(),
                    subjectId: $subject->getKey(),
                    after: ['route' => $route],
                    actor: $user,
                    failClosed: false,
                    outcome: 'denied',
                );
            }
        } catch (Throwable $e) {
            Log::error('Could not audit an access-denied response.', ['exception' => $e]);
        }
    }
}
