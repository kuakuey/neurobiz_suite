<?php

namespace App\Support;

/**
 * Normaliza un contacto que llega plano (formulario o API)
 * o dentro del webhook de Chatwoot que n8n reenvía.
 */
class IncomingContact
{
    /**
     * @param  array<mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        if (array_is_list($input)) {
            $first = $input[0] ?? null;
            $input = is_array($first) ? $first : [];
        }

        $body = $input;
        if (isset($input['body']) && is_array($input['body']) && self::isChatwoot($input['body'])) {
            $body = $input['body'];
        }

        if (self::isChatwoot($body)) {
            return self::fromChatwoot($body);
        }

        return self::flat($input);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function isChatwoot(array $payload): bool
    {
        return isset($payload['event'])
            || isset($payload['sender'])
            || isset($payload['conversation'])
            || isset($payload['contact'])
            || isset($payload['phone_number'])
            || isset($payload['contact_type']);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private static function fromChatwoot(array $body): array
    {
        $contact = self::contactFrom($body);
        $conversation = is_array($body['conversation'] ?? null) ? $body['conversation'] : [];

        if ($contact === [] && self::looksLikeContact($body)) {
            $contact = $body;
        }

        $id = $contact['id'] ?? ($conversation['contact_id'] ?? ($conversation['contact_inbox']['contact_id'] ?? null));
        $profile = self::profileFrom($body, $contact, $conversation);

        return array_filter([
            'name' => self::text($contact['name'] ?? $contact['available_name'] ?? null),
            'phone' => self::text($contact['phone_number'] ?? $contact['phone'] ?? null),
            'email' => self::text($contact['email'] ?? null),
            'identifier' => self::text($contact['identifier'] ?? null),
            'chatwoot_contact_id' => ($id !== null && $id !== '') ? (string) $id : null,
            'source' => 'chatwoot',
            'profile' => $profile === [] ? null : $profile,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * Campos que una persona puede escribir a mano. Si $keepEmpty es true,
     * un campo vacío sirve para borrar ese dato sin tocar el resto del perfil.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function editableProfile(array $input, bool $keepEmpty = false): array
    {
        $labels = $input['labels'] ?? null;
        if (is_string($labels)) {
            $labels = array_values(array_filter(array_map(
                trim(...),
                explode(',', $labels)
            ), fn (string $label) => $label !== ''));
        }

        $profile = [
            'channel' => self::text($input['channel'] ?? null),
            'inbox_name' => self::text($input['inbox_name'] ?? null),
            'city' => self::text($input['city'] ?? null),
            'country' => self::text($input['country'] ?? null),
            'company_name' => self::text($input['company_name'] ?? null),
            'contact_type' => self::text($input['contact_type'] ?? null),
            'labels' => is_array($labels) && $labels !== [] ? array_values($labels) : null,
        ];

        if ($keepEmpty) {
            return $profile;
        }

        return array_filter($profile, fn (mixed $value) => $value !== null && $value !== []);
    }

    /**
     * En message_created el contacto es sender, no contact.
     * El agente asignado vive en meta.assignee y no debe usarse como persona.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private static function contactFrom(array $body): array
    {
        $conversation = is_array($body['conversation'] ?? null) ? $body['conversation'] : [];
        $messageSender = $conversation['messages'][0]['sender'] ?? null;

        $candidates = [
            $body['sender'] ?? null,
            $body['contact'] ?? null,
            $conversation['meta']['sender'] ?? null,
            $messageSender,
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate) || self::isAgent($candidate)) {
                continue;
            }

            if (isset($candidate['phone_number']) || isset($candidate['email']) || isset($candidate['name']) || isset($candidate['id'])) {
                return $candidate;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function looksLikeContact(array $body): bool
    {
        return isset($body['phone_number']) || isset($body['contact_type']) || isset($body['identifier']);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $contact
     * @param  array<string, mixed>  $conversation
     * @return array<string, mixed>
     */
    private static function profileFrom(array $body, array $contact, array $conversation): array
    {
        $additional = is_array($contact['additional_attributes'] ?? null) ? $contact['additional_attributes'] : [];
        $custom = self::scalarBag($contact['custom_attributes'] ?? null);
        $conversationCustom = self::scalarBag($conversation['custom_attributes'] ?? null);
        $inbox = is_array($body['inbox'] ?? null) ? $body['inbox'] : (is_array($conversation['inbox'] ?? null) ? $conversation['inbox'] : []);
        $account = is_array($body['account'] ?? null)
            ? $body['account']
            : (is_array($contact['account'] ?? null) ? $contact['account'] : (is_array($conversation['account'] ?? null) ? $conversation['account'] : []));
        $assignee = is_array($conversation['meta']['assignee'] ?? null) ? $conversation['meta']['assignee'] : [];
        $labels = $conversation['labels'] ?? $body['labels'] ?? [];
        $social = self::socialFrom($additional);
        $lifted = ['city', 'country', 'country_code', 'company_name', 'description', 'social_profiles', 'social_twitter', 'social_facebook', 'social_linkedin', 'social_instagram', 'social_telegram'];
        $leftover = self::scalarBag(array_diff_key($additional, array_flip($lifted)));

        $profile = [
            'contact_type' => self::text($contact['contact_type'] ?? null),
            'blocked' => array_key_exists('blocked', $contact) ? (bool) $contact['blocked'] : null,
            'thumbnail' => self::text($contact['thumbnail'] ?? $contact['avatar_url'] ?? $contact['avatar'] ?? null),
            'channel' => self::channelName($conversation['channel'] ?? ($inbox['channel_type'] ?? ($body['channel'] ?? null))),
            'inbox_id' => self::text($inbox['id'] ?? $conversation['inbox_id'] ?? null),
            'inbox_name' => self::text($inbox['name'] ?? null),
            'account_id' => self::text($account['id'] ?? null),
            'account_name' => self::text($account['name'] ?? null),
            'conversation_id' => self::text($conversation['id'] ?? null),
            'conversation_display_id' => self::text($conversation['display_id'] ?? null),
            'conversation_status' => self::text($conversation['status'] ?? null),
            'labels' => self::stringList($labels),
            'whatsapp_source_id' => self::text($conversation['contact_inbox']['source_id'] ?? null),
            'assignee_name' => self::isAgent($assignee) ? self::text($assignee['available_name'] ?? $assignee['name'] ?? null) : null,
            'assignee_id' => self::isAgent($assignee) && isset($assignee['id']) ? (string) $assignee['id'] : null,
            'city' => self::text($additional['city'] ?? $contact['city'] ?? null),
            'country' => self::text($additional['country'] ?? $contact['country'] ?? null)
                ?? self::countryFromPhone($contact['phone_number'] ?? $contact['phone'] ?? null),
            'country_code' => self::text($additional['country_code'] ?? null),
            'company_name' => self::text($additional['company_name'] ?? null),
            'description' => self::text($additional['description'] ?? null),
            'social' => $social,
            'additional_attributes' => $leftover,
            'custom_attributes' => $custom,
            'conversation_attributes' => $conversationCustom,
        ];

        return array_filter($profile, fn (mixed $value) => $value !== null && $value !== [] && $value !== '');
    }

