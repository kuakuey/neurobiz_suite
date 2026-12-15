<?php

namespace App\Services\Whatsapp;

use App\Models\Integration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsappCloudClient
{
    private ?Integration $integration;

    public function __construct()
    {
        $this->integration = Integration::active('whatsapp');
    }

    public function configured(): bool
    {
        return $this->integration !== null
            && $this->phoneNumberId() !== ''
            && $this->accessToken() !== ''
            && $this->appSecret() !== ''
            && $this->verifyToken() !== '';
    }

    public function phoneNumberId(): string
    {
        return (string) ($this->integration?->credential('phone_number_id') ?? '');
    }

    public function verifyToken(): string
    {
        return (string) ($this->integration?->credential('verify_token') ?? '');
    }

    public function appSecret(): string
    {
        return (string) ($this->integration?->credential('app_secret') ?? '');
    }

    public function validSignature(string $raw, string $header): bool
    {
        $secret = $this->appSecret();
        if ($secret === '' || $header === '') {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $raw, $secret);

        return hash_equals($expected, $header);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendText(string $to, string $body): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp no está configurado.');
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
        $integration = Integration::ofType('whatsapp');
        $phoneNumberId = (string) ($integration?->credential('phone_number_id') ?? '');
        $token = (string) ($integration?->credential('access_token') ?? '');
        $version = (string) ($integration?->credential('graph_version') ?: 'v22.0');
        if (preg_match('/^v\d+\.\d+$/', $version) !== 1) {
            $version = 'v22.0';
        }

        if ($phoneNumberId === '' || $token === '') {
            throw new RuntimeException('Guarda el Phone number ID y el token antes de probar.');
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->withToken($token)
            ->get('https://graph.facebook.com/'.$version.'/'.$phoneNumberId, [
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
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp no está configurado.');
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

    private function accessToken(): string
    {
        return (string) ($this->integration?->credential('access_token') ?? '');
    }

    private function graphVersion(): string
    {
        $version = (string) ($this->integration?->credential('graph_version') ?: 'v22.0');

        return preg_match('/^v\d+\.\d+$/', $version) === 1 ? $version : 'v22.0';
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)
            ->acceptJson()
            ->withToken($this->accessToken());
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.$this->graphVersion().'/'.$this->phoneNumberId().'/'.ltrim($path, '/');
    }
}
