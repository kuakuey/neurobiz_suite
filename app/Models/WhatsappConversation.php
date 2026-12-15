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
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'unread_count' => 'integer',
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
        return $this->name ?: ($this->phone_e164 ?: '+'.$this->wa_id);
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

        return $query->whereHas('person', fn (Builder $people) => $people->where('owner_id', $user->id));
    }
}
