<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Whatsapp\WhatsappCloudClient;
use App\Services\Whatsapp\WhatsappInboxService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class WhatsappWebhookController extends Controller
{
    public function verify(Request $request, WhatsappCloudClient $client): Response
    {
        if (! $client->configured()) {
            return response('WhatsApp no está configurado.', SymfonyResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        $mode = (string) $request->query('hub_mode', '');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');

        if ($mode === 'subscribe' && $token !== '' && hash_equals($client->verifyToken(), $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Token de verificación inválido.', SymfonyResponse::HTTP_FORBIDDEN);
    }

    public function receive(Request $request, WhatsappCloudClient $client, WhatsappInboxService $inbox): Response
    {
        if (! $client->configured()) {
            return response('WhatsApp no está configurado.', SymfonyResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        $raw = $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if (! $client->validSignature($raw, $signature)) {
            return response('Firma inválida.', SymfonyResponse::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($raw, true);
        if (is_array($payload)) {
            $inbox->ingest($payload);
        }

        return response('ok');
    }
}
