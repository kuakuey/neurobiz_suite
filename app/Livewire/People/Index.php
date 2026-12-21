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
    #[On('deal-saved')]
    public function onPersonSaved(?int $id = null): void
    {
        $this->clearFilters();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'filtro', 'etiqueta', 'canal');
        $this->resetPage();
    }

    public function render()
    {
        $this->guardFilter();

        $visible = $this->visiblePeople(auth()->user());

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
            ->when(isset(self::TYPE_FILTERS[$this->filtro]), fn ($query) => $this->ofType($query, self::TYPE_FILTERS[$this->filtro]))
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
            'stats' => [
                'total' => (clone $visible)->count(),
                'leads' => $this->ofType(clone $visible, 'lead')->count(),
                'seguimiento' => $this->ofType(clone $visible, 'seguimiento')->count(),
                'prospectos' => $this->ofType(clone $visible, 'prospecto')->count(),
                'clientes' => $this->ofType(clone $visible, 'cliente')->count(),
            ],
            'etiquetas' => Person::knownLabels(clone $visible),
            'canales' => (clone $visible)->pluck('source')
                ->merge($profiles->map(fn ($profile) => is_array($profile) ? ($profile['channel'] ?? null) : null))
                ->filter(fn ($channel) => is_string($channel) && $channel !== '')
                ->map(fn ($channel) => mb_strtolower($channel))
                ->unique()
                ->sort()
                ->values(),
        ]);
    }

    private const TYPE_FILTERS = [
        'leads' => 'lead',
        'seguimiento' => 'seguimiento',
        'prospectos' => 'prospecto',
        'clientes' => 'cliente',
    ];

    private function ofType(Builder $query, string $type): Builder
    {
        $query->where(function (Builder $inner) use ($type) {
            $inner->where('profile->contact_type', $type);
            if ($type === 'cliente') {
                $inner->orWhere('profile->contact_type', 'customer');
            }
            if ($type === 'lead') {
                $inner->orWhereNull('profile->contact_type');
            }
        });

        return $query;
    }

    private function visiblePeople(?User $user): Builder
    {
        $query = Person::query();
        $user?->limitToOwnedCrm($query);

        return $query;
    }

    private function guardFilter(): void
    {
        $allowed = ['', 'leads', 'seguimiento', 'prospectos', 'clientes'];
        if (! in_array($this->filtro, $allowed, true)) {
            $this->filtro = '';
        }

        if (! in_array($this->vista, ['grid', 'list'], true)) {
            $this->vista = 'grid';
        }
    }
}
