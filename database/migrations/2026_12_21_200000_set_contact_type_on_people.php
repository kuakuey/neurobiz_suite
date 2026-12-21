<?php

use App\Models\Person;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Cada contacto queda con un tipo: Lead, En seguimiento, Prospecto o Cliente.
     * Los que ya existían reciben el tipo que corresponde a su oportunidad.
     */
    public function up(): void
    {
        Person::query()->each(function (Person $person) {
            $profile = $person->profile ?? [];
            $stored = Person::normalizeContactType($profile['contact_type'] ?? null);
            $derived = $person->derivedContactType();
            $order = array_keys(Person::CONTACT_TYPES);

            $type = $stored ?? 'lead';
            if ($derived !== null && array_search($derived, $order, true) > array_search($type, $order, true)) {
                $type = $derived;
            }

            $profile['contact_type'] = $type;
            $person->forceFill(['profile' => $profile])->saveQuietly();
        });
    }

    public function down(): void
    {
        // El tipo se queda guardado; no hay nada que deshacer.
    }
};
