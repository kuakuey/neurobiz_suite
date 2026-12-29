<?php

namespace App\Services\Whatsapp;

use App\Models\Person;
use App\Models\User;
use App\Models\WhatsappAccount;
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
        private PersonMatcher $people,
        private WhatsappAutomation $automation,
    ) {}

    /**
     * Procesa un cambio del webhook ya validado para esa línea.
     *
     * @param  array<string, mixed>  $change
     */
    public function ingestChange(WhatsappAccount $account, array $change): void
    {
        $value = is_array($change['value'] ?? null) ? $change['value'] : [];
        $field = (string) ($change['field'] ?? '');
        $names = $this->contactNames(is_array($value['contacts'] ?? null) ? $value['contacts'] : []);
        $displayPhone = $this->text(
            is_array($value['metadata'] ?? null) ? ($value['metadata']['display_phone_number'] ?? null) : null
        );

        if ($field === 'messages') {
            foreach ($this->listOf($value['messages'] ?? null) as $message) {
                $this->storeIncoming($account, $message, $names, $displayPhone);
            }

            foreach ($this->listOf($value['message_echoes'] ?? null) as $message) {
                $this->storePhoneEcho($account, $message, $names);
            }

            foreach ($this->listOf($value['statuses'] ?? null) as $status) {
                $this->storeStatus($status);
            }
        }

        if ($field === 'smb_message_echoes') {
            foreach ($this->listOf($value['message_echoes'] ?? null) as $message) {
                $this->storePhoneEcho($account, $message, $names);
            }
        }

        if ($field === 'history') {
            foreach ($this->listOf($value['history'] ?? null) as $chunk) {
                $this->storeHistoryChunk($account, $chunk);
            }
        }
    }

    public function sendText(WhatsappConversation $conversation, ?User $user, string $body): WhatsappMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Escribe un mensaje.');
        }

        $account = $conversation->account;
        if (! $account || ! $account->configured()) {
            throw new RuntimeException('La línea de este chat no está activa. Revísala en Configuración → WhatsApp.');
        }

        if (! $conversation->withinServiceWindow()) {
            throw new RuntimeException('La ventana de 24 horas está cerrada. WhatsApp solo acepta plantillas aprobadas.');
        }

        $response = $account->client()->sendText($conversation->wa_id, $body);
        $waMessageId = $response['messages'][0]['id'] ?? null;

        $message = $conversation->messages()->create([
            'sent_by' => $user?->id,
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

        if ($user) {
            $this->clearAdvisorRequest($conversation);
        }

        return $message;
    }

    public function applyAdvisorRequest(WhatsappConversation $conversation, bool $needed): void
    {
        $botWasOn = (bool) $conversation->bot_active;
        $conversation->needs_advisor = $needed;
        if ($needed) {
            $conversation->bot_active = false;
        }
        $conversation->save();

        if ($needed && $botWasOn) {
            $this->automation->notifyBotToggled($conversation, false);
        }
    }

    public function setBotActive(WhatsappConversation $conversation, bool $active): WhatsappConversation
    {
        $wasOn = (bool) $conversation->bot_active;
        if ($wasOn === $active) {
            return $conversation;
        }

        $conversation->bot_active = $active;
        if ($active) {
            $conversation->needs_advisor = false;
        }
        $conversation->save();

        $this->automation->notifyBotToggled($conversation, $active);

        return $conversation;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function findConversation(array $data): ?WhatsappConversation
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

    public function clearAdvisorRequest(WhatsappConversation $conversation): void
    {
        if (! $conversation->needs_advisor) {
            return;
        }

        $conversation->needs_advisor = false;
        $conversation->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function saveAsContact(WhatsappConversation $conversation, User $owner, array $attributes = []): Person
    {
        $name = trim((string) ($attributes['name'] ?? ''));
        if ($name === '') {
            $name = $conversation->name ?: ($conversation->phone_e164 ?: 'Contacto WhatsApp');
        }

        $phone = trim((string) ($attributes['phone'] ?? ''));
        if ($phone === '') {
            $phone = $conversation->phone_e164 ?: $conversation->wa_id;
        }

        $profile = is_array($attributes['profile'] ?? null) ? $attributes['profile'] : [];
        $profile['channel'] = $profile['channel'] ?? 'WhatsApp';
        $profile['inbox_name'] = $profile['inbox_name'] ?? $conversation->account?->name;

        $person = $this->people->upsert([
            'name' => $name,
            'phone' => $phone,
            'email' => $attributes['email'] ?? null,
            'source' => 'whatsapp',
            'notes' => $attributes['notes'] ?? null,
            'profile' => array_filter($profile, fn (mixed $value) => $value !== null && $value !== '' && $value !== []),
        ], $owner->id);

        $conversation->name = $name;
        $conversation->person_id = $person->id;
        $conversation->save();

        return $person;
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, ?string>  $names
     */
    private function storeIncoming(WhatsappAccount $account, array $message, array $names, ?string $displayPhone = null): void
    {
        $waMessageId = isset($message['id']) ? (string) $message['id'] : '';
        if ($waMessageId !== '' && WhatsappMessage::query()->where('wa_message_id', $waMessageId)->exists()) {
            return;
        }

        $waId = (string) ($message['from'] ?? '');
        if ($waId === '') {
            return;
        }

        if ($this->isOwnLine($account, $waId, $displayPhone)) {
            $this->storePhoneEcho($account, $message, $names);

            return;
        }

        $conversation = $this->conversationFor($account, $waId, $names[$waId] ?? null);
        $at = $this->timestampOf($message);
        $body = $this->bodyFrom($message);
        $stored = $this->insertMessage($conversation, $waMessageId, 'inbound', $message, $body, 'received', $at);
        if (! $stored) {
            return;
        }

        $this->touchConversation($conversation, $at, $body, inbound: true, unread: true);
        $this->automation->notifyIncoming($conversation, $stored);
    }

    private function isOwnLine(WhatsappAccount $account, string $from, ?string $displayPhone): bool
    {
        $fromNorm = PhoneNormalizer::normalized($from);
        if ($fromNorm === null) {
            return false;
        }

        foreach ([$account->display_phone, $displayPhone] as $candidate) {
            $norm = PhoneNormalizer::normalized(is_string($candidate) ? $candidate : null);
            if ($norm !== null && $norm === $fromNorm) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mensaje escrito en el WhatsApp Business del celular. No abre la ventana de 24 horas.
     *
     * @param  array<string, mixed>  $message
     * @param  array<string, ?string>  $names
     */
    private function storePhoneEcho(WhatsappAccount $account, array $message, array $names): void
    {
        $waId = (string) ($message['to'] ?? '');
        if ($waId === '') {
            return;
        }

        $conversation = $this->conversationFor($account, $waId, $names[$waId] ?? null);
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
    private function storeHistoryChunk(WhatsappAccount $account, array $chunk): void
    {
        if (isset($chunk['errors'])) {
            return;
        }

        foreach ($this->listOf($chunk['threads'] ?? null) as $thread) {
            $waId = (string) ($thread['id'] ?? $thread['context']['wa_id'] ?? '');
            if ($waId === '') {
                continue;
            }

            $conversation = $this->conversationFor($account, $waId, null);
            foreach ($this->listOf($thread['messages'] ?? null) as $message) {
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
    private function insertMessage(
        WhatsappConversation $conversation,
        string $waMessageId,
        string $direction,
        array $message,
        string $body,
        string $status,
        Carbon $at,
    ): ?WhatsappMessage {
        if ($waMessageId !== '' && WhatsappMessage::query()->where('wa_message_id', $waMessageId)->exists()) {
            return null;
        }

        try {
            return $conversation->messages()->create([
                'wa_message_id' => $waMessageId !== '' ? $waMessageId : null,
                'direction' => $direction,
                'type' => (string) ($message['type'] ?? 'unknown'),
                'body' => $body,
                'media' => $this->mediaFrom($message),
                'status' => $status,
                'wa_timestamp' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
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

    private function conversationFor(WhatsappAccount $account, string $waId, ?string $name): WhatsappConversation
    {
        $phone = PhoneNormalizer::toE164($waId);
        $conversation = WhatsappConversation::query()->firstOrCreate(
            ['whatsapp_account_id' => $account->id, 'wa_id' => $waId],
            [
                'phone_e164' => $phone,
                'name' => $this->text($name),
                'bot_active' => $this->automation->globalActive(),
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
        $timezone = (string) config('app.timezone', 'America/Guayaquil');

        return isset($message['timestamp'])
            ? Carbon::createFromTimestamp((int) $message['timestamp'], $timezone)
            : now($timezone);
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
     * @return list<array<string, mixed>>
     */
    private function listOf(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, 'is_array'));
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

    /**
     * Id, pie de foto y metadatos que Meta manda con audios, fotos y archivos.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    private function mediaFrom(array $message): ?array
    {
        $type = (string) ($message['type'] ?? '');
        $block = is_array($message[$type] ?? null) ? $message[$type] : null;

        if (in_array($type, ['image', 'video', 'audio', 'document', 'sticker'], true) && $block) {
            $media = array_filter([
                'id' => $this->text($block['id'] ?? null),
                'mime_type' => $this->text($block['mime_type'] ?? null),
                'sha256' => $this->text($block['sha256'] ?? null),
                'caption' => $this->text($block['caption'] ?? null),
                'filename' => $this->text($block['filename'] ?? null),
            ], fn ($value) => $value !== null);

            if (! empty($block['voice'])) {
                $media['voice'] = true;
            }
            if (array_key_exists('animated', $block)) {
                $media['animated'] = (bool) $block['animated'];
            }

            return $media !== [] ? $media : null;
        }

        if ($type === 'location' && $block) {
            $location = array_filter([
                'latitude' => $block['latitude'] ?? null,
                'longitude' => $block['longitude'] ?? null,
                'name' => $this->text($block['name'] ?? null),
                'address' => $this->text($block['address'] ?? null),
            ], fn ($value) => $value !== null && $value !== '');

            return $location !== [] ? $location : null;
        }

        if ($type === 'reaction' && $block) {
            $reaction = array_filter([
                'emoji' => $this->text($block['emoji'] ?? null),
                'reacted_message_id' => $this->text($block['message_id'] ?? null),
            ], fn ($value) => $value !== null);

            return $reaction !== [] ? $reaction : null;
        }

        return null;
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
