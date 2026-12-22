<?php

namespace App\Livewire\People;

use App\Models\Activity;
use App\Models\Meeting;
use App\Models\Person;
use App\Models\Offering;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Ficha de persona')]
class Show extends Component
{
    use EditsPersonInline {
        startPersonEdit as startPersonEditFields;
    }

    public Person $person;

    public ?string $assigneeId = null;

    public ?string $assignError = null;

    #[Url]
    public string $tab = 'historial';

    public string $historyRange = '6m';

    public ?string $crmModal = null;

    public string $activityTitle = '';

    public string $activityType = 'note';

    public ?string $activityDue = null;

    public string $dealTitle = '';

    public ?string $dealAmount = null;

    public ?int $dealPipelineId = null;

    public ?int $dealStageId = null;

    public ?int $dealOfferingId = null;

    public function mount(Person $person): void
    {
        abort_unless(auth()->user()?->canViewPerson($person), 403);
        $this->person = $person;
        $this->tab = $this->normalizeTab($this->tab);
        $this->reload();
    }

    public function updatedTab(string $tab): void
    {
        $this->tab = $this->normalizeTab($tab);
    }

    public function startPersonEdit(int $personId): void
    {
        $this->startPersonEditFields($personId);
        $this->tab = 'informacion';
    }

    public function openActivityModal(): void
    {
        abort_unless(auth()->user()?->canEditPerson($this->person), 403);

        $this->activityType = 'note';
        $this->activityTitle = '';
        $this->activityDue = null;
        $this->crmModal = 'activity';
        $this->resetErrorBag();
    }

    public function openDealModal(): void
    {
        abort_unless(auth()->user()?->canEditPerson($this->person), 403);

        $this->dealTitle = 'Oportunidad · '.$this->person->name;
        $this->dealAmount = null;
        $this->dealOfferingId = null;
        $this->dealPipelineId = Pipeline::query()->where('is_default', true)->value('id')
            ?? Pipeline::query()->value('id');
        $this->updatedDealPipelineId($this->dealPipelineId);
        $this->crmModal = 'deal';
        $this->resetErrorBag();
    }

    public function updatedDealPipelineId($value): void
    {
        $pipeline = Pipeline::query()->with('stages')->find($value);
        $this->dealStageId = $pipeline?->firstStage()?->id;
    }

    public function updatedDealOfferingId($value): void
    {
        $offering = Offering::query()->find($value);
        if ($offering && ($this->dealAmount === null || $this->dealAmount === '')) {
            $this->dealAmount = $offering->default_amount !== null ? (string) $offering->default_amount : null;
        }
    }

    public function closeCrmModal(): void
    {
        $this->crmModal = null;
        $this->resetErrorBag();
    }

    public function saveActivity(): void
    {
        abort_unless(auth()->user()?->canEditPerson($this->person), 403);

        $data = $this->validate([
            'activityTitle' => ['required', 'string', 'max:255'],
            'activityType' => ['required', 'in:task,call,whatsapp,meeting,note'],
            'activityDue' => ['nullable', 'date'],
        ], [
            'activityTitle.required' => 'Escribe una descripción.',
        ]);

        Activity::query()->create([
            'person_id' => $this->person->id,
            'deal_id' => $this->person->openDeal()?->id,
            'user_id' => auth()->id(),
            'type' => $data['activityType'],
            'title' => $data['activityTitle'],
            'due_at' => $data['activityDue'] ?? null,
            'is_done' => $data['activityType'] === 'note',
            'done_at' => $data['activityType'] === 'note' ? now() : null,
        ]);

        $this->tab = 'historial';
        $this->closeCrmModal();
        $this->reload();
        $this->dispatch('toast', message: 'Actividad agregada al historial.');
    }

    public function saveDeal(DealService $deals): void
    {
        abort_unless(auth()->user()?->canEditPerson($this->person), 403);

        $data = $this->validate([
            'dealTitle' => ['required', 'string', 'max:255'],
            'dealAmount' => ['required', 'numeric', 'min:0'],
            'dealOfferingId' => ['nullable', 'integer', 'exists:offerings,id'],
            'dealPipelineId' => ['required', 'integer', 'exists:pipelines,id'],
            'dealStageId' => ['required', 'integer', 'exists:stages,id'],
        ], [
            'dealTitle.required' => 'Escribe el título de la oportunidad.',
            'dealAmount.required' => 'Escribe el valor de la oportunidad.',
            'dealAmount.numeric' => 'El valor debe ser un número.',
            'dealAmount.min' => 'El valor no puede ser negativo.',
            'dealPipelineId.required' => 'Elige un pipeline.',
            'dealStageId.required' => 'Elige una etapa.',
        ]);

        $deals->create([
            'person_id' => $this->person->id,
            'pipeline_id' => $data['dealPipelineId'],
            'stage_id' => $data['dealStageId'],
            'offering_id' => $data['dealOfferingId'] ?: null,
            'owner_id' => auth()->id(),
            'title' => $data['dealTitle'],
            'amount' => $data['dealAmount'],
            'source' => 'manual',
        ]);

        $this->tab = 'pipeline';
        $this->closeCrmModal();
        $this->reload();
        $this->dispatch('deal-saved');
        $this->dispatch('toast', message: 'Oportunidad creada en el pipeline.');
    }

