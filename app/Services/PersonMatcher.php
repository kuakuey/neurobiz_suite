<?php

namespace App\Services;

use App\Models\ExternalIdentity;
use App\Models\Person;
use App\Support\PhoneNormalizer;

class PersonMatcher
{
    public function find(array $hints): ?Person
    {
        $phone = PhoneNormalizer::toE164($hints['phone'] ?? $hints['phone_e164'] ?? null);
        $email = isset($hints['email']) ? strtolower(trim((string) $hints['email'])) : null;
        $identifier = $hints['identifier'] ?? $hints['chatwoot_identifier'] ?? null;
        $chatwootId = isset($hints['chatwoot_contact_id']) ? (string) $hints['chatwoot_contact_id'] : null;

        if ($chatwootId) {
            $person = Person::query()->where('chatwoot_contact_id', $chatwootId)->first();
            if ($person) {
                return $person;
            }

            $identity = ExternalIdentity::query()
                ->where('provider', 'chatwoot')
                ->where('external_id', $chatwootId)
                ->first();
            if ($identity) {
                return $identity->person;
            }
        }

        if ($phone) {
            $normalized = PhoneNormalizer::normalized($phone);
            $person = Person::query()
                ->where(function ($query) use ($phone, $normalized) {
                    $query->where('phone_e164', $phone);
                    if ($normalized) {
                        $query->orWhere('phone_normalized', $normalized);
                    }
                })
                ->first();
            if ($person) {
                return $person;
            }
        }

        if ($email) {
            $person = Person::query()->where('email', $email)->first();
            if ($person) {
                return $person;
            }
        }

        if ($identifier) {
            return Person::query()->where('chatwoot_identifier', $identifier)->first();
        }

        return null;
    }

    /**
     * Otra persona que ya usa el teléfono, el correo o el id de Chatwoot enviados.
     */
    public function conflictingPerson(Person $person, array $attributes): ?Person
    {
        $lookups = [];

        if ($phone = $this->text($attributes, 'phone', 'phone_raw', 'phone_e164')) {
            $lookups[] = ['phone' => $phone];
        }

        if ($email = $this->text($attributes, 'email')) {
            $lookups[] = ['email' => $email];
        }

        if ($chatwootId = $this->text($attributes, 'chatwoot_contact_id')) {
            $lookups[] = ['chatwoot_contact_id' => $chatwootId];
        }

        foreach ($lookups as $hints) {
            $match = $this->find($hints);
            if ($match && $match->id !== $person->id) {
                return $match;
            }
        }

        return null;
    }

    /**
     * Crea la persona o completa la que ya coincide por Chatwoot, teléfono o correo.
     * Un valor en blanco no borra lo que ya estaba guardado.
     */
    public function upsert(array $attributes, ?int $ownerId = null): Person
    {
        $person = $this->find($attributes);

        $chatwootId = $this->text($attributes, 'chatwoot_contact_id') ?? $person?->chatwoot_contact_id;

        $payload = [
            'name' => $this->text($attributes, 'name') ?? $person?->name ?? 'Sin nombre',
            'phone_raw' => $this->text($attributes, 'phone', 'phone_raw', 'phone_e164') ?? $person?->phone_raw,
            'email' => $this->text($attributes, 'email') ?? $person?->email,
            'source' => $person?->source ?: ($this->text($attributes, 'source') ?? 'manual'),
            'chatwoot_contact_id' => $chatwootId,
            'chatwoot_identifier' => $this->text($attributes, 'identifier', 'chatwoot_identifier') ?? $person?->chatwoot_identifier,
            'notes' => $this->text($attributes, 'notes') ?? $person?->notes,
            'owner_id' => $person?->owner_id ?: $ownerId,
            'profile' => $this->mergeProfile($person?->profile, $attributes['profile'] ?? null),
        ];

        if ($person) {
            $person->fill($payload)->save();
        } else {
            $person = Person::query()->create($payload);
        }

        if ($chatwootId) {
            $this->attachChatwoot($person, $chatwootId);
        }

        return $person->refresh();
    }

    /**
     * Actualiza la ficha indicada. Los campos presentes se aplican,
     * aunque vengan vacíos; los ausentes se dejan como están.
     */
    public function updatePerson(Person $person, array $attributes): Person
    {
        $payload = [
            'name' => $this->text($attributes, 'name') ?? $person->name,
        ];

        if ($this->hasAny($attributes, 'phone', 'phone_raw', 'phone_e164')) {
            $payload['phone_raw'] = $this->text($attributes, 'phone', 'phone_raw', 'phone_e164');
        }

        if (array_key_exists('email', $attributes)) {
            $payload['email'] = $this->text($attributes, 'email');
        }

        if ($this->text($attributes, 'source')) {
            $payload['source'] = $this->text($attributes, 'source');
        }

        if (array_key_exists('notes', $attributes)) {
            $payload['notes'] = $this->text($attributes, 'notes');
        }

        if (array_key_exists('chatwoot_contact_id', $attributes)) {
            $payload['chatwoot_contact_id'] = $this->text($attributes, 'chatwoot_contact_id');
        }

        if ($this->hasAny($attributes, 'identifier', 'chatwoot_identifier')) {
            $payload['chatwoot_identifier'] = $this->text($attributes, 'identifier', 'chatwoot_identifier');
        }

        if (array_key_exists('owner_id', $attributes)) {
            $payload['owner_id'] = $attributes['owner_id'] ?: null;
        }

        if (array_key_exists('profile', $attributes) && is_array($attributes['profile'])) {
            $payload['profile'] = $this->mergeProfile($person->profile, $attributes['profile'], clearEmpty: true);
        }

        $person->fill($payload)->save();

        if (array_key_exists('chatwoot_contact_id', $payload)) {
            $this->syncChatwootIdentity($person, $payload['chatwoot_contact_id']);
        }

        return $person->refresh();
    }

    private function attachChatwoot(Person $person, string $chatwootId): void
    {
        ExternalIdentity::query()->updateOrCreate(
            [
                'provider' => 'chatwoot',
                'external_id' => $chatwootId,
            ],
            ['person_id' => $person->id]
        );
    }

    private function syncChatwootIdentity(Person $person, ?string $chatwootId): void
    {
        if ($chatwootId) {
            $this->attachChatwoot($person, $chatwootId);

            return;
        }

        ExternalIdentity::query()
            ->where('person_id', $person->id)
            ->where('provider', 'chatwoot')
            ->delete();
    }

    private function mergeProfile(?array $current, mixed $incoming, bool $clearEmpty = false): ?array
    {
        if (! is_array($incoming)) {
            return $current;
        }

        $profile = $current ?? [];

        foreach ($incoming as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($this->profileIsEmpty($value)) {
                if ($clearEmpty) {
                    unset($profile[$key]);
                }

                continue;
            }

            if (is_array($value) && isset($profile[$key]) && is_array($profile[$key]) && ! array_is_list($value) && ! array_is_list($profile[$key])) {
                $profile[$key] = $this->mergeProfile($profile[$key], $value, $clearEmpty) ?? [];

                continue;
            }

            $profile[$key] = $value;
        }

        return $profile === [] ? null : $profile;
    }

    private function profileIsEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function hasAny(array $attributes, string ...$keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $attributes)) {
                return true;
            }
        }

        return false;
    }

    private function text(array $attributes, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $attributes) || $attributes[$key] === null) {
                continue;
            }

            $value = trim((string) $attributes[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
