<?php

namespace App\Services\Whatsapp;

use App\Jobs\DispatchOutboundEventJob;
use App\Models\Integration;
use App\Models\OutboundEvent;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WhatsappAutomation
{
    private const GLOBAL_CACHE_KEY = 'whatsapp.bot_global';

    public function globalActive(): bool
    {
        return (bool) Cache::get(self::GLOBAL_CACHE_KEY, false);
    }

    public function setGlobalActive(bool $active): void
    {
        Cache::forever(self::GLOBAL_CACHE_KEY, $active);
        $this->notifyBotGlobalToggled($active);
    }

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
            'payload' => $this->payload($conversation, $message),
            'status' => 'pending',
            'attempts' => 0,
        ]);

        DispatchOutboundEventJob::dispatchAfterResponse($event);
    }

    /**
     * Avisa a n8n que en este chat se encendió o apagó el bot.
     */
    public function notifyBotToggled(WhatsappConversation $conversation, bool $active): void
    {
        $conversation->loadMissing(['account', 'person']);

        if (! $this->canDeliver()) {
            return;
        }

        $user = auth()->user();
        $event = OutboundEvent::query()->create([
            'event_id' => (string) Str::uuid(),
            'type' => $active ? 'whatsapp.bot.activated' : 'whatsapp.bot.deactivated',
            'destination' => 'n8n',
            'payload' => [
                ...$this->conversationPayload($conversation),
                'bot_active' => $active,
                'activated_by' => $user?->id,
                'activated_by_name' => $user?->name,
                'occurred_at' => now()->toIso8601String(),
            ],
            'status' => 'pending',
            'attempts' => 0,
        ]);

        DispatchOutboundEventJob::dispatchAfterResponse($event);
    }

    /**
     * Avisa a n8n que el valor por defecto del bot para chats nuevos cambió.
     */
    public function notifyBotGlobalToggled(bool $active): void
    {
        if (! $this->canDeliver()) {
            return;
        }

        $user = auth()->user();
        $event = OutboundEvent::query()->create([
            'event_id' => (string) Str::uuid(),
            'type' => $active ? 'whatsapp.bot.global.activated' : 'whatsapp.bot.global.deactivated',
            'destination' => 'n8n',
            'payload' => [
                'bot_active' => $active,
                'scope' => 'new_chats',
                'default_for_new_chats' => $active,
                'activated_by' => $user?->id,
                'activated_by_name' => $user?->name,
                'occurred_at' => now()->toIso8601String(),
            ],
            'status' => 'pending',
            'attempts' => 0,
        ]);

        DispatchOutboundEventJob::dispatchAfterResponse($event);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(WhatsappConversation $conversation, WhatsappMessage $message): array
    {
        $type = (string) ($message->type ?: 'unknown');
        $media = is_array($message->media) ? $message->media : [];

        return [
            ...$this->conversationPayload($conversation),
            'message_id' => $message->id,
            'wa_message_id' => $message->wa_message_id,
            'text' => $message->body,
            'type' => $type,
            'message_type' => $type,
            'message_label' => $this->label($type),
            'caption' => $media['caption'] ?? null,
            'media_id' => $media['id'] ?? null,
            'mime_type' => $media['mime_type'] ?? null,
            'filename' => $media['filename'] ?? null,
            'is_voice_note' => (bool) ($media['voice'] ?? false),
            'is_animated' => (bool) ($media['animated'] ?? false),
            'latitude' => $media['latitude'] ?? null,
            'longitude' => $media['longitude'] ?? null,
            'location_name' => $media['name'] ?? null,
            'location_address' => $media['address'] ?? null,
            'within_service_window' => $conversation->withinServiceWindow(),
            'occurred_at' => ($message->wa_timestamp ?? now())->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function conversationPayload(WhatsappConversation $conversation): array
    {
        return [
            'conversation_id' => $conversation->id,
            'phone_number_id' => $conversation->account?->phone_number_id,
            'line' => $conversation->account?->name,
            'wa_id' => $conversation->wa_id,
            'phone' => $conversation->phone_e164,
            'name' => $conversation->displayName(),
            'person_id' => $conversation->person_id,
            'bot_active' => (bool) $conversation->bot_active,
            'requiere_asesor' => (bool) $conversation->needs_advisor,
        ];
    }

    private function label(string $type): string
    {
        return match ($type) {
            'text' => 'Texto',
            'image' => 'Imagen',
            'video' => 'Video',
            'audio' => 'Audio',
            'document' => 'Documento',
            'sticker' => 'Sticker',
            'location' => 'Ubicación',
            'contacts' => 'Contacto',
            'reaction' => 'Reacción',
            'button' => 'Botón',
            'interactive' => 'Respuesta',
            default => $type !== '' ? $type : 'Mensaje',
        };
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
