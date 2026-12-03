<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Messaging\TelegramLinkingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramLinkingService $linking): JsonResponse
    {
        $configuredSecret = (string) config('messaging.telegram.webhook_secret', '');
        if ($configuredSecret !== '') {
            $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
            abort_unless(hash_equals($configuredSecret, $providedSecret), 403);
        }

        $linked = $linking->handleWebhookUpdate($request->all());

        return response()->json(['ok' => true, 'linked' => $linked]);
    }
}