    public function deletePerson(): void
    {
        abort_unless(auth()->user()?->canEditPerson($this->person), 403);

        $name = $this->person->name;
        $this->person->deleteWithRelations();
        session()->flash('status', 'Se eliminó '.$name.'.');

        $this->redirect(route('contactos.index'), navigate: true);
    }

    public function assignOwner(): void
    {
        abort_unless(auth()->user()?->canViewUnassignedLeads(), 403);

        $this->assignError = null;
        if (! $this->assigneeId || ! User::query()->whereKey($this->assigneeId)->exists()) {
            $this->assignError = 'Elige un gestor.';

            return;
        }

        $this->person->owner_id = (int) $this->assigneeId;
        $this->person->save();
        $this->reload();
        $this->dispatch('toast', message: 'Gestor asignado.');
    }

    public function render()
    {
        $canAssign = (bool) auth()->user()?->canViewUnassignedLeads();

        $deals = $this->person->deals->sortByDesc('updated_at')->values();
        $openDeals = $deals->where('status', 'open')->values();
        $pipelines = $this->crmModal === 'deal'
            ? Pipeline::query()->with('stages')->orderBy('id')->get()
            : collect();

        return view('livewire.people.show', [
            'canAssign' => $canAssign,
            'users' => $canAssign ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'editors' => auth()->user()?->canEditAnyCrm()
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'whatsappConversation' => WhatsappConversation::query()
                ->where('person_id', $this->person->id)
                ->latest('last_message_at')
                ->first(),
            'timeline' => $this->timeline(),
            'activityCount' => $this->person->activities->count() + $this->person->meetings->count(),
            'dealCount' => $deals->count(),
            'openDealCount' => $openDeals->count(),
            'featuredDeal' => $openDeals->first() ?? $deals->first(),
            'pipelines' => $pipelines,
            'dealStages' => $pipelines->firstWhere('id', $this->dealPipelineId)?->stages ?? collect(),
            'offerings' => $this->crmModal === 'deal'
                ? Offering::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'knownLabels' => $this->editingPerson ? Person::knownLabels() : [],
        ]);
    }

    protected function afterPersonSaved(Person $person): void
    {
        $this->person = $person;
        $this->reload();
        $this->dispatch('toast', message: 'Se guardó '.$person->name.'.');
    }

    /**
     * @return Collection<int, array{at: ?CarbonInterface, title: string, body: ?string, badge: string, tone: string, href: ?string}>
     */
    private function timeline(): Collection
    {
        $since = match ($this->historyRange) {
            '30d' => now()->subDays(30),
            '6m' => now()->subMonths(6),
            default => null,
        };

        $items = $this->person->activities->map(function (Activity $activity) {
            $type = mb_strtolower((string) $activity->type);

            return [
                'at' => $activity->created_at,
                'title' => $activity->title ?: 'Actividad',
                'body' => $activity->body,
                'badge' => match ($type) {
                    'whatsapp' => 'WhatsApp',
                    'call' => 'Llamada',
                    'meeting' => 'Reunión',
                    'note' => 'Nota',
                    'task' => 'Tarea',
                    'pipeline' => 'Pipeline',
                    default => $activity->channel?->name ?: ($activity->type ?: 'Actividad'),
                },
                'tone' => match ($type) {
                    'whatsapp' => 'whatsapp',
                    'call' => 'call',
                    'meeting' => 'meeting',
                    'note' => 'note',
                    'pipeline' => 'pipeline',
                    default => 'task',
                },
                'href' => $activity->deal_id
                    ? route('contactos.show', ['person' => $this->person, 'tab' => 'pipeline'])
                    : null,
            ];
        });

        $items = $items->concat($this->person->meetings->map(function (Meeting $meeting) {
            $href = $meeting->user_id === auth()->id()
                ? route('agenda.meetings.show', $meeting)
                : null;

            return [
                'at' => $meeting->starts_at ?? $meeting->created_at,
                'title' => $meeting->title ?: 'Reunión',
                'body' => 'Reunión '.$meeting->status->label().'.',
                'badge' => 'Reunión',
                'tone' => 'meeting',
                'href' => $href,
            ];
        }));

        $items->push([
            'at' => $this->person->created_at,
            'title' => 'Cliente registrado',
            'body' => 'Se creó el contacto en el CRM.',
            'badge' => 'Sistema',
            'tone' => 'system',
            'href' => null,
        ]);

        return $items
            ->filter(fn (array $item) => $item['at'] instanceof CarbonInterface)
            ->when($since, fn (Collection $rows) => $rows->filter(
                fn (array $item) => $item['at']->greaterThanOrEqualTo($since)
            ))
            ->sortByDesc(fn (array $item) => $item['at']->getTimestamp())
            ->values();
    }

    private function normalizeTab(string $tab): string
    {
        return in_array($tab, ['historial', 'pipeline', 'notas', 'documentos', 'informacion'], true)
            ? $tab
            : 'historial';
    }

    private function reload(): void
    {
        $this->person->refresh()->load([
            'owner',
            'leadSource',
            'organizations',
            'deals.stage',
            'deals.offering',
            'activities.user',
            'activities.channel',
            'meetings.organizer',
        ]);
    }
}
