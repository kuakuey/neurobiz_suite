<?php

namespace App\Support;

use App\Models\Person;

/**
 * Normaliza un contacto que llega del formulario o de la API.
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

        return self::flat($input);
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
            'contact_type' => Person::normalizeContactType($input['contact_type'] ?? null),
            'labels' => is_array($labels) && $labels !== [] ? array_values($labels) : null,
        ];

        if ($keepEmpty) {
            return $profile;
        }

        return array_filter($profile, fn (mixed $value) => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function flat(array $input): array
    {
        $phone = $input['phone'] ?? $input['phone_raw'] ?? $input['phone_e164'] ?? null;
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
            'owner_id' => $input['owner_id'] ?? null,
            'profile' => $profile === [] ? null : $profile,
        ], fn (mixed $value) => $value !== null && $value !== '');
    }

    private static function countryFromPhone(mixed $phone): ?string
    {
        $e164 = PhoneNormalizer::toE164(is_string($phone) ? $phone : null);

        if ($e164 !== null && str_starts_with($e164, '+593')) {
            return 'Ecuador';
        }

        return null;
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
