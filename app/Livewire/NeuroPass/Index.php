<?php

namespace App\Livewire\NeuroPass;

use App\Models\NeuroPassActivity;
use App\Models\NeuroPassEntry;
use App\Models\User;
use App\Support\NeuroPassCatalog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('NeuroPass')]
class Index extends Component
{
    use WithPagination;
    use WithoutUrlPagination;

    public string $q = '';

    public string $categoria = '';

    public string $usuario = '';

    public string $estado = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $tool = '';

    public string $name = '';

    public string $category = '';

    public string $url = '';

    public string $username = '';

    public string $password = '';

    public string $notes = '';

    /** @var list<int> */
    public array $revealed = [];

    public function updatingQ(): void
    {
        $this->resetPage();
    }

    public function updatingCategoria(): void
    {
        $this->resetPage();
    }

    public function updatingUsuario(): void
    {
        $this->resetPage();
    }

    public function updatingEstado(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'categoria', 'usuario', 'estado');
        $this->resetPage();
    }

    public function updatedTool(string $value): void
    {
        $tools = NeuroPassCatalog::tools();
        if ($value === '' || ! isset($tools[$value])) {
            return;
        }

        $tool = $tools[$value];
        if ($value !== 'other') {
            $this->name = $tool['label'];
            $this->category = $tool['category'];
            $this->url = $tool['url'];
        }
    }

    public function createNew(): void
    {
        abort_unless(auth()->user()?->canEditAnyCrm(), 403);
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $entry = NeuroPassEntry::query()->findOrFail($id);
        $this->editingId = $entry->id;
        $this->tool = (string) ($entry->tool ?: 'other');
        $this->name = $entry->name;
        $this->category = (string) ($entry->category ?? '');
        $this->url = (string) ($entry->url ?? '');
        $this->username = (string) ($entry->username ?? '');
        $this->password = (string) ($entry->password ?? '');
        $this->notes = (string) ($entry->notes ?? '');
        $this->showForm = true;
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $data = $this->validate([
            'tool' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'url' => ['nullable', 'string', 'max:2048'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'tool.required' => 'Selecciona una herramienta.',
            'username.required' => 'Escribe el usuario o correo.',
            'password.required' => 'Escribe la contraseña.',
        ]);

        $payload = [
            'name' => trim($data['name']),
            'tool' => $data['tool'],
            'category' => $this->nullableString($data['category'] ?? null),
            'url' => $this->nullableString($data['url'] ?? null),
            'username' => trim($data['username']),
            'password' => $data['password'],
            'notes' => $this->nullableString($data['notes'] ?? null),
            'status' => 'activo',
            'updated_by' => auth()->id(),
        ];

        if ($this->editingId) {
            $entry = NeuroPassEntry::query()->findOrFail($this->editingId);
            $passwordChanged = $entry->password !== $payload['password'];
            $entry->update($payload);
            $this->logActivity($passwordChanged ? 'password_updated' : 'updated', $entry);
            $message = 'Herramienta actualizada.';
        } else {
            $entry = NeuroPassEntry::query()->create($payload + [
                'created_by' => auth()->id(),
            ]);
            $this->logActivity('created', $entry);
            $message = 'Herramienta guardada.';
        }

        $this->cancelEdit();
        $this->dispatch('toast', message: $message);
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->canEditAnyCrm(), 403);

        $entry = NeuroPassEntry::query()->findOrFail($id);

        if ($this->editingId === $entry->id) {
            $this->cancelEdit();
        }

        $this->logActivity('deleted', $entry);
        $this->revealed = array_values(array_filter(array_map('intval', $this->revealed), fn (int $item) => $item !== $entry->id));
        $entry->delete();
        $this->dispatch('toast', message: 'Herramienta eliminada.');
    }

    public function copySecret(int $id): void
    {
        $entry = NeuroPassEntry::query()->findOrFail($id);
        if (! $entry->password) {
            return;
        }

        $this->dispatch('copy-to-clipboard', value: $entry->password);
        $this->dispatch('toast', message: 'Contraseña copiada.');
    }

    public function toggleReveal(int $id): void
    {
        $id = (int) $id;
        $current = array_map('intval', $this->revealed);

        if (in_array($id, $current, true)) {
            $this->revealed = array_values(array_filter($current, fn (int $item) => $item !== $id));

            return;
        }

        $this->revealed = [...$current, $id];
    }

    public function render()
    {
        $entries = NeuroPassEntry::query()
            ->with(['creator:id,name'])
            ->when($this->q !== '', function ($query) {
                $term = '%'.$this->q.'%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', $term)
                        ->orWhere('category', 'like', $term)
                        ->orWhere('url', 'like', $term);
                });
            })
            ->when($this->categoria !== '', fn ($query) => $query->where('category', $this->categoria))
            ->when($this->usuario !== '', fn ($query) => $query->where('created_by', $this->usuario))
            ->when($this->estado !== '', fn ($query) => $query->where('status', $this->estado))
            ->latest()
            ->paginate(9);

        $usedCategories = NeuroPassEntry::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->pluck('category');

        $categories = collect(NeuroPassCatalog::categories())
            ->merge($usedCategories)
            ->unique()
            ->sort()
            ->values();

        $creators = User::query()
            ->whereIn('id', NeuroPassEntry::query()->select('created_by'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $byStatus = NeuroPassEntry::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('livewire.neuropass.index', [
            'entries' => $entries,
            'statusCounts' => [
                '' => (int) $byStatus->sum(),
                'activo' => (int) $byStatus->get('activo', 0),
                'inactivo' => (int) $byStatus->get('inactivo', 0),
            ],
            'hasFilters' => $this->q !== '' || $this->categoria !== '' || $this->usuario !== '' || $this->estado !== '',
            'canEdit' => auth()->user()?->canEditAnyCrm() ?? false,
            'tools' => NeuroPassCatalog::tools(),
            'presetCategories' => NeuroPassCatalog::categories(),
            'categories' => $categories,
            'creators' => $creators,
            'activities' => NeuroPassActivity::query()
                ->with('user:id,name')
                ->latest('created_at')
                ->limit(50)
                ->get(),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->reset('tool', 'name', 'category', 'url', 'username', 'password', 'notes');
        $this->resetErrorBag();
    }

    private function logActivity(string $action, NeuroPassEntry $entry): void
    {
        NeuroPassActivity::query()->create([
            'entry_id' => $action === 'deleted' ? null : $entry->id,
            'user_id' => auth()->id(),
            'action' => $action,
            'entry_name' => $entry->name,
            'created_at' => now(),
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
