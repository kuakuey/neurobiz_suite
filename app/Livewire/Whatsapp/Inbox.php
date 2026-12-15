<?php

namespace App\Livewire\Whatsapp;

use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\Whatsapp\WhatsappInboxService;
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

    public function mount(): void
    {
        $requested = request()->integer('conversacion');
        if ($requested > 0 && $this->findVisible($requested)) {
            $this->selected = $requested;
            $this->markRead($requested);
        }
    }

    public function filterAccount(?int $accountId): void
    {
        $this->accountId = $accountId ?: null;
        $this->selected = null;
        $this->draft = '';
    }

    public function selectConversation(int $conversationId): void
    {
        if (! $this->findVisible($conversationId)) {
            return;
        }

        $this->selected = $conversationId;
        $this->draft = '';
        $this->resetErrorBag();
        $this->markRead($conversationId);
    }

    public function closeConversation(): void
    {
        $this->selected = null;
        $this->draft = '';
    }

    public function send(WhatsappInboxService $inbox): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation) {
            return;
        }

        abort_unless($this->canReply($conversation), 403);

        $this->draft = trim($this->draft);
        $this->validate([
            'draft' => ['required', 'string', 'max:4096'],
        ], [
            'draft.required' => 'Escribe un mensaje.',
        ]);

        try {
            $inbox->sendText($conversation, auth()->user(), $this->draft);
        } catch (RuntimeException $exception) {
            $this->addError('draft', $exception->getMessage());

            return;
        }

        $this->draft = '';
    }

    public function saveAsContact(WhatsappInboxService $inbox): void
    {
        $conversation = $this->selectedConversation();
        if (! $conversation || $conversation->person_id) {
            return;
        }

        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $person = $inbox->saveAsContact($conversation, auth()->user());
        $this->selected = $conversation->id;
        session()->flash('status', 'Contacto guardado.');
        $this->redirect(route('people.show', $person), navigate: true);
    }

    public function render()
    {
        $user = auth()->user();
        $accounts = WhatsappAccount::query()->orderBy('name')->get();

        $conversations = $user
            ? WhatsappConversation::query()
                ->visibleTo($user)
                ->when($this->accountId, fn ($query) => $query->where('whatsapp_account_id', $this->accountId))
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

        return view('livewire.whatsapp.inbox', [
            'configured' => $accounts->contains(fn (WhatsappAccount $account) => $account->configured()),
            'accounts' => $accounts,
            'conversations' => $conversations,
            'selectedConversation' => $selectedConversation,
            'messages' => $messages,
            'canReply' => $selectedConversation ? $this->canReply($selectedConversation) : false,
            'canSaveContact' => (bool) $user?->canEditAnyCrm(),
        ]);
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

        return WhatsappConversation::query()
            ->with(['person', 'account'])
            ->visibleTo($user)
            ->whereKey($conversationId)
            ->first();
    }

    private function markRead(int $conversationId): void
    {
        WhatsappConversation::query()
            ->whereKey($conversationId)
            ->where('unread_count', '>', 0)
            ->update(['unread_count' => 0]);
    }

    private function canReply(WhatsappConversation $conversation): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($conversation->person) {
            return $user->canEditPerson($conversation->person);
        }

        return $user->canEditAnyCrm();
    }
}
