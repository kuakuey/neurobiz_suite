<?php

namespace App\Livewire\People;

use App\Models\Organization;
use App\Models\Person;
use App\Models\User;
use App\Services\PersonMatcher;
use App\Support\IncomingContact;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
class Form extends Component
{
    public ?int $personId = null;

    public string $name = '';

    public string $phone_raw = '';

    public string $email = '';

    public string $source = 'manual';

    public ?int $owner_id = null;

    public string $notes = '';

    public ?int $organization_id = null;

    public string $org_role = 'decisor';

    public string $chatwoot_contact_id = '';

    public string $channel = '';

    public string $inbox_name = '';

    public string $city = '';

    public string $country = '';

    public string $company_name = '';

    public string $contact_type = '';

    public string $labels = '';

    public function mount(?Person $person = null): void
    {
        $this->owner_id = auth()->id();

        if ($person?->exists) {
            abort_unless(auth()->user()?->canEditPerson($person), 403);
            $this->personId = $person->id;
            $this->name = $person->name;
            $this->phone_raw = $person->phone_raw ?: ($person->phone_e164 ?? '');
            $this->email = $person->email ?? '';
            $this->source = $person->source;
            $this->owner_id = $person->owner_id;
            $this->notes = $person->notes ?? '';
            $this->chatwoot_contact_id = $person->chatwoot_contact_id ?? '';
            $profile = $person->profile ?? [];
            $this->channel = (string) ($profile['channel'] ?? '');
            $this->inbox_name = (string) ($profile['inbox_name'] ?? '');
            $this->city = (string) ($profile['city'] ?? '');
            $this->country = (string) ($profile['country'] ?? '');
            $this->company_name = (string) ($profile['company_name'] ?? '');
            $this->contact_type = (string) ($profile['contact_type'] ?? '');
            $this->labels = implode(', ', $person->labels());
            $org = $person->organizations()->first();
            $this->organization_id = $org?->id;
            $this->org_role = $org?->pivot->role ?? 'decisor';
        }
    }

    public function save()
    {
        if ($this->personId) {
            $existing = Person::query()->findOrFail($this->personId);
            abort_unless(auth()->user()?->canEditPerson($existing), 403);
        }

        if (! auth()->user()?->canEditAnyCrm()) {
            $this->owner_id = auth()->id();
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone_raw' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'source' => ['required', 'string'],
            'owner_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string'],
            'chatwoot_contact_id' => ['nullable', 'string', 'max:64'],
            'channel' => ['nullable', 'string', 'max:80'],
            'inbox_name' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'contact_type' => ['nullable', 'string', 'max:40'],
            'labels' => ['nullable', 'string', 'max:500'],
        ]);

        $matcher = app(PersonMatcher::class);
        $attributes = [
            'name' => $data['name'],
            'phone' => $data['phone_raw'] ?? null,
            'email' => $data['email'] ?? null,
            'source' => $data['source'],
            'notes' => $data['notes'] ?? null,
            'owner_id' => $data['owner_id'] ?? null,
            'chatwoot_contact_id' => $data['chatwoot_contact_id'] ?? null,
            'profile' => IncomingContact::editableProfile($data, keepEmpty: (bool) $this->personId),
        ];

        if ($this->personId) {
            $other = $matcher->conflictingPerson($existing, $attributes);
            if ($other && $other->id !== $existing->id) {
                $this->addError('phone_raw', 'Ese teléfono, correo o contacto de Chatwoot ya pertenece a otra persona.');

                return;
            }

            $person = $matcher->updatePerson($existing, $attributes);
            $created = false;
        } else {
            unset($attributes['owner_id']);
            $person = $matcher->upsert($attributes, $data['owner_id'] ?? null);
            $created = $person->wasRecentlyCreated;
        }

        if ($this->organization_id) {
            $person->organizations()->syncWithoutDetaching([
                $this->organization_id => ['role' => $this->org_role],
            ]);
        }

        session()->flash('status', $created ? 'Persona guardada.' : 'Persona actualizada.');

        return $this->redirect(route('people.show', $person), navigate: true);
    }

    public function render()
    {
        return view('livewire.people.form', [
            'users' => User::query()->orderBy('name')->get(),
            'organizations' => Organization::query()->orderBy('name')->get(),
        ])->title($this->personId ? 'Editar persona' : 'Nueva persona');
    }
}
