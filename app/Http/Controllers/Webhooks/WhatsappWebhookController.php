<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\WhatsappAccount;
use App\Services\Whatsapp\WhatsappInboxService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class WhatsappWebhookController extends Controller
{
    /**
     * Meta verifica la URL con el verify token de cualquiera de las líneas.
     */
    public function verify(Request $request): Response
    {
        $accounts = WhatsappAccount::query()->get();
        if ($accounts->isEmpty()) {
            return response('WhatsApp no está configurado.', SymfonyResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        $mode = (string) $request->query('hub_mode', '');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');

        $matches = $token !== '' && $accounts->contains(
            fn (WhatsappAccount $account) => $account->verifyToken() !== '' && hash_equals($account->verifyToken(), $token)
        );

        if ($mode === 'subscribe' && $matches) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Token de verificación inválido.', SymfonyResponse::HTTP_FORBIDDEN);
    }

    public function receive(Request $request, WhatsappInboxService $inbox): Response
    {
        $accounts = WhatsappAccount::query()->active()->get()
            ->filter(fn (WhatsappAccount $account) => $account->configured());

        if ($accounts->isEmpty()) {
            return response('WhatsApp no está configurado.', SymfonyResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        $raw = $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        // La firma tiene que ser de alguna de las líneas; si no, no es de Meta.
        if (! $accounts->contains(fn (WhatsappAccount $account) => $account->validSignature($raw, $signature))) {
            return response('Firma inválida.', SymfonyResponse::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return response('ok');
        }

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $phoneNumberId = (string) ($change['value']['metadata']['phone_number_id'] ?? '');
                $account = $accounts->firstWhere('phone_number_id', $phoneNumberId);

                // Cada línea acepta solo lo que está firmado con su propio secreto.
                if (! $account || ! $account->validSignature($raw, $signature)) {
                    continue;
                }

                $inbox->ingestChange($account, $change);
            }
        }

        return response('ok');
    }
}
