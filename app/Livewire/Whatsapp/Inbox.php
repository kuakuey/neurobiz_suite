<?php

namespace App\Livewire\Whatsapp;

use App\Models\Activity;
use App\Models\Offering;
use App\Models\Person;
use App\Models\Pipeline;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\DealService;
use App\Services\PersonMatcher;
use App\Services\Whatsapp\WhatsappAutomation;
use App\Services\Whatsapp\WhatsappDemo;
use App\Services\Whatsapp\WhatsappInboxService;
use App\Support\IncomingContact;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('WhatsApp')]
class Inbox extends Component
{
    public ?int $selected = null;

    public ?int $accountId = null;

    public string $draft = '';

    public string $search = '';

    public ?string $crmModal = null;

    public string $crmTab = 'historial';

    public string $activityTitle = '';

    public string $activityType = 'note';

    public ?string $activityDue = null;

    public string $dealTitle = '';

    public ?string $dealAmount = null;

    public ?int $dealPipelineId = null;

    public ?int $dealStageId = null;

    public ?int $dealOfferingId = null;

    public string $contactName = '';

    public string $contactPhone = '';

    public string $contactEmail = '';

    public string $contactChannel = '';

    public string $contactInbox = '';

    public string $contactCity = '';

    public string $contactCountry = '';

    public string $contactCompany = '';

    public string $contactType = 'lead';

    public string $contactLabels = '';

    public string $contactNotes = '';

    public bool $contactExists = false;

    public function mount(): void
    {
        $requested = request()->integer('conversacion');
        if ($requested > 0 && $this->findVisible($requested)) {
            $this->selected = $requested;
            $this->markRead($requested);

            return;
        }

        if (! $this->whatsappConnected()) {
            $demo = app(WhatsappDemo::class)->ensure(auth()->user());
            $this->selected = $demo->id;
        }
    }

    public function filterAccount(?int $accountId): void
    {
        $this->accountId = $accountId ?: null;
        $this->selected = null;
        $this->draft = '';
        $this->closeCrmModal();
    }

    public function selectConversation(int $conversationId): void
    {
        if (! $this->findVisible($conversationId)) {
            return;
        }

        $this->selected = $conversationId;
        $this->draft = '';
        $this->closeCrmModal();
        $this->resetErrorBag();
        $this->markRead($conversationId);
    }

    public function closeConversation(): void
    {
        $this->selected = null;
        $this->draft = '';
        $this->closeCrmModal();
    }

    public function toggleGlobalBot(WhatsappAutomation $automation): void
    {
        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $active = ! $automation->globalActive();
        $automation->setGlobalActive($active);
        $this->dispatch('toast', message: $active
            ? 'Bot global activado. Los chats nuevos lo tendrán encendido.'
            : 'Bot global desactivado. Los chats nuevos lo tendrán apagado.');
    }

