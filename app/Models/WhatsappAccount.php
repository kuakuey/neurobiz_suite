<?php

namespace App\Models;

use App\Services\Whatsapp\WhatsappCloudClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappAccount extends Model
{
    protected $fillable = [
        'name',
        'phone_number_id',
        'waba_id',
        'display_phone',
        'graph_version',
        'is_active',
        'credentials',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_active' => 'boolean',
        ];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function accessToken(): string
    {
        return (string) data_get($this->credentials, 'access_token', '');
    }

    public function appSecret(): string
    {
        return (string) data_get($this->credentials, 'app_secret', '');
    }

    public function verifyToken(): string
    {
        return (string) data_get($this->credentials, 'verify_token', '');
    }

    public function graphVersion(): string
    {
        return preg_match('/^v\d+\.\d+$/', (string) $this->graph_version) === 1 ? $this->graph_version : 'v22.0';
    }

    /**
     * Tiene todo lo necesario, esté activa o no.
     */
    public function isComplete(): bool
    {
        return $this->phone_number_id !== ''
            && $this->accessToken() !== ''
            && $this->appSecret() !== ''
            && $this->verifyToken() !== '';
    }

    /**
     * Lista para recibir y enviar mensajes.
     */
    public function configured(): bool
    {
        return $this->is_active && $this->isComplete();
    }

    public function validSignature(string $raw, string $header): bool
    {
        $secret = $this->appSecret();
        if ($secret === '' || $header === '') {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header);
    }

    public function client(): WhatsappCloudClient
    {
        return new WhatsappCloudClient($this);
    }

    public function statusLabel(): string
    {
        if (! $this->isComplete()) {
            return 'Incompleta';
        }

        return $this->is_active ? 'Activa' : 'Pausada';
    }
}
