<?php

namespace App\Services\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Who/where/how context shared by every audit entry written during one request, job or command.
 * Singleton (see AuditServiceProvider). AuditLog::creating copies these values onto new entries.
 */
final class AuditContext
{
    private ?string $requestId = null;

    private ?string $batchUuid = null;

    private ?string $source = null;

    private ?string $routeName = null;

    private ?string $httpMethod = null;

    private ?string $userAgent = null;

    private ?string $sessionIdHash = null;

    private ?int $impersonatorId = null;

    /** @var list<array<string, mixed>> */
    private array $queueFrames = [];

    public function startRequest(Request $request): void
    {
        $header = (string) $request->headers->get('X-Request-Id', '');

        $this->requestId = Str::isUuid($header) ? strtolower($header) : (string) Str::uuid();
        $this->batchUuid = null;
        $this->source = 'web';
        $this->routeName = $request->route()?->getName();
        $this->httpMethod = $request->getMethod();
        $this->userAgent = $request->userAgent() === null ? null : mb_substr($request->userAgent(), 0, 255);
        $this->sessionIdHash = $request->hasSession() && $request->session()->getId() !== ''
            ? hash('sha256', $request->session()->getId())
            : null;
        $this->impersonatorId = null;
    }

    public function reset(): void
    {
        $this->requestId = $this->batchUuid = $this->source = $this->routeName = null;
        $this->httpMethod = $this->userAgent = $this->sessionIdHash = null;
        $this->impersonatorId = null;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }

    public function batchUuid(): ?string
    {
        return $this->batchUuid;
    }

    /**
     * Runs $fn so that every audit entry written inside shares one batch_uuid
     * (for example one import or one bulk change). Nested calls reuse the outer batch.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function batch(callable $fn): mixed
    {
        $outer = $this->batchUuid;
        $this->batchUuid ??= (string) Str::uuid();

        try {
            return $fn();
        } finally {
            $this->batchUuid = $outer;
        }
    }

    /** Called when a queued job starts; keeps the originating request id when the job carries one. */
    public function enterQueue(?string $requestId): void
    {
        $this->queueFrames[] = $this->snapshot();

        $this->source = 'queue';
        $this->requestId = $requestId !== null && Str::isUuid($requestId) ? $requestId : (string) Str::uuid();
        $this->batchUuid = null;
    }

    public function leaveQueue(): void
    {
        $frame = array_pop($this->queueFrames);

        if ($frame !== null) {
            $this->restore($frame);
        }
    }

    /**
     * Values for the new audit columns. Source falls back to console for artisan, scheduler and tests
     * without a request; "system" for anything else.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'request_id' => $this->requestId,
            'batch_uuid' => $this->batchUuid,
            'source' => $this->source ?? (app()->runningInConsole() ? 'console' : 'system'),
            'route_name' => $this->routeName,
            'http_method' => $this->httpMethod,
            'user_agent' => $this->userAgent,
            'session_id_hash' => $this->sessionIdHash,
            'impersonator_id' => $this->impersonatorId,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'requestId' => $this->requestId, 'batchUuid' => $this->batchUuid, 'source' => $this->source,
            'routeName' => $this->routeName, 'httpMethod' => $this->httpMethod, 'userAgent' => $this->userAgent,
            'sessionIdHash' => $this->sessionIdHash, 'impersonatorId' => $this->impersonatorId,
        ];
    }

    /** @param  array<string, mixed>  $frame */
    private function restore(array $frame): void
    {
        foreach ($frame as $property => $value) {
            $this->{$property} = $value;
        }
    }
}
