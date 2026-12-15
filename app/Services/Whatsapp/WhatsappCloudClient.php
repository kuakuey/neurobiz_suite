<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsappCloudClient
{
    public function __construct(private WhatsappAccount $account) {}

    /**
     * @return array<string, mixed>
     */
    public function sendText(string $to, string $body): array
    {
        if (! $this->account->configured()) {
            throw new RuntimeException('Esta línea de WhatsApp no está activa.');
        }

        $digits = preg_replace('/\D+/', '', $to) ?? '';
        $response = $this->http()->post($this->url('messages'), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $digits,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $body,
            ],
        ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?: 'WhatsApp rechazó el mensaje.';

            throw new RuntimeException($message);
        }

        return $response->json();
    }

    /**
     * Consulta el número en Meta. No pide historial ni envía mensajes.
     *
     * @return array<string, mixed>
     */
    public function phoneProfile(): array
    {
        if ($this->account->phone_number_id === '' || $this->account->accessToken() === '') {
            throw new RuntimeException('Guarda el Phone number ID y el token antes de probar.');
        }

        $response = $this->http()->get($this->url(''), [
            'fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status',
        ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?: 'Meta rechazó la consulta del número.';

            throw new RuntimeException($message);
        }

        return $response->json();
    }

    /**
     * Pide una sola vez el historial del WhatsApp Business del celular.
     *
     * @return array<string, mixed>
     */
    public function syncHistory(): array
    {
        if (! $this->account->configured()) {
            throw new RuntimeException('Esta línea de WhatsApp no está activa.');
        }

        $response = $this->http()->post($this->url('smb_app_data'), [
            'messaging_product' => 'whatsapp',
            'sync_type' => 'history',
        ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?: 'No se pudo pedir el historial del celular.';

            throw new RuntimeException($message);
        }

        return $response->json();
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)
            ->acceptJson()
            ->withToken($this->account->accessToken());
    }

    private function url(string $path): string
    {
        $base = 'https://graph.facebook.com/'.$this->account->graphVersion().'/'.$this->account->phone_number_id;

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }
}
