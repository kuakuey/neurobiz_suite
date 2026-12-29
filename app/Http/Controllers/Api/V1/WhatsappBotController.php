<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Whatsapp\WhatsappInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsappBotController extends Controller
{
    /**
     * n8n apaga el bot de un chat. El CRM queda como si lo hubieras apagado a mano.
     */
    public function deactivate(Request $request, WhatsappInboxService $inbox): JsonResponse
    {
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'phone_number_id' => ['nullable', 'string', 'max:40'],
            'to' => ['nullable', 'string', 'max:32'],
        ]);

        if (empty($data['conversation_id']) && trim((string) ($data['to'] ?? '')) === '') {
            return response()->json(['message' => 'Indica conversation_id, o la línea y el número.'], 422);
        }

        $conversation = $inbox->findConversation($data);
        if (! $conversation) {
            return response()->json(['message' => 'No encuentro ese chat. Indica conversation_id, o la línea y el número.'], 404);
        }

        $inbox->setBotActive($conversation, false);
        $conversation->refresh();

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'bot_active' => false,
                'requiere_asesor' => (bool) $conversation->needs_advisor,
            ],
        ]);
    }
}
