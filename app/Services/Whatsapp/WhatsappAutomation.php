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
     * Avisa a n8n de un mensaje nuevo del cliente, si la integración está activa y tiene URL.
     */
    public function notifyIncoming(WhatsappConversation $conversation, WhatsappMessage $message): void
    {
        $conversation->loadMissing(['account', 'person']);

        if (! $this->canDeliver()) {
            return;
        }

        $event = OutboundEvent::query()->create([
            'event_id' => (string) Str::uuid(),
            'type' => 'whatsapp.message.received',
            'destination' => 'n8n',
            'payload' => [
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
            ],
            'status' => 'pending',
            'attempts' => 0,
        ]);

        DispatchOutboundEventJob::dispatchAfterResponse($event);
    }

    private function canDeliver(): bool
    {
        $integration = Integration::active('n8n');
        if (! $integration) {
            return false;
        }

        $url = (string) ($integration->credential('webhook_url') ?: $integration->base_url);

        return $url !== '';
    }
}
