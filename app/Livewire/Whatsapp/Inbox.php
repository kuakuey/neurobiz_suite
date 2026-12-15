<?php

namespace App\Livewire\Whatsapp;

use App\Models\WhatsappConversation;
use App\Services\Whatsapp\WhatsappCloudClient;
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

    public string $draft = '';

    public ?string $syncError = null;

    public function mount(): void
    {
        $requested = request()->integer('conversacion');
        if ($requested > 0 && $this->findVisible($requested)) {
            $this->selected = $requested;
            $this->markRead($requested);
        }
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

    public function syncPhoneHistory(WhatsappCloudClient $client): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->syncError = null;

        try {
            $client->syncHistory();
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'only available to WhatsApp Business App')) {
                $message = 'Ese botón solo sirve si el número se conectó desde la app de WhatsApp Business. Tu número está registrado directo en la plataforma, así que el historial del celular no aplica. Recibir y responder se prueba en Integraciones → WhatsApp.';
            }
            $this->syncError = $message;

            return;
        }

        session()->flash('status', 'Pedido enviado. Los chats del celular llegarán en unos momentos.');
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

    public function render(WhatsappCloudClient $client)
    {
        $user = auth()->user();
        $conversations = $user
            ? WhatsappConversation::query()
                ->visibleTo($user)
                ->with('person')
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
            'configured' => $client->configured(),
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
            ->with('person')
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
