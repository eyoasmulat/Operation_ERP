<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureAuditContext
{
    public function __construct(private readonly AuditContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->startRequest($request);

        $response = $next($request);

        if ($this->context->requestId() !== null) {
            $response->headers->set('X-Request-Id', $this->context->requestId());
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->reset();
    }
}
