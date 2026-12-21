<?php

namespace App\Livewire\Deals;

use App\Models\Deal;
use App\Models\Person;
use App\Models\Pipeline;
use App\Models\User;
use App\Services\DealService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Pipeline')]
class Kanban extends Component
{
    #[Url]
    public ?int $pipelineId = null;

    public string $vista = 'kanban';

    public string $responsable = '';

    public string $desde = '';

    public string $hasta = '';

    /** @var list<int> */
    public array $expanded = [];

    public function mount(DealService $deals): void
    {
        $this->pipelineId ??= Pipeline::query()->where('is_default', true)->value('id')
            ?? Pipeline::query()->value('id');

        $missing = Person::query()->whereDoesntHave('deals');
        auth()->user()?->limitToOwnedCrm($missing);
        $missing->limit(100)->get()->each(fn (Person $person) => $deals->ensureLeadDeal($person));
    }

    public function setVista(string $vista): void
    {
        $this->vista = in_array($vista, ['kanban', 'lista'], true) ? $vista : 'kanban';
    }

    public function clearFilters(): void
    {
        $this->reset('responsable', 'desde', 'hasta');
    }

    public function toggleStage(int $stageId): void
    {
        if (in_array($stageId, $this->expanded, true)) {
            $this->expanded = array_values(array_filter($this->expanded, fn (int $id) => $id !== $stageId));

            return;
        }

        $this->expanded[] = $stageId;
    }

    public function move(int $dealId, int $stageId, DealService $deals): void
    {
        $deal = Deal::query()->findOrFail($dealId);
        abort_unless(auth()->user()?->canEditDeal($deal), 403);

        if ((int) $deal->stage_id === $stageId) {
            return;
        }

        $deals->changeStage($deal, $stageId);
        $this->dispatch('deal-saved', id: $deal->id);
    }

    #[On('person-saved')]
    #[On('deal-saved')]
    public function refreshBoard(): void
    {
    }

    public function render()
    {
        $pipelines = Pipeline::query()->with('stages')->orderBy('id')->get();
        $pipeline = $pipelines->firstWhere('id', $this->pipelineId) ?? $pipelines->first();

        $dealsQuery = Deal::query()
            ->with(['person.organizations', 'offering', 'owner', 'stage'])
            ->where('pipeline_id', $pipeline?->id)
            ->when($this->responsable !== '', fn ($query) => $query->where('owner_id', $this->responsable))
            ->when($this->desde !== '', fn ($query) => $query->whereDate('updated_at', '>=', $this->desde))
            ->when($this->hasta !== '', fn ($query) => $query->whereDate('updated_at', '<=', $this->hasta))
            ->orderByDesc('updated_at');

        auth()->user()?->limitToOwnedCrm($dealsQuery);

        $all = $dealsQuery->get();
        $grouped = $all->groupBy('stage_id');

        return view('livewire.deals.kanban', [
            'pipelines' => $pipelines,
            'pipeline' => $pipeline,
            'deals' => $grouped,
            'stats' => [
                'total' => $all->count(),
                'proceso' => $all->where('status', 'open')->count(),
                'ganadas' => $all->where('status', 'won')->count(),
                'perdidas' => $all->where('status', 'lost')->count(),
                'valor' => (float) $all->sum('amount'),
            ],
            'owners' => User::query()
                ->whereIn('id', Deal::query()->select('owner_id')->whereNotNull('owner_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }
}
