<?php

namespace App\Livewire\People;

use App\Models\Organization;
use App\Models\Person;
use App\Models\User;
use App\Services\PersonMatcher;
use App\Support\IncomingContact;
use Livewire\Attributes\On;
use Livewire\Component;

class PersonModal extends Component
{
    public bool $open = false;

    public string $name = '';

    public string $phone_raw = '';

    public string $email = '';

    public string $source = 'manual';

    public ?int $owner_id = null;

    public ?int $organization_id = null;

    public string $org_role = 'decisor';

    public string $notes = '';

    public string $chatwoot_contact_id = '';

    public string $channel = '';

    public string $inbox_name = '';

    public string $city = '';

    public string $country = '';

    public string $company_name = '';

    public string $contact_type = '';

    public string $labels = '';

    #[On('open-person')]
    public function open(): void
    {
        $this->reset('name', 'phone_raw', 'email', 'organization_id', 'notes', 'chatwoot_contact_id', 'channel', 'inbox_name', 'city', 'country', 'company_name', 'contact_type', 'labels');
        $this->source = 'manual';
        $this->org_role = 'decisor';
        $this->owner_id = auth()->id();
        $this->resetErrorBag();
        $this->open = true;
    }

    public function cancel(): void
    {
        $this->open = false;
        $this->resetErrorBag();
    }

    public function save(): void
    {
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
        ], [], [
            'name' => 'nombre',
            'phone_raw' => 'teléfono',
            'email' => 'correo',
            'chatwoot_contact_id' => 'ID Chatwoot',
        ]);

        $person = app(PersonMatcher::class)->upsert([
            'name' => $data['name'],
            'phone' => $data['phone_raw'] ?? null,
            'email' => $data['email'] ?? null,
            'source' => $data['source'],
            'notes' => $data['notes'] ?? null,
            'chatwoot_contact_id' => $data['chatwoot_contact_id'] ?? null,
            'profile' => IncomingContact::editableProfile($data),
        ], $data['owner_id'] ?? null);

        $created = $person->wasRecentlyCreated;

        if ($this->organization_id) {
            $person->organizations()->syncWithoutDetaching([
                $this->organization_id => ['role' => $this->org_role],
            ]);
        }

        $this->open = false;
        session()->flash('status', $created ? 'Persona guardada.' : 'Persona actualizada.');
        $this->dispatch('person-saved', id: $person->id);
    }

    public function render()
    {
        return view('livewire.people.person-modal', [
            'users' => $this->open ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'organizations' => $this->open ? Organization::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
