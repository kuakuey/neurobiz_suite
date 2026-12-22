<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappConversation extends Model
{
    protected $fillable = [
        'whatsapp_account_id',
        'person_id',
        'wa_id',
        'phone_e164',
        'name',
        'last_message_at',
        'last_inbound_at',
        'last_message_preview',
        'unread_count',
        'bot_active',
        'needs_advisor',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'unread_count' => 'integer',
            'bot_active' => 'boolean',
            'needs_advisor' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsappAccount::class, 'whatsapp_account_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    public function displayName(): string
    {
        $personName = $this->relationLoaded('person') ? $this->person?->name : null;
        if (is_string($personName) && trim($personName) !== '') {
            return $personName;
        }

        return $this->name ?: ($this->phone_e164 ?: '+'.$this->wa_id);
    }

    public function initials(): string
    {
        $source = $this->name ?: '';
        if ($source === '') {
            return '#';
        }

        $letters = preg_split('/\s+/u', trim($source), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = mb_substr($letters[0] ?? '', 0, 1);
        $second = count($letters) > 1 ? mb_substr($letters[1], 0, 1) : '';

        return mb_strtoupper($first.$second) ?: '#';
    }

    /**
     * Tiempo que queda para responder con texto libre, o null si ya cerró.
     */
    public function windowRemaining(): ?string
    {
        if (! $this->withinServiceWindow()) {
            return null;
        }

        $minutes = (int) now()->diffInMinutes($this->last_inbound_at->copy()->addDay(), false);
        if ($minutes <= 0) {
            return null;
        }

        $hours = intdiv($minutes, 60);

        return $hours > 0 ? $hours.' h '.($minutes % 60).' min' : $minutes.' min';
    }

    public function isDemo(): bool
    {
        return $this->wa_id === 'demo' && $this->whatsapp_account_id === null;
    }

    public function withinServiceWindow(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->greaterThan(now()->subDay());
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canEditAnyCrm()) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user) {
            $visible->where(function (Builder $demo) {
                $demo->where('wa_id', 'demo')->whereNull('whatsapp_account_id');
            })->orWhereHas('person', fn (Builder $people) => $people->where('owner_id', $user->id));
        });
    }
}
