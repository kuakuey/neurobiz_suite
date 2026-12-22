<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    protected $fillable = [
        'whatsapp_conversation_id',
        'sent_by',
        'wa_message_id',
        'direction',
        'type',
        'body',
        'media',
        'status',
        'error',
        'wa_timestamp',
    ];

    protected function casts(): array
    {
        return [
            'media' => 'array',
            'wa_timestamp' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class, 'whatsapp_conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function statusLabel(): ?string
    {
        return match ($this->status) {
            'sent' => 'Enviado',
            'delivered' => 'Entregado',
            'read' => 'Leído',
            'failed' => 'Falló',
            default => null,
        };
    }
}