    public function toggleBot(WhatsappAutomation $automation): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation) {
            return;
        }

        abort_unless($this->canReply($conversation), 403);

        $conversation->bot_active = ! $conversation->bot_active;
        if ($conversation->bot_active) {
            $conversation->needs_advisor = false;
        }
        $conversation->save();

        $automation->notifyBotToggled($conversation, (bool) $conversation->bot_active);
        $this->dispatch('toast', message: $conversation->bot_active ? 'Bot activado en este chat.' : 'Bot desactivado.');
    }

    public function send(WhatsappInboxService $inbox): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation) {
            return;
        }

        abort_unless($this->canReply($conversation), 403);

        if ($conversation->bot_active) {
            return;
        }

        $this->draft = trim($this->draft);
        $this->validate([
            'draft' => ['required', 'string', 'max:4096'],
        ], [
            'draft.required' => 'Escribe un mensaje.',
        ]);

        if ($conversation->isDemo()) {
            app(WhatsappDemo::class)->reply($conversation, auth()->user(), $this->draft);
            $this->draft = '';

            return;
        }

        try {
            $inbox->sendText($conversation, auth()->user(), $this->draft);
        } catch (RuntimeException $exception) {
            $this->addError('draft', $exception->getMessage());

            return;
        }

        $this->draft = '';
    }

    public function openSaveContactModal(PersonMatcher $matcher): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation || $conversation->person_id) {
            return;
        }

        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $phone = $conversation->phone_e164 ?: ($conversation->wa_id ? '+'.$conversation->wa_id : '');
        $existing = $matcher->find(['phone' => $phone]);
        $profile = $existing?->profile ?? [];

        $this->contactExists = $existing !== null;
        $this->contactName = $existing?->name ?: $conversation->displayName();
        $this->contactPhone = $existing?->phone_raw ?: ($existing?->phone_e164 ?: $phone);
        $this->contactEmail = $existing?->email ?? '';
        $this->contactChannel = (string) ($profile['channel'] ?? 'WhatsApp');
        $this->contactInbox = (string) ($profile['inbox_name'] ?? $conversation->account?->name ?? '');
        $this->contactCity = (string) ($profile['city'] ?? '');
        $this->contactCountry = (string) ($profile['country'] ?? (str_starts_with($phone, '+593') ? 'Ecuador' : ''));
        $this->contactCompany = (string) ($profile['company_name'] ?? '');
        $this->contactType = $existing?->contactType() ?? 'lead';
        $this->contactLabels = $existing ? implode(', ', $existing->labels()) : '';
        $this->contactNotes = $existing?->notes ?? '';
        $this->crmModal = 'contact';
        $this->resetErrorBag();
    }

    public function saveAsContact(WhatsappInboxService $inbox): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation || $conversation->person_id) {
            return;
        }

        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $data = $this->validate([
            'contactName' => ['required', 'string', 'max:255'],
            'contactPhone' => ['nullable', 'string', 'max:40'],
            'contactEmail' => ['nullable', 'email', 'max:255'],
            'contactChannel' => ['nullable', 'string', 'max:80'],
            'contactInbox' => ['nullable', 'string', 'max:120'],
            'contactCity' => ['nullable', 'string', 'max:120'],
            'contactCountry' => ['nullable', 'string', 'max:120'],
            'contactCompany' => ['nullable', 'string', 'max:255'],
            'contactType' => ['nullable', 'string', 'max:40'],
            'contactLabels' => ['nullable', 'string', 'max:500'],
            'contactNotes' => ['nullable', 'string'],
        ], [
            'contactName.required' => 'Escribe el nombre del contacto.',
            'contactEmail.email' => 'Escribe un correo válido.',
        ]);

        $person = $inbox->saveAsContact($conversation, auth()->user(), [
            'name' => $data['contactName'],
            'phone' => $data['contactPhone'] ?: ($conversation->phone_e164 ?: $conversation->wa_id),
            'email' => $data['contactEmail'] ?? null,
            'notes' => $data['contactNotes'] ?? null,
            'profile' => IncomingContact::editableProfile([
                'channel' => $data['contactChannel'] ?? null,
                'inbox_name' => $data['contactInbox'] ?? null,
                'city' => $data['contactCity'] ?? null,
                'country' => $data['contactCountry'] ?? null,
                'company_name' => $data['contactCompany'] ?? null,
                'contact_type' => $data['contactType'] ?? null,
                'labels' => $data['contactLabels'] ?? null,
            ]),
        ]);

        $this->selected = $conversation->id;
        $this->closeCrmModal();
        $this->dispatch('person-saved', id: $person->id);
        $this->dispatch('toast', message: 'Se guardó '.$person->name.'.');
    }

    public function openPlusModal(): void
    {
        $this->openCrmModal('historial');
    }

    public function openActivityModal(): void
    {
        $this->openCrmModal('historial');
    }

    public function openDealModal(): void
    {
        $this->openCrmModal('pipeline');
    }

    public function setCrmTab(string $tab): void
    {
        $this->crmTab = $tab === 'pipeline' ? 'pipeline' : 'historial';
        $this->resetErrorBag();
    }

    public function closeCrmModal(): void
    {
        $this->crmModal = null;
        $this->crmTab = 'historial';
        $this->contactExists = false;
        $this->resetErrorBag();
    }

    private function openCrmModal(string $tab): void
    {
        $conversation = $this->crmConversation();
        if (! $conversation) {
            return;
        }

        $preview = trim((string) $conversation->last_message_preview);
        $this->activityType = 'note';
        $this->activityTitle = $preview !== ''
            ? \Illuminate\Support\Str::limit($preview, 120)
            : 'Seguimiento por WhatsApp';
        $this->activityDue = null;
        $this->dealTitle = 'Oportunidad · '.$conversation->displayName();
        $this->dealAmount = null;
        $this->dealOfferingId = null;
        $this->dealPipelineId = Pipeline::query()->where('is_default', true)->value('id')
            ?? Pipeline::query()->value('id');
        $this->updatedDealPipelineId($this->dealPipelineId);
        $this->crmTab = $tab === 'pipeline' ? 'pipeline' : 'historial';
        $this->crmModal = 'plus';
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

    public function saveActivity(): void
    {
        $conversation = $this->selectedConversation()?->loadMissing('person');
        $person = $conversation?->person;
        if (! $person) {
            return;
        }

        abort_unless(auth()->user()?->canEditPerson($person), 403);

        $data = $this->validate([
            'activityTitle' => ['required', 'string', 'max:255'],
            'activityType' => ['required', 'in:task,call,whatsapp,meeting,note'],
            'activityDue' => ['nullable', 'date'],
        ], [
            'activityTitle.required' => 'Escribe una descripción.',
        ]);

        Activity::query()->create([
            'person_id' => $person->id,
            'deal_id' => $person->openDeal()?->id,
            'user_id' => auth()->id(),
            'type' => $data['activityType'],
            'title' => $data['activityTitle'],
            'due_at' => $data['activityDue'] ?? null,
            'is_done' => $data['activityType'] === 'note',
            'done_at' => $data['activityType'] === 'note' ? now() : null,
        ]);

        $this->closeCrmModal();
        $this->dispatch('toast', message: 'Actividad agregada al historial.');
    }

    public function saveDeal(DealService $deals): void
    {
        $conversation = $this->selectedConversation()?->loadMissing('person');
        $person = $conversation?->person;
        if (! $person) {
            return;
        }

        abort_unless(auth()->user()?->canEditPerson($person), 403);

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

        $deal = $deals->create([
            'person_id' => $person->id,
            'pipeline_id' => $data['dealPipelineId'],
            'stage_id' => $data['dealStageId'],
            'offering_id' => $data['dealOfferingId'] ?: null,
            'owner_id' => auth()->id(),
            'title' => $data['dealTitle'],
            'amount' => $data['dealAmount'],
            'source' => 'whatsapp',
        ]);

        $this->closeCrmModal();
        $this->dispatch('deal-saved', id: $deal->id);
        $this->dispatch('toast', message: 'Oportunidad creada en el pipeline.');
    }

    public function render()
    {
        $user = auth()->user();
        $accounts = WhatsappAccount::query()->orderBy('name')->get();
        $configured = $accounts->contains(fn (WhatsappAccount $account) => $account->configured());

        if ($user && ! $configured) {
            app(WhatsappDemo::class)->ensure($user);
        }

        $conversations = $user
            ? WhatsappConversation::query()
                ->visibleTo($user)
                ->when($configured, fn ($query) => $query->where(function ($inner) {
                    $inner->where('wa_id', '!=', WhatsappDemo::WA_ID)
                        ->orWhereNotNull('whatsapp_account_id');
                }))
                ->when($this->accountId, fn ($query) => $query->where('whatsapp_account_id', $this->accountId))
                ->when(trim($this->search) !== '', function ($query) {
                    $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                    $query->where(fn ($inner) => $inner
                        ->where('name', 'like', $term)
                        ->orWhere('phone_e164', 'like', $term)
                        ->orWhere('wa_id', 'like', $term)
                        ->orWhere('last_message_preview', 'like', $term));
                })
                ->with(['person', 'account'])
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->limit(80)
                ->get()
            : collect();

        $selectedConversation = $this->selected
            ? $conversations->firstWhere('id', $this->selected) ?? $this->findVisible($this->selected)
            : null;

        if ($this->selected && ! $selectedConversation) {
            $this->selected = null;
        }

        if ($selectedConversation && $selectedConversation->unread_count > 0) {
            $this->markRead($selectedConversation->id);
            $selectedConversation->unread_count = 0;
        }

        $messages = $selectedConversation
            ? $selectedConversation->messages()->with('sender')->latest('id')->limit(200)->get()->sortBy('id')->values()
            : collect();

        $crmOpen = $this->crmModal === 'plus';
        $contactOpen = $this->crmModal === 'contact';
        $pipelines = $crmOpen
            ? Pipeline::query()->with('stages')->orderBy('id')->get()
            : collect();

        return view('livewire.whatsapp.inbox', [
            'configured' => $configured,
            'accounts' => $accounts,
            'conversations' => $conversations,
            'selectedConversation' => $selectedConversation,
            'messages' => $messages,
            'canReply' => $selectedConversation ? $this->canReply($selectedConversation) : false,
            'canSaveContact' => (bool) $user?->canEditAnyCrm(),
            'canUseCrmActions' => $selectedConversation ? $this->canUseCrmActions($selectedConversation) : false,
            'canToggleGlobalBot' => (bool) $user?->canEditAnyCrm(),
            'botGlobal' => app(WhatsappAutomation::class)->globalActive(),
            'pipelines' => $pipelines,
            'dealStages' => $pipelines->firstWhere('id', $this->dealPipelineId)?->stages ?? collect(),
            'offerings' => $crmOpen
                ? Offering::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'knownLabels' => $contactOpen ? Person::knownLabels() : [],
        ]);
    }

    private function crmConversation(): ?WhatsappConversation
    {
        $conversation = $this->selectedConversation();
        if (! $conversation || ! $this->canUseCrmActions($conversation)) {
            return null;
        }

        return $conversation->loadMissing('person');
    }

    private function canUseCrmActions(WhatsappConversation $conversation): bool
    {
        $user = auth()->user();

        return $user !== null
            && $conversation->person !== null
            && $user->canEditPerson($conversation->person);
    }

    private function selectedConversation(): ?WhatsappConversation
    {
        if (! $this->selected) {
            return null;
        }

        return $this->findVisible($this->selected);
    }

    private function findVisible(int $conversationId): ?WhatsappConversation
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        $conversation = WhatsappConversation::query()
            ->with(['person', 'account'])
            ->visibleTo($user)
            ->whereKey($conversationId)
            ->first();

        if ($conversation?->isDemo() && $this->whatsappConnected()) {
            return null;
        }

        return $conversation;
    }

    private function markRead(int $conversationId): void
    {
        WhatsappConversation::query()
            ->whereKey($conversationId)
            ->where('unread_count', '>', 0)
            ->update(['unread_count' => 0]);
    }

    private function whatsappConnected(): bool
    {
        return WhatsappAccount::query()->get()->contains(fn (WhatsappAccount $account) => $account->configured());
    }

    private function canReply(WhatsappConversation $conversation): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($conversation->isDemo()) {
            return true;
        }

        if ($conversation->person) {
            return $user->canEditPerson($conversation->person);
        }

        return $user->canEditAnyCrm();
    }
}
