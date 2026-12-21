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
     * n8n y el chatbot responden un chat. El mensaje sale por la línea de esa conversación.
     */
    public function __invoke(Request $request, WhatsappInboxService $inbox): JsonResponse
    {
        $tokens = array_values(array_filter([
            (string) (Integration::ofType('chatbot')?->credential('inbound_token') ?? ''),
            (string) (Integration::active('n8n')?->credential('hmac_secret') ?? ''),
        ], fn (string $token) => $token !== ''));

        if ($tokens === []) {
            return response()->json(['message' => 'Ni n8n ni el chatbot tienen token para responder.'], 503);
        }

        $given = (string) $request->header('X-CRM-Token', '');
        $valid = $given !== '' && collect($tokens)->contains(fn (string $token) => hash_equals($token, $given));
        if (! $valid) {
            return response()->json(['message' => 'Token inválido.'], 401);
        }

        $data = $request->validate([
            'text' => ['required', 'string', 'max:4096'],
            'conversation_id' => ['nullable', 'integer'],
            'phone_number_id' => ['nullable', 'string', 'max:40'],
            'to' => ['nullable', 'string', 'max:32'],
        ]);

        $conversation = $this->conversation($data);
        if (! $conversation) {
            return response()->json(['message' => 'No encuentro ese chat. Indica conversation_id, o la línea y el número.'], 404);
        }

        try {
            $message = $inbox->sendText($conversation, null, $data['text']);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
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
