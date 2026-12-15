<?php

namespace App\Services\Whatsapp;

use App\Models\Person;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\PersonMatcher;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use RuntimeException;

class WhatsappInboxService
{
    public function __construct(
        private WhatsappCloudClient $client,
        private PersonMatcher $people,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function ingest(array $payload): void
    {
        if (! $this->client->configured()) {
            return;
        }

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($phoneNumberId !== '' && $phoneNumberId !== $this->client->phoneNumberId()) {
                    continue;
                }

                $field = (string) ($change['field'] ?? '');
                $names = $this->contactNames($value['contacts'] ?? []);

                if ($field === 'messages') {
                    foreach ($value['messages'] ?? [] as $message) {
                        if (is_array($message)) {
                            $this->storeIncoming($message, $names);
                        }
                    }

                    foreach ($value['statuses'] ?? [] as $status) {
                        if (is_array($status)) {
                            $this->storeStatus($status);
                        }
                    }
                }

                if ($field === 'smb_message_echoes') {
                    foreach ($value['message_echoes'] ?? [] as $message) {
                        if (is_array($message)) {
                            $this->storePhoneEcho($message, $names);
                        }
                    }
                }

                if ($field === 'history') {
                    foreach ($value['history'] ?? [] as $chunk) {
                        if (is_array($chunk)) {
                            $this->storeHistoryChunk($chunk);
                        }
                    }
                }
            }
        }
    }

    public function sendText(WhatsappConversation $conversation, User $user, string $body): WhatsappMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Escribe un mensaje.');
        }

        if (! $conversation->withinServiceWindow()) {
            throw new RuntimeException('La ventana de 24 horas está cerrada. WhatsApp solo acepta plantillas aprobadas.');
        }

        $response = $this->client->sendText($conversation->wa_id, $body);
        $waMessageId = $response['messages'][0]['id'] ?? null;

        $message = $conversation->messages()->create([
            'sent_by' => $user->id,
            'wa_message_id' => is_string($waMessageId) ? $waMessageId : null,
            'direction' => 'outbound',
            'type' => 'text',
            'body' => $body,
            'status' => 'sent',
            'wa_timestamp' => now(),
        ]);

        $conversation->forceFill([
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($body, 140),
        ])->save();

        return $message;
    }

    public function saveAsContact(WhatsappConversation $conversation, User $owner): Person
    {
        $person = $this->people->upsert([
            'name' => $conversation->name ?: ($conversation->phone_e164 ?: 'Contacto WhatsApp'),
            'phone' => $conversation->phone_e164 ?: $conversation->wa_id,
            'source' => 'whatsapp',
            'profile' => [
                'channel' => 'WhatsApp',
            ],
        ], $owner->id);

        $conversation->person_id = $person->id;
        $conversation->save();

        return $person;
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $names
     */
    private function storeIncoming(array $message, array $names): void
    {
        $waMessageId = isset($message['id']) ? (string) $message['id'] : '';
        if ($waMessageId !== '' && WhatsappMessage::query()->where('wa_message_id', $waMessageId)->exists()) {
            return;
        }

        $waId = (string) ($message['from'] ?? '');
        if ($waId === '') {
            return;
        }

        $conversation = $this->conversationFor($waId, isset($names[$waId]) ? (string) $names[$waId] : null);
        $at = $this->timestampOf($message);
        $body = $this->bodyFrom($message);
        if (! $this->insertMessage($conversation, $waMessageId, 'inbound', $message, $body, 'received', $at)) {
            return;
        }

        $this->touchConversation($conversation, $at, $body, inbound: true, unread: true);
    }

    /**
     * Mensaje escrito en el WhatsApp Business del celular. No abre la ventana de 24 horas.
     *
     * @param  array<string, mixed>  $message
     * @param  array<string, ?string>  $names
     */
    private function storePhoneEcho(array $message, array $names): void
    {
        $waId = (string) ($message['to'] ?? '');
        if ($waId === '') {
            return;
        }

        $conversation = $this->conversationFor($waId, $names[$waId] ?? null);
        $at = $this->timestampOf($message);
        $body = $this->bodyFrom($message);
        if (! $this->insertMessage($conversation, (string) ($message['id'] ?? ''), 'outbound', $message, $body, 'sent', $at)) {
            return;
        }

        $this->touchConversation($conversation, $at, $body, inbound: false, unread: false);
    }

    /**
     * @param  array<string, mixed>  $chunk
     */
    private function storeHistoryChunk(array $chunk): void
    {
        if (isset($chunk['errors'])) {
            return;
        }

        foreach ($chunk['threads'] ?? [] as $thread) {
            if (! is_array($thread)) {
                continue;
            }

            $waId = (string) ($thread['id'] ?? $thread['context']['wa_id'] ?? '');
            if ($waId === '') {
                continue;
            }

            $conversation = $this->conversationFor($waId, null);
            foreach ($thread['messages'] ?? [] as $message) {
                if (! is_array($message)) {
                    continue;
                }

                $from = (string) ($message['from'] ?? '');
                $inbound = isset($message['from_user_id']) || ($from !== '' && $this->sameNumber($from, $waId));
                $at = $this->timestampOf($message);
                $body = $this->bodyFrom($message);
                $status = $this->historyStatus($message, $inbound);
                if (! $this->insertMessage($conversation, (string) ($message['id'] ?? ''), $inbound ? 'inbound' : 'outbound', $message, $body, $status, $at)) {
                    continue;
                }

                $this->touchConversation($conversation, $at, $body, inbound: $inbound, unread: false);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function insertMessage(
        WhatsappConversation $conversation,
        string $waMessageId,
        string $direction,
        array $message,
        string $body,
        string $status,
        Carbon $at,
    ): bool {
        if ($waMessageId !== '' && WhatsappMessage::query()->where('wa_message_id', $waMessageId)->exists()) {
            return false;
        }

        try {
            $conversation->messages()->create([
                'wa_message_id' => $waMessageId !== '' ? $waMessageId : null,
                'direction' => $direction,
                'type' => (string) ($message['type'] ?? 'unknown'),
                'body' => $body,
                'status' => $status,
                'wa_timestamp' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function touchConversation(WhatsappConversation $conversation, Carbon $at, string $body, bool $inbound, bool $unread): void
    {
        $updates = [];

        if ($conversation->last_message_at === null || $at->greaterThan($conversation->last_message_at)) {
            $updates['last_message_at'] = $at;
            $updates['last_message_preview'] = Str::limit($body, 140);
        }

        if ($inbound && ($conversation->last_inbound_at === null || $at->greaterThan($conversation->last_inbound_at))) {
            $updates['last_inbound_at'] = $at;
        }

        if ($unread) {
            $updates['unread_count'] = $conversation->unread_count + 1;
        }

        if ($updates !== []) {
            $conversation->forceFill($updates)->save();
        }
    }

    /**
     * @param  array<int, mixed>  $contacts
     * @return array<string, ?string>
     */
    private function contactNames(array $contacts): array
    {
        $names = [];
        foreach ($contacts as $contact) {
            if (is_array($contact) && isset($contact['wa_id'])) {
                $names[(string) $contact['wa_id']] = $this->text($contact['profile']['name'] ?? null);
            }
        }

        return $names;
    }

    private function conversationFor(string $waId, ?string $name): WhatsappConversation
    {
        $phone = PhoneNormalizer::toE164($waId);
        $conversation = WhatsappConversation::query()->firstOrCreate(
            ['wa_id' => $waId],
            [
                'phone_e164' => $phone,
                'name' => $this->text($name),
            ],
        );

        if ($phone && ! $conversation->phone_e164) {
            $conversation->phone_e164 = $phone;
        }

        $name = $this->text($name);
        if ($name && ! $conversation->name) {
            $conversation->name = $name;
        }

        if (! $conversation->person_id && $phone) {
            $person = $this->people->find(['phone' => $phone]);
            if ($person) {
                $conversation->person_id = $person->id;
            }
        }

        if ($conversation->isDirty()) {
            $conversation->save();
        }

        return $conversation;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function timestampOf(array $message): Carbon
    {
        return isset($message['timestamp'])
            ? Carbon::createFromTimestamp((int) $message['timestamp'])
            : now();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function historyStatus(array $message, bool $inbound): string
    {
        $status = (string) ($message['history_context']['status'] ?? '');

        return match ($status) {
            'sent', 'delivered', 'read' => $status,
            'played' => 'read',
            'error' => 'failed',
            'pending' => 'sent',
            default => $inbound ? 'received' : 'sent',
        };
    }

    private function sameNumber(string $left, string $right): bool
    {
        $leftDigits = preg_replace('/\D+/', '', $left) ?? '';
        $rightDigits = preg_replace('/\D+/', '', $right) ?? '';

        return $leftDigits !== '' && $leftDigits === $rightDigits;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function storeStatus(array $status): void
    {
        $waMessageId = (string) ($status['id'] ?? '');
        $next = (string) ($status['status'] ?? '');
        if ($waMessageId === '' || $next === '') {
            return;
        }

        $message = WhatsappMessage::query()->where('wa_message_id', $waMessageId)->first();
        if (! $message) {
            return;
        }

        $rank = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
        $current = $rank[$message->status] ?? 0;
        $incoming = $rank[$next] ?? 0;
        if ($incoming < $current && $next !== 'failed') {
            return;
        }

        $message->status = $next;
        $error = $status['errors'][0]['title'] ?? $status['errors'][0]['message'] ?? null;
        if (is_string($error) && $error !== '') {
            $message->error = $error;
        }
        $message->save();
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function bodyFrom(array $message): string
    {
        $type = (string) ($message['type'] ?? 'unknown');

        return match ($type) {
            'text' => (string) ($message['text']['body'] ?? ''),
            'image' => $this->caption($message['image'] ?? null, 'Imagen'),
            'video' => $this->caption($message['video'] ?? null, 'Video'),
            'audio' => '[Audio]',
            'document' => $this->caption($message['document'] ?? null, 'Documento'),
            'sticker' => '[Sticker]',
            'media_placeholder' => '[Archivo]',
            'location' => '[Ubicación]',
            'contacts' => '[Contacto]',
            'reaction' => (string) ($message['reaction']['emoji'] ?? '[Reacción]'),
            'button' => (string) ($message['button']['text'] ?? '[Botón]'),
            'interactive' => (string) (
                $message['interactive']['button_reply']['title']
                ?? $message['interactive']['list_reply']['title']
                ?? '[Respuesta]'
            ),
            default => '[Mensaje]',
        };
    }

    private function caption(mixed $media, string $label): string
    {
        $caption = is_array($media) ? $this->text($media['caption'] ?? null) : null;

        return $caption ? '['.$label.'] '.$caption : '['.$label.']';
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
