<?php

namespace App\Models;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    use HasFactory;

    protected $table = 'people';

    protected $appends = ['city', 'country'];

    protected $fillable = [
        'owner_id',
        'name',
        'phone_e164',
        'phone_raw',
        'email',
        'source',
        'source_id',
        'next_action',
        'next_action_at',
        'chatwoot_contact_id',
        'chatwoot_identifier',
        'notes',
        'profile',
    ];

    protected function casts(): array
    {
        return [
            'next_action_at' => 'datetime',
            'profile' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Person $person) {
            $person->normalizeIdentity();
        });
    }

    public function normalizeIdentity(): void
    {
        if ($this->phone_raw) {
            $this->phone_e164 = PhoneNormalizer::toE164($this->phone_raw) ?? $this->phone_e164;
        } elseif ($this->isDirty('phone_raw')) {
            $this->phone_e164 = null;
        } elseif ($this->phone_e164) {
            $this->phone_e164 = PhoneNormalizer::toE164($this->phone_e164);
        }

        if ($this->email) {
            $this->email = strtolower(trim($this->email));
        }

        if (! $this->source_id && $this->source && ($this->isDirty('source') || ! $this->exists)) {
            $sourceId = LeadSource::query()->where('name', $this->source)->value('id');
            if ($sourceId) {
                $this->source_id = $sourceId;
            }
        }

        if ($this->phoneNormalizedIsGenerated()) {
            unset($this->attributes['phone_normalized']);

            return;
        }

        $this->phone_normalized = PhoneNormalizer::normalized($this->phone_raw ?: $this->phone_e164);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function leadSource(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id');
    }

    public function sourceLabel(): string
    {
        if ($this->relationLoaded('leadSource') && $this->leadSource) {
            return $this->leadSource->name;
        }

        return $this->source ?: '—';
    }

    public function requiresResponse(): bool
    {
        if ($this->next_action_at === null) {
            return false;
        }

        if ($this->next_action_at->copy()->startOfDay()->gt(today())) {
            return false;
        }

        if ($this->relationLoaded('activities')) {
            return $this->activities->contains(
                fn (Activity $activity) => $activity->isOpenInboundWhatsapp()
            );
        }

        if (array_key_exists('has_open_whatsapp', $this->attributes)) {
            return (bool) $this->has_open_whatsapp;
        }

        return $this->activities()
            ->where('is_done', false)
            ->whereHas('channel', fn ($query) => $query->where('name', 'WhatsApp'))
            ->exists();
    }

    private function phoneNormalizedIsGenerated(): bool
    {
        return in_array($this->getConnection()->getDriverName(), ['mysql', 'sqlite'], true);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_person')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function whatsappConversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->orderByDesc('starts_at');
    }

    public function identities(): HasMany
    {
        return $this->hasMany(ExternalIdentity::class);
    }

    public function openDeal(): ?Deal
    {
        return $this->deals()->where('status', 'open')->latest()->first();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $letters = collect($parts)
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)));

        return $letters->implode('') ?: '?';
    }

    public function primaryOrganization(): ?Organization
    {
        if ($this->relationLoaded('organizations')) {
            return $this->organizations->first();
        }

        return $this->organizations()->first();
    }

    public function primaryRole(): ?string
    {
        $organization = $this->primaryOrganization();
        if (! $organization) {
            return null;
        }

        $role = $organization->pivot->role ?? null;
        if (! $role || $role === 'otro') {
            return null;
        }

        return $role;
    }

    public function crmStatusLabel(): string
    {
        $deals = $this->relationLoaded('deals')
            ? $this->deals
            : $this->deals()->with('stage')->latest()->get();

        if ($deals->contains(fn (Deal $deal) => $deal->status === 'won')) {
            return 'Cliente';
        }

        $open = $deals->firstWhere('status', 'open');
        if ($open) {
            return $open->stage?->name ?: 'En seguimiento';
        }

        return 'Lead';
    }

    public function latestDeal(): ?Deal
    {
        if ($this->relationLoaded('deals')) {
            return $this->deals->sortByDesc('updated_at')->first();
        }

        return $this->deals()->with('owner')->latest('updated_at')->first();
    }

    public function isClient(): bool
    {
        return $this->crmStatusLabel() === 'Cliente';
    }

    public function originLine(): string
    {
        $profile = $this->profile ?? [];
        $parts = array_values(array_filter([
            $profile['channel'] ?? null,
            $profile['inbox_name'] ?? null,
        ], fn (mixed $value) => is_string($value) && trim($value) !== ''));

        return implode(' · ', $parts);
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        $labels = $this->profile['labels'] ?? [];

        if (! is_array($labels)) {
            return [];
        }

        return array_values(array_filter($labels, fn (mixed $label) => is_string($label) && $label !== ''));
    }

    protected function city(): Attribute
    {
        return Attribute::get(fn () => $this->profileText('city'));
    }

    protected function country(): Attribute
    {
        return Attribute::get(fn () => $this->profileText('country'));
    }

    public function profileText(string $key): ?string
    {
        $value = $this->profile[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Datos de origen y ficha que vale la pena mostrar.
     *
     * @return array<string, string>
     */
    public function originFacts(): array
    {
        $profile = $this->profile ?? [];
        $facts = [];
        $add = function (string $label, mixed $value) use (&$facts): void {
            $text = $this->presentProfileValue($value);
            if ($text !== null) {
                $facts[$label] = $text;
            }
        };

        $add('Canal', $profile['channel'] ?? null);
        $add('Bandeja', $profile['inbox_name'] ?? null);
        $add('Cuenta', $profile['account_name'] ?? null);
        $add('Tipo', isset($profile['contact_type']) ? $this->humanizeToken((string) $profile['contact_type']) : null);
        $add('Ciudad', $profile['city'] ?? null);
        $add('País', $profile['country'] ?? null);
        $add('Empresa que indica', $profile['company_name'] ?? null);
        $add('Conversación', $profile['conversation_display_id'] ?? $profile['conversation_id'] ?? null);
        $add('Situación', isset($profile['conversation_status']) ? $this->humanizeToken((string) $profile['conversation_status']) : null);
        $add('Etiquetas', $profile['labels'] ?? null);
        $add('Atiende en Chatwoot', $profile['assignee_name'] ?? null);
        $add('ID de WhatsApp', $profile['whatsapp_source_id'] ?? null);
        $add('Descripción', $profile['description'] ?? null);
        $add('Redes', $profile['social'] ?? null);
        $add('Identificador', $this->chatwoot_identifier);

        if (! empty($profile['blocked'])) {
            $add('Bloqueado en Chatwoot', 'Sí');
        }

        foreach (['custom_attributes' => 'Atributo', 'conversation_attributes' => 'Conversación', 'additional_attributes' => 'Dato'] as $bag => $prefix) {
            $entries = $profile[$bag] ?? [];
            if (! is_array($entries)) {
                continue;
            }

            foreach ($entries as $key => $value) {
                if (! is_string($key)) {
                    continue;
                }

                if ($key === 'estado_de_conversacion') {
                    $add('Estado del bot', $value);

                    continue;
                }

                $add($prefix.': '.$this->humanizeKey($key), $value);
            }
        }

        return $facts;
    }

    private function presentProfileValue(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                $items = array_values(array_filter($value, fn (mixed $item) => is_scalar($item) && trim((string) $item) !== ''));

                return $items === [] ? null : implode(', ', array_map(fn (mixed $item) => $this->humanizeToken((string) $item), $items));
            }

            $parts = [];
            foreach ($value as $key => $item) {
                if (! is_scalar($item) || trim((string) $item) === '') {
                    continue;
                }

                $parts[] = $this->humanizeKey((string) $key).': '.$this->humanizeToken((string) $item);
            }

            return $parts === [] ? null : implode(', ', $parts);
        }

        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $this->humanizeToken($text);
    }

    private function humanizeKey(string $key): string
    {
        return match ($key) {
            'estado_de_conversacion' => 'Estado',
            default => mb_convert_case(str_replace('_', ' ', $key), MB_CASE_TITLE, 'UTF-8'),
        };
    }

    private function humanizeToken(string $value): string
    {
        return match ($value) {
            'BotActivado' => 'Bot activado',
            'lead' => 'Lead',
            'customer' => 'Cliente',
            'open' => 'Abierta',
            'resolved' => 'Resuelta',
            'pending' => 'Pendiente',
            'snoozed' => 'Pospuesta',
            default => $value,
        };
    }
}
