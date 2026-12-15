<?php

namespace App\Livewire\People;

use App\Models\Person;
use App\Services\PersonMatcher;
use App\Support\IncomingContact;

trait EditsPersonInline
{
    public bool $editingPerson = false;

    public ?int $editingPersonId = null;

    public string $editName = '';

    public string $editPhone = '';

    public string $editEmail = '';

    public string $editSource = 'manual';

    public ?int $editOwnerId = null;

    public string $editChatwoot = '';

    public string $editChannel = '';

    public string $editInbox = '';

    public string $editCity = '';

    public string $editCountry = '';

    public string $editCompany = '';

    public string $editContactType = '';

    public string $editLabels = '';

    public string $editNotes = '';

    public function startPersonEdit(int $personId): void
    {
        $person = Person::query()->findOrFail($personId);
        abort_unless(auth()->user()?->canEditPerson($person), 403);

        $profile = $person->profile ?? [];
        $this->editingPerson = true;
        $this->editingPersonId = $person->id;
        $this->editName = $person->name;
        $this->editPhone = $person->phone_raw ?: ($person->phone_e164 ?? '');
        $this->editEmail = $person->email ?? '';
        $this->editSource = $person->source ?: 'manual';
        $this->editOwnerId = $person->owner_id;
        $this->editChatwoot = $person->chatwoot_contact_id ?? '';
        $this->editChannel = (string) ($profile['channel'] ?? '');
        $this->editInbox = (string) ($profile['inbox_name'] ?? '');
        $this->editCity = (string) ($profile['city'] ?? '');
        $this->editCountry = (string) ($profile['country'] ?? '');
        $this->editCompany = (string) ($profile['company_name'] ?? '');
        $this->editContactType = (string) ($profile['contact_type'] ?? '');
        $this->editLabels = implode(', ', $person->labels());
        $this->editNotes = $person->notes ?? '';
        $this->resetErrorBag();
    }

    public function cancelPersonEdit(): void
    {
        $this->editingPerson = false;
        $this->editingPersonId = null;
        $this->resetErrorBag();
    }

    public function savePersonEdit(): void
    {
        $person = Person::query()->findOrFail($this->editingPersonId);
        abort_unless(auth()->user()?->canEditPerson($person), 403);

        if (! auth()->user()?->canEditAnyCrm()) {
            $this->editOwnerId = $person->owner_id;
        }

        $data = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editPhone' => ['nullable', 'string', 'max:40'],
            'editEmail' => ['nullable', 'email', 'max:255'],
            'editSource' => ['required', 'string', 'max:80'],
            'editOwnerId' => ['nullable', 'integer'],
            'editChatwoot' => ['nullable', 'string', 'max:64'],
            'editChannel' => ['nullable', 'string', 'max:80'],
            'editInbox' => ['nullable', 'string', 'max:120'],
            'editCity' => ['nullable', 'string', 'max:120'],
            'editCountry' => ['nullable', 'string', 'max:120'],
            'editCompany' => ['nullable', 'string', 'max:255'],
            'editContactType' => ['nullable', 'string', 'max:40'],
            'editLabels' => ['nullable', 'string', 'max:500'],
            'editNotes' => ['nullable', 'string'],
        ]);

        $attributes = [
            'name' => $data['editName'],
            'phone' => $data['editPhone'] ?? null,
            'email' => $data['editEmail'] ?? null,
            'source' => $data['editSource'],
            'owner_id' => $data['editOwnerId'] ?? null,
            'chatwoot_contact_id' => $data['editChatwoot'] ?? null,
            'notes' => $data['editNotes'] ?? null,
            'profile' => IncomingContact::editableProfile([
                'channel' => $data['editChannel'] ?? null,
                'inbox_name' => $data['editInbox'] ?? null,
                'city' => $data['editCity'] ?? null,
                'country' => $data['editCountry'] ?? null,
                'company_name' => $data['editCompany'] ?? null,
                'contact_type' => $data['editContactType'] ?? null,
                'labels' => $data['editLabels'] ?? null,
            ], keepEmpty: true),
        ];

        $matcher = app(PersonMatcher::class);
        $other = $matcher->conflictingPerson($person, $attributes);
        if ($other && $other->id !== $person->id) {
            $this->addError('editPhone', 'Ese teléfono, correo o contacto de Chatwoot ya pertenece a otra persona.');

            return;
        }

        $saved = $matcher->updatePerson($person, $attributes);
        $this->afterPersonSaved($saved);
        $this->cancelPersonEdit();
        session()->flash('status', 'Persona actualizada.');
    }

    public function isEditingPerson(Person $person): bool
    {
        return $this->editingPerson && $this->editingPersonId === $person->id;
    }

    protected function afterPersonSaved(Person $person): void
    {
    }
}
