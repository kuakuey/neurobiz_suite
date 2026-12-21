<?php

namespace App\Livewire\Settings;

use App\Jobs\DispatchOutboundEventJob;
use App\Models\InboundWebhookLog;
use App\Models\Integration;
use App\Models\OutboundEvent;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Integraciones')]
class Integrations extends Component
{
    public string $tab = 'n8n';

    public string $bot_token = '';

    public string $chatbot_webhook_url = '';

    public bool $chatbot_active = false;

    public string $n8n_webhook_url = '';

    public string $n8n_hmac_secret = '';

    public string $n8n_header_name = 'X-N8N-Auth';

    public string $n8n_header_value = '';

    public bool $n8n_active = false;

    public ?string $apiToken = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $n8n = Integration::ofType('n8n');
        $this->n8n_webhook_url = (string) ($n8n?->credential('webhook_url') ?: $n8n?->base_url);
        $this->n8n_hmac_secret = (string) ($n8n?->credential('hmac_secret') ?? '');
        $this->n8n_header_name = (string) ($n8n?->credential('header_name') ?? 'X-N8N-Auth');
        $this->n8n_header_value = (string) ($n8n?->credential('header_value') ?? '');
        $this->n8n_active = (bool) ($n8n?->is_active ?? false);

        $chatbot = Integration::ofType('chatbot');
        $this->bot_token = (string) ($chatbot?->credential('inbound_token') ?? '');
        $this->chatbot_webhook_url = (string) ($chatbot?->credential('webhook_url') ?: $chatbot?->base_url);
        $this->chatbot_active = (bool) ($chatbot?->is_active ?? false);
    }

    public function generateBotToken(): void
    {
        $this->bot_token = Str::random(40);
    }

    public function saveChatbot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->chatbot_webhook_url = trim($this->chatbot_webhook_url);
        $this->bot_token = trim($this->bot_token);

        $this->validate([
            'chatbot_webhook_url' => [$this->chatbot_active ? 'required' : 'nullable', 'url', 'max:500'],
            'bot_token' => ['nullable', 'string', 'max:100'],
        ], [
            'chatbot_webhook_url.required' => 'Pon la URL del chatbot para activarlo.',
            'chatbot_webhook_url.url' => 'La URL del chatbot no es válida.',
        ]);

        if ($this->bot_token === '') {
            $this->bot_token = Str::random(40);
        }

        Integration::query()->updateOrCreate(
            ['type' => 'chatbot'],
            [
                'name' => 'Chatbot',
                'base_url' => $this->chatbot_webhook_url,
                'is_active' => $this->chatbot_active,
                'credentials' => [
                    'webhook_url' => $this->chatbot_webhook_url,
                    'inbound_token' => $this->bot_token,
                    'hmac_secret' => $this->bot_token,
                ],
            ]
        );

        session()->flash('status', 'Conexión del chatbot guardada.');
    }

    public function saveN8n(): void
    {
        if ($this->n8n_hmac_secret === '') {
            $this->n8n_hmac_secret = Str::random(40);
        }

        Integration::query()->updateOrCreate(
            ['type' => 'n8n'],
            [
                'name' => 'n8n',
                'base_url' => $this->n8n_webhook_url,
                'is_active' => $this->n8n_active,
                'credentials' => [
                    'webhook_url' => $this->n8n_webhook_url,
                    'hmac_secret' => $this->n8n_hmac_secret,
                    'header_name' => $this->n8n_header_name,
                    'header_value' => $this->n8n_header_value,
                ],
            ]
        );

        session()->flash('status', 'n8n guardado.');
    }

    public function generateApiToken(): void
    {
        $this->apiToken = auth()->user()->createToken('n8n')->plainTextToken;
        session()->flash('status', 'Token generado. Cópialo ahora; no se volverá a mostrar.');
    }

    public function retry(int $id): void
    {
        $event = OutboundEvent::query()->findOrFail($id);
        $event->status = 'pending';
        $event->save();
        DispatchOutboundEventJob::dispatch($event);
        session()->flash('status', 'Evento reenviado a la cola.');
    }

    public function render()
    {
        return view('livewire.settings.integrations', [
            'inbound' => InboundWebhookLog::query()->latest()->limit(30)->get(),
            'outbound' => OutboundEvent::query()->latest()->limit(30)->get(),
            'diagnosticUrl' => url('/webhooks/diagnostico'),
            'whatsappReplyUrl' => url('/webhooks/whatsapp/bot'),
            'apiBase' => url('/api/v1'),
        ]);
    }
}
