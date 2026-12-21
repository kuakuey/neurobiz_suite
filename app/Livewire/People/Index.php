<?php

namespace App\Livewire\People;

use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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
    use WithPagination;
    use WithoutUrlPagination;

    public string $q = '';

    public string $filtro = '';

    public string $etiqueta = '';

    public string $canal = '';

    public string $vista = 'grid';

    public function mount(): void
    {
        $this->guardFilter();
    }

    public function updatingQ(): void
    {
        $this->resetPage();
    }

    public function updatingFiltro(): void
    {
        $this->resetPage();
    }

    public function updatingEtiqueta(): void
    {
        $this->resetPage();
    }

    public function updatingCanal(): void
    {
        $this->resetPage();
    }

    public function setVista(string $vista): void
    {
        $this->vista = in_array($vista, ['grid', 'list'], true) ? $vista : 'grid';
    }

    #[On('person-saved')]
    public function onPersonSaved(int $id): void
    {
        $this->q = '';
        $this->filtro = '';
        $this->etiqueta = '';
        $this->canal = '';
        $this->resetPage();
    }

    public function render()
    {
        $this->guardFilter();

        $user = auth()->user();
        $canViewUnassigned = (bool) $user?->canViewUnassignedLeads();
        $visible = $this->visiblePeople($user);

        $people = (clone $visible)
            ->with([
                'deals' => fn ($query) => $query->with(['stage'])->latest('updated_at'),
                'whatsappConversations' => fn ($query) => $query->latest('last_message_at'),
            ])
            ->withExists([
                'activities as has_open_whatsapp' => fn ($query) => $query
                    ->where('is_done', false)
                    ->whereHas('channel', fn ($channel) => $channel->where('name', 'WhatsApp')),
            ])
            ->when($this->filtro === 'sin-asignar', fn ($query) => $query->whereNull('owner_id'))
            ->when($this->filtro === 'clientes', fn ($query) => $query->where(function (Builder $inner) {
                $inner->whereHas('deals', fn ($deals) => $deals->where('status', 'won'))
                    ->orWhere('profile->contact_type', 'customer');
            }))
            ->when($this->filtro === 'seguimiento', fn ($query) => $query->whereHas('deals', fn ($deals) => $deals->where('status', 'open')))
            ->when($this->filtro === 'leads', fn ($query) => $query
                ->whereDoesntHave('deals', fn ($deals) => $deals->whereIn('status', ['won', 'open'])))
            ->when($this->etiqueta !== '', fn ($query) => $query->whereJsonContains('profile->labels', $this->etiqueta))
            ->when($this->canal !== '', function ($query) {
                $variants = array_values(array_unique([
                    $this->canal,
                    mb_strtolower($this->canal),
                    ucfirst(mb_strtolower($this->canal)),
                ]));
                $query->where(function (Builder $inner) use ($variants) {
                    $inner->whereIn('source', $variants);
                    foreach ($variants as $variant) {
                        $inner->orWhere('profile->channel', $variant);
                    }
                });
            })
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
            ->latest()
            ->paginate(8);

        $profiles = (clone $visible)->pluck('profile');

        return view('livewire.people.index', [
            'people' => $people,
            'canViewUnassigned' => $canViewUnassigned,
            'stats' => [
                'total' => (clone $visible)->count(),
                'clientes' => (clone $visible)->where(function (Builder $query) {
                    $query->whereHas('deals', fn ($deals) => $deals->where('status', 'won'))
                        ->orWhere('profile->contact_type', 'customer');
                })->count(),
                'seguimiento' => (clone $visible)->whereHas('deals', fn ($deals) => $deals->where('status', 'open'))->count(),
                'leads' => (clone $visible)->whereDoesntHave('deals', fn ($deals) => $deals->whereIn('status', ['won', 'open']))->count(),
            ],
            'etiquetas' => $profiles
                ->flatMap(fn ($profile) => is_array($profile) && is_array($profile['labels'] ?? null) ? $profile['labels'] : [])
                ->filter(fn ($label) => is_string($label) && $label !== '')
                ->unique()
                ->sort()
                ->values(),
            'canales' => (clone $visible)->pluck('source')
                ->merge($profiles->map(fn ($profile) => is_array($profile) ? ($profile['channel'] ?? null) : null))
                ->filter(fn ($channel) => is_string($channel) && $channel !== '')
                ->map(fn ($channel) => mb_strtolower($channel))
                ->unique()
                ->sort()
                ->values(),
        ]);
    }

    private function visiblePeople(?User $user): Builder
    {
        $query = Person::query();
        $user?->limitToOwnedCrm($query);

        return $query;
    }

    private function guardFilter(): void
    {
        $allowed = ['', 'clientes', 'seguimiento', 'leads', 'sin-asignar'];
        if (! in_array($this->filtro, $allowed, true)) {
            $this->filtro = '';
        }

        if ($this->filtro === 'sin-asignar' && ! auth()->user()?->canViewUnassignedLeads()) {
            abort(403, 'No tienes permiso para ver leads sin asignar.');
        }

        if (! in_array($this->vista, ['grid', 'list'], true)) {
            $this->vista = 'grid';
        }
    }
}
