<?php

namespace App\Livewire\People;

use App\Models\Person;
use App\Models\User;
use Carbon\CarbonInterface;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Contactos')]
class Index extends Component
{
    use EditsPersonInline;
    use WithPagination;
    use WithoutUrlPagination;

    public string $q = '';

    public string $filtro = '';

    public ?int $selected = null;

    public array $assignee = [];

    public ?string $assignError = null;

    public function mount(): void
    {
        $this->guardFilter();
    }

    public function updatingQ(): void
    {
        $this->resetPage();
        $this->selected = null;
        $this->cancelPersonEdit();
    }

    public function updatingFiltro(): void
    {
        $this->resetPage();
        $this->selected = null;
        $this->cancelPersonEdit();
    }

    public function selectPerson(int $personId): void
    {
        if ($this->editingPersonId !== null && $this->editingPersonId !== $personId) {
            $this->cancelPersonEdit();
        }

        $this->selected = $personId;
    }

    #[On('person-saved')]
    public function onPersonSaved(int $id): void
    {
        $this->q = '';
        $this->filtro = '';
        $this->selected = $id;
        $this->resetPage();
    }

    public function assignOwner(int $personId): void
    {
        abort_unless(auth()->user()?->canViewUnassignedLeads(), 403);

        $this->assignError = null;
        $userId = $this->assignee[$personId] ?? null;
        if (! $userId || ! User::query()->whereKey($userId)->exists()) {
            $this->assignError = 'Elige un gestor.';

            return;
        }

        $person = Person::query()->findOrFail($personId);
        $person->owner_id = (int) $userId;
        $person->save();
        unset($this->assignee[$personId]);
        session()->flash('status', 'Gestor asignado.');
    }

    public function formatHistoryAt(?CarbonInterface $date): string
    {
        if (! $date) {
            return '';
        }

        $local = $date->locale('es');

        if ($local->isToday()) {
            return 'Hoy, '.$local->format('H:i');
        }

        if ($local->isYesterday()) {
            return 'Ayer, '.$local->format('H:i');
        }

        if ($local->greaterThanOrEqualTo(now()->subDays(6)->startOfDay())) {
            return ucfirst($local->translatedFormat('l'));
        }

        return $local->translatedFormat('j \\d\\e F');
    }

    public function render()
    {
        $this->guardFilter();

        $canViewUnassigned = (bool) auth()->user()?->canViewUnassignedLeads();

        $user = auth()->user();
        $peopleQuery = Person::query()
            ->with([
                'owner',
                'leadSource',
                'organizations',
                'deals' => fn ($query) => $query->with(['stage', 'owner'])->latest('updated_at'),
            ])
            ->withExists([
                'activities as has_open_whatsapp' => fn ($query) => $query
                    ->where('is_done', false)
                    ->whereHas('channel', fn ($channel) => $channel->where('name', 'WhatsApp')),
            ])
            ->when($this->filtro === 'sin-asignar', fn ($query) => $query->whereNull('owner_id'))
            ->when($this->filtro === 'clientes', fn ($query) => $query->whereHas('deals', fn ($deals) => $deals->where('status', 'won')))
            ->when($this->filtro === 'seguimiento', fn ($query) => $query->whereHas('deals', fn ($deals) => $deals->where('status', 'open')))
            ->when($this->q, function ($query) {
                $term = '%'.$this->q.'%';
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone_e164', 'like', $term)
                        ->orWhere('phone_raw', 'like', $term)
                        ->orWhere('phone_normalized', 'like', $term)
                        ->orWhereHas('organizations', fn ($org) => $org->where('name', 'like', $term));
                });
            })
            ->latest();

        $user?->limitToOwnedCrm($peopleQuery);
        $people = $peopleQuery->paginate(12);

        $selectedPerson = null;
        if ($this->selected) {
            $selectedPerson = $people->firstWhere('id', $this->selected);
            if (! $selectedPerson) {
                $selectedQuery = Person::query()
                    ->with([
                        'owner',
                        'leadSource',
                        'organizations',
                        'deals' => fn ($query) => $query->with(['stage', 'owner'])->latest('updated_at'),
                        'activities' => fn ($query) => $query->with(['user', 'channel'])->latest()->limit(20),
                    ])
                    ->withExists([
                        'activities as has_open_whatsapp' => fn ($query) => $query
                            ->where('is_done', false)
                            ->whereHas('channel', fn ($channel) => $channel->where('name', 'WhatsApp')),
                    ])
                    ->whereKey($this->selected);
                $user?->limitToOwnedCrm($selectedQuery);
                $selectedPerson = $selectedQuery->first();
            }
        }

        if ($selectedPerson && $user && ! $user->canViewPerson($selectedPerson)) {
            $selectedPerson = null;
            $this->selected = null;
        }

        if (! $selectedPerson && $people->isNotEmpty()) {
            $selectedPerson = $people->first();
        }

        if ($selectedPerson && ! $selectedPerson->relationLoaded('activities')) {
            $selectedPerson->load([
                'activities' => fn ($query) => $query->with(['user', 'channel'])->latest()->limit(20),
            ]);
        }

        return view('livewire.people.index', [
            'people' => $people,
            'selectedPerson' => $selectedPerson,
            'canViewUnassigned' => $canViewUnassigned,
            'users' => $canViewUnassigned
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'editors' => auth()->user()?->canEditAnyCrm()
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    private function guardFilter(): void
    {
        $allowed = ['', 'clientes', 'seguimiento', 'sin-asignar'];
        if (! in_array($this->filtro, $allowed, true)) {
            $this->filtro = '';
        }

        if ($this->filtro === 'sin-asignar' && ! auth()->user()?->canViewUnassignedLeads()) {
            abort(403, 'No tienes permiso para ver leads sin asignar.');
        }
    }
}
