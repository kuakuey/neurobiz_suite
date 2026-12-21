<?php

namespace App\Services\Whatsapp;

use App\Jobs\DispatchOutboundEventJob;
use App\Models\Integration;
use App\Models\OutboundEvent;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Str;

class WhatsappAutomation
{
    /**
     * Avisa a n8n y al chatbot de un mensaje nuevo del cliente.
     * Cada destino solo recibe el aviso si tiene URL y está activo.
     */
    public function notifyIncoming(WhatsappConversation $conversation, WhatsappMessage $message): void
    {
        $conversation->loadMissing(['account', 'person']);

        $payload = [
            'conversation_id' => $conversation->id,
            'phone_number_id' => $conversation->account?->phone_number_id,
            'line' => $conversation->account?->name,
            'wa_id' => $conversation->wa_id,
            'phone' => $conversation->phone_e164,
            'name' => $conversation->displayName(),
            'person_id' => $conversation->person_id,
            'message_id' => $message->id,
            'wa_message_id' => $message->wa_message_id,
            'text' => $message->body,
            'type' => $message->type,
            'within_service_window' => $conversation->withinServiceWindow(),
            'occurred_at' => ($message->wa_timestamp ?? now())->toIso8601String(),
        ];

        foreach (['n8n', 'chatbot'] as $destination) {
            if (! $this->canDeliver($destination)) {
                continue;
            }

            $event = OutboundEvent::query()->create([
                'event_id' => (string) Str::uuid(),
                'type' => 'whatsapp.message.received',
                'destination' => $destination,
                'payload' => $payload,
                'status' => 'pending',
                'attempts' => 0,
            ]);

            DispatchOutboundEventJob::dispatch($event);
        }
    }

    private function canDeliver(string $destination): bool
    {
        $integration = Integration::active($destination);
        if (! $integration) {
            return false;
        }

        $url = (string) ($integration->credential('webhook_url') ?: $integration->base_url);

        return $url !== '';
    }
}