    private static function countryFromPhone(mixed $phone): ?string
    {
        $e164 = PhoneNormalizer::toE164(is_string($phone) ? $phone : null);

        if ($e164 !== null && str_starts_with($e164, '+593')) {
            return 'Ecuador';
        }

        return null;
    }

    private static function channelName(mixed $channel): ?string
    {
        $raw = self::text($channel);
        if ($raw === null) {
            return null;
        }

        return match ($raw) {
            'Channel::Whatsapp' => 'WhatsApp',
            'Channel::Instagram' => 'Instagram',
            'Channel::FacebookPage' => 'Facebook',
            'Channel::Email', 'Channel::Email::Channel' => 'Email',
            'Channel::WebWidget' => 'Web',
            'Channel::Api' => 'API',
            'Channel::Sms' => 'SMS',
            'Channel::Telegram' => 'Telegram',
            'Channel::Line' => 'Line',
            'Channel::Twitter' => 'Twitter',
            default => str_starts_with($raw, 'Channel::') ? substr($raw, 9) : $raw,
        };
    }

    /**
     * @param  array<string, mixed>  $additional
     * @return array<string, string>|null
     */
    private static function socialFrom(array $additional): ?array
    {
        $social = [];
        $profiles = is_array($additional['social_profiles'] ?? null) ? $additional['social_profiles'] : [];

        foreach (['twitter', 'facebook', 'linkedin', 'instagram', 'telegram'] as $network) {
            $value = self::text($profiles[$network] ?? $additional['social_'.$network] ?? null);
            if ($value !== null) {
                $social[$network] = $value;
            }
        }

        return $social === [] ? null : $social;
    }

    /**
     * @return list<string>|null
     */
    private static function stringList(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $list = [];
        foreach ($values as $value) {
            $text = self::text($value);
            if ($text !== null) {
                $list[] = $text;
            }
        }

        return $list === [] ? null : $list;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function scalarBag(mixed $bag): ?array
    {
        if (! is_array($bag)) {
            return null;
        }

        $clean = [];
        foreach ($bag as $key => $value) {
            if (! is_string($key) || is_array($value)) {
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $clean[$key] = is_bool($value) ? $value : (string) $value;
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private static function isAgent(array $candidate): bool
    {
        $type = $candidate['type'] ?? $candidate['sender_type'] ?? null;

        return $type === 'user' || $type === 'User';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function flat(array $input): array
    {
        $phone = $input['phone'] ?? $input['phone_raw'] ?? $input['phone_e164'] ?? null;
        $chatwootId = $input['chatwoot_contact_id'] ?? null;
        $profile = array_replace(
            is_array($input['profile'] ?? null) ? $input['profile'] : [],
            self::editableProfile($input)
        );
        if (! filled($profile['country'] ?? null)) {
            $country = self::countryFromPhone($phone);
            if ($country !== null) {
                $profile['country'] = $country;
            }
        }

        return array_filter([
            'name' => self::text($input['name'] ?? null),
            'phone' => self::text($phone),
            'email' => self::text($input['email'] ?? null),
            'source' => self::text($input['source'] ?? null),
            'notes' => self::text($input['notes'] ?? null),
            'identifier' => self::text($input['identifier'] ?? $input['chatwoot_identifier'] ?? null),
            'chatwoot_contact_id' => ($chatwootId !== null && $chatwootId !== '') ? self::text($chatwootId) : null,
            'owner_id' => $input['owner_id'] ?? null,
            'profile' => $profile === [] ? null : $profile,
        ], fn (mixed $value) => $value !== null && $value !== '');
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
