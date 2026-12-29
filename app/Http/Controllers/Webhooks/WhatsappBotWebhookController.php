<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Whatsapp\WhatsappInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class WhatsappBotWebhookController extends Controller
{
    /**
     * n8n responde un chat. El mensaje sale por la línea de esa conversación.
     */
    public function __invoke(Request $request, WhatsappInboxService $inbox): JsonResponse
    {
        $token = (string) (Integration::active('n8n')?->credential('hmac_secret') ?? '');
        if ($token === '') {
            return response()->json(['message' => 'El webhook no tiene token para responder.'], 503);
        }

        $given = (string) $request->header('X-CRM-Token', '');
        if ($given === '' || ! hash_equals($token, $given)) {
            return response()->json(['message' => 'Token inválido.'], 401);
        }

        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:4096'],
            'requiere_asesor' => ['sometimes', 'boolean'],
            'bot_active' => ['sometimes', 'boolean'],
            'conversation_id' => ['nullable', 'integer'],
            'phone_number_id' => ['nullable', 'string', 'max:40'],
            'to' => ['nullable', 'string', 'max:32'],
        ]);

        $text = trim((string) ($data['text'] ?? ''));
        $hasAdvisorFlag = $request->exists('requiere_asesor');
        $hasBotFlag = $request->exists('bot_active');
        if ($text === '' && ! $hasAdvisorFlag && ! $hasBotFlag) {
            return response()->json(['message' => 'Indica text, requiere_asesor o bot_active.'], 422);
        }

        $conversation = $inbox->findConversation($data);
        if (! $conversation) {
            return response()->json(['message' => 'No encuentro ese chat. Indica conversation_id, o la línea y el número.'], 404);
        }

        $message = null;
        try {
            if ($text !== '') {
                $message = $inbox->sendText($conversation, null, $text);
            }
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if ($hasAdvisorFlag) {
            $inbox->applyAdvisorRequest($conversation, $request->boolean('requiere_asesor'));
        }

        if ($hasBotFlag) {
            $inbox->setBotActive($conversation, $request->boolean('bot_active'));
        }

        $conversation->refresh();

        return response()->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'message_id' => $message?->id,
            'bot_active' => (bool) $conversation->bot_active,
            'requiere_asesor' => (bool) $conversation->needs_advisor,
        ]);
    }
}
