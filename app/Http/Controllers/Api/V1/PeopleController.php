<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Services\PersonMatcher;
use App\Support\IncomingContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PeopleController extends Controller
{
    public function show(Person $person): JsonResponse
    {
        $person->load(['owner', 'organizations', 'deals.stage', 'deals.offering', 'activities' => fn ($q) => $q->latest()->limit(20)]);

        return response()->json([
            'data' => [
                'id' => $person->id,
                'name' => $person->name,
                'phone_e164' => $person->phone_e164,
                'email' => $person->email,
                'source' => $person->source,
                'owner_id' => $person->owner_id,
                'chatwoot_contact_id' => $person->chatwoot_contact_id,
                'notes' => $person->notes,
                'city' => $person->city,
                'country' => $person->country,
                'profile' => $person->profile,
                'organizations' => $person->organizations,
                'open_deal' => $person->openDeal(),
                'recent_activities' => $person->activities,
            ],
        ]);
    }

    public function store(Request $request, PersonMatcher $matcher): JsonResponse
    {
        $attributes = $this->contactAttributes($request);
        $existing = $matcher->find($attributes);
        $ownerId = array_key_exists('owner_id', $attributes)
            ? ($attributes['owner_id'] !== null ? (int) $attributes['owner_id'] : null)
            : ($existing ? null : $request->user()?->id);
        unset($attributes['owner_id']);

        $person = $matcher->upsert($attributes, $ownerId);

        return response()->json([
            'data' => $person,
            'created' => $person->wasRecentlyCreated,
        ], $person->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, Person $person, PersonMatcher $matcher): JsonResponse
    {
        // Probar APIs dispara la petición dentro de la misma app y, en la segunda
        // llamada, el modelo de la ruta puede llegar vacío.
        if (! $person->exists) {
            $person = Person::query()->findOrFail($request->route('person'));
        }

        $attributes = $this->contactAttributes($request, requireIdentity: false);
        $other = $matcher->conflictingPerson($person, $attributes);

        if ($other && $other->id !== $person->id) {
            return response()->json([
                'message' => 'Ese teléfono, correo o contacto de Chatwoot ya pertenece a otra persona.',
                'person_id' => $other->id,
            ], 409);
        }

        $person = $matcher->updatePerson($person, $attributes);

        return response()->json([
            'data' => $person,
            'created' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function contactAttributes(Request $request, bool $requireIdentity = true): array
    {
        $attributes = IncomingContact::normalize($request->all());

        $validated = validator($attributes, [
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'source' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string'],
            'identifier' => ['nullable', 'string', 'max:255'],
            'chatwoot_contact_id' => ['nullable', 'string', 'max:64'],
            'owner_id' => ['nullable', 'integer'],
            'profile' => ['nullable', 'array'],
        ])->validate();

        $hasIdentity = collect(['name', 'phone', 'email', 'chatwoot_contact_id', 'identifier'])
            ->contains(fn (string $key) => filled($validated[$key] ?? null));

        if ($requireIdentity && ! $hasIdentity) {
            throw ValidationException::withMessages([
                'contact' => 'Indica nombre, teléfono, correo o el id de Chatwoot.',
            ]);
        }

        if (! $requireIdentity && $validated === []) {
            throw ValidationException::withMessages([
                'contact' => 'No hay datos para actualizar.',
            ]);
        }

        return $validated;
    }
}
