<?php

namespace App\Livewire\Settings;

use App\Models\WhatsappAccount;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\WhatsappCloudClient;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('WhatsApp')]
class WhatsappAccounts extends Component
{
    /** null = no hay formulario abierto, 0 = línea nueva, otro = id de la línea que se edita. */
    public bool $embedded = false;

    public ?int $editing = null;

    public string $name = '';

    public string $phone_number_id = '';

    public string $waba_id = '';

    public string $access_token = '';

    public string $app_secret = '';

    public string $verify_token = '';

    public string $graph_version = 'v22.0';

    public bool $is_active = true;

    /** @var array<int, array<string, mixed>> */
    public array $checks = [];

    /** @var array<int, string> */
    public array $notices = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function newAccount(): void
    {
        $this->resetForm();
        $this->verify_token = Str::random(32);
        $this->editing = 0;
    }

    public function edit(int $accountId): void
    {
        $account = WhatsappAccount::query()->findOrFail($accountId);

        $this->resetValidation();
        $this->editing = $account->id;
        $this->name = $account->name;
        $this->phone_number_id = $account->phone_number_id;
        $this->waba_id = (string) $account->waba_id;
        $this->access_token = '';
        $this->app_secret = '';
        $this->verify_token = $account->verifyToken();
        $this->graph_version = $account->graphVersion();
        $this->is_active = $account->is_active;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function generateVerifyToken(): void
    {
        $this->verify_token = Str::random(32);
    }

    public function save(): void
    {
        $account = $this->editing ? WhatsappAccount::query()->findOrFail($this->editing) : null;

        $this->name = trim($this->name);
        $this->phone_number_id = trim($this->phone_number_id);
        $this->waba_id = trim($this->waba_id);
        $this->access_token = trim($this->access_token);
        $this->app_secret = trim($this->app_secret);
        $this->verify_token = trim($this->verify_token);
        $this->graph_version = trim($this->graph_version) !== '' ? trim($this->graph_version) : 'v22.0';

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone_number_id' => [
                'required', 'string', 'max:40', 'regex:/^\d+$/',
                Rule::unique('whatsapp_accounts', 'phone_number_id')->ignore($account?->id),
            ],
            'waba_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
            'access_token' => [$account ? 'nullable' : 'required', 'string', 'max:2000'],
            'app_secret' => [$account ? 'nullable' : 'required', 'string', 'max:200'],
            'verify_token' => ['nullable', 'string', 'max:100'],
            'graph_version' => ['required', 'regex:/^v\d+\.\d+$/'],
        ], [
            'name.required' => 'Ponle un nombre a la línea.',
            'phone_number_id.required' => 'Falta el Phone number ID.',
            'phone_number_id.regex' => 'El Phone number ID solo lleva números.',
            'phone_number_id.unique' => 'Ya existe una línea con ese Phone number ID.',
            'waba_id.regex' => 'El ID de la cuenta solo lleva números.',
            'access_token.required' => 'Falta el token de acceso.',
            'app_secret.required' => 'Falta el app secret.',
            'graph_version.regex' => 'La versión se escribe así: v22.0',
        ]);

        $credentials = [
            'access_token' => $this->access_token !== '' ? $this->access_token : ($account?->accessToken() ?? ''),
            'app_secret' => $this->app_secret !== '' ? $this->app_secret : ($account?->appSecret() ?? ''),
            'verify_token' => $this->verify_token !== '' ? $this->verify_token : ($account?->verifyToken() ?: Str::random(32)),
        ];

        $data = [
            'name' => $this->name,
            'phone_number_id' => $this->phone_number_id,
            'waba_id' => $this->waba_id !== '' ? $this->waba_id : null,
            'graph_version' => $this->graph_version,
            'is_active' => $this->is_active,
            'credentials' => $credentials,
        ];

        if ($account) {
            $account->update($data);
        } else {
            WhatsappAccount::query()->create($data);
        }

        $this->resetForm();
        session()->flash('status', 'Línea de WhatsApp guardada.');
    }

    public function toggleActive(int $accountId): void
    {
        $account = WhatsappAccount::query()->findOrFail($accountId);
        $account->update(['is_active' => ! $account->is_active]);
    }

    public function delete(int $accountId): void
    {
        $account = WhatsappAccount::query()->findOrFail($accountId);
        $account->delete();
        unset($this->checks[$accountId], $this->notices[$accountId]);

        if ($this->editing === $accountId) {
            $this->resetForm();
        }

        $this->resetForm();
        session()->flash('status', 'Línea eliminada. Sus chats se conservan sin línea asignada.');
    }

    public function check(int $accountId): void
    {
        $account = WhatsappAccount::query()->findOrFail($accountId);

        try {
            $profile = $account->client()->phoneProfile();
        } catch (RuntimeException $exception) {
            $this->checks[$accountId] = ['ok' => false, 'error' => $exception->getMessage()];

            return;
        }

        $last = WhatsappMessage::query()
            ->whereHas('conversation', fn ($query) => $query->where('whatsapp_account_id', $account->id))
            ->latest('id')
            ->first();

        if (! empty($profile['display_phone_number']) && $account->display_phone !== $profile['display_phone_number']) {
            $account->update(['display_phone' => $profile['display_phone_number']]);
        }

        $this->checks[$accountId] = [
            'ok' => true,
            'phone' => $profile['display_phone_number'] ?? '—',
            'name' => $profile['verified_name'] ?? '—',
            'quality' => $profile['quality_rating'] ?? '—',
            'messages' => WhatsappMessage::query()
                ->whereHas('conversation', fn ($query) => $query->where('whatsapp_account_id', $account->id))
                ->count(),
            'last' => $last?->body,
            'last_at' => $last?->wa_timestamp?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
        ];
    }

    public function syncHistory(int $accountId): void
    {
        $account = WhatsappAccount::query()->findOrFail($accountId);

        try {
            $account->client()->syncHistory();
            $this->notices[$accountId] = 'Pedido enviado. Meta manda el historial al webhook en unos minutos.';
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'only available to WhatsApp Business App')) {
                $message = 'Esta línea está registrada directo en la API, no desde la app WhatsApp Business del celular. El historial del celular solo existe para números conectados con la coexistencia.';
            }

            $this->notices[$accountId] = $message;
        }
    }

    public function render()
    {
        return view('livewire.settings.whatsapp-accounts', [
            'accounts' => WhatsappAccount::query()
                ->withCount('conversations')
                ->withSum('conversations', 'unread_count')
                ->withMax('conversations', 'last_message_at')
                ->orderBy('name')
                ->get(),
            'webhookUrl' => url('/webhooks/whatsapp'),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'name', 'phone_number_id', 'waba_id', 'access_token', 'app_secret', 'verify_token']);
        $this->graph_version = 'v22.0';
        $this->is_active = true;
        $this->resetValidation();
    }
}
