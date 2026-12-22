<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\Whatsapp\WhatsappInboxService;
use App\Support\PhoneNormalizer;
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
            'conversation_id' => ['nullable', 'integer'],
            'phone_number_id' => ['nullable', 'string', 'max:40'],
            'to' => ['nullable', 'string', 'max:32'],
        ]);

        $text = trim((string) ($data['text'] ?? ''));
        $hasAdvisorFlag = $request->exists('requiere_asesor');
        if ($text === '' && ! $hasAdvisorFlag) {
            return response()->json(['message' => 'Indica text o requiere_asesor.'], 422);
        }

        $conversation = $this->conversation($data);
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

        return response()->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'message_id' => $message?->id,
            'requiere_asesor' => (bool) $conversation->fresh()?->needs_advisor,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function conversation(array $data): ?WhatsappConversation
    {
        if (! empty($data['conversation_id'])) {
            return WhatsappConversation::query()->find($data['conversation_id']);
        }

        $to = preg_replace('/\D+/', '', (string) ($data['to'] ?? '')) ?? '';
        if ($to === '') {
            return null;
        }

        $accounts = WhatsappAccount::query()->active()->get();
        if (! empty($data['phone_number_id'])) {
            $accounts = $accounts->where('phone_number_id', (string) $data['phone_number_id']);
        }

        if ($accounts->count() !== 1) {
            return null;
        }

        $phone = PhoneNormalizer::toE164($to);

        return WhatsappConversation::query()
            ->where('whatsapp_account_id', $accounts->first()->id)
            ->where(function ($query) use ($to, $phone) {
                $query->where('wa_id', $to);
                if ($phone) {
                    $query->orWhere('phone_e164', $phone);
                }
            })
            ->first();
    }
}
