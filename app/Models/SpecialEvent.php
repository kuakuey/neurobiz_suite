<?php

namespace App\Models;

use App\Services\Agenda\AgendaProvisioner;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialEvent extends Model
{
    public const SWATCH = '#d97706';

    protected $fillable = [
        'user_id',
        'title',
        'starts_at',
        'location',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function localStart(?string $timezone = null): CarbonInterface
    {
        return $this->starts_at->copy()->timezone($timezone ?: AgendaProvisioner::DEFAULT_TIMEZONE);
    }
}
