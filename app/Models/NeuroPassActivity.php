<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NeuroPassActivity extends Model
{
    public $timestamps = false;

    protected $table = 'neuropass_activities';

    protected $fillable = [
        'entry_id',
        'user_id',
        'action',
        'entry_name',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(NeuroPassEntry::class, 'entry_id');
    }

    public function message(): string
    {
        return match ($this->action) {
            'created' => 'Se agregó '.$this->entry_name,
            'password_updated' => 'Se actualizó la contraseña de '.$this->entry_name,
            'deleted' => 'Se eliminó '.$this->entry_name,
            default => 'Se actualizó '.$this->entry_name,
        };
    }
}
