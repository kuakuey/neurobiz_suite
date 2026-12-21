<?php

namespace App\Models;

use Database\Factories\NeuroPassEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NeuroPassEntry extends Model
{
    /** @use HasFactory<NeuroPassEntryFactory> */
    use HasFactory;

    protected $table = 'neuropass_entries';

    protected $fillable = [
        'name',
        'tool',
        'category',
        'status',
        'url',
        'username',
        'password',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'password' => 'encrypted',
            'notes' => 'encrypted',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(NeuroPassActivity::class, 'entry_id');
    }

    public function isActive(): bool
    {
        return $this->status !== 'inactivo';
    }
}
