<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function people(): HasMany
    {
        return $this->hasMany(Person::class, 'owner_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'owner_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function calendars(): HasMany
    {
        return $this->hasMany(Calendar::class);
    }

    public function bookingLinks(): HasMany
    {
        return $this->hasMany(BookingLink::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    public function specialEvents(): HasMany
    {
        return $this->hasMany(SpecialEvent::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isColaborador(): bool
    {
        return $this->role === Role::Colaborador;
    }

    public function isEquipo(): bool
    {
        return $this->role === Role::Equipo;
    }

    public function canManageSettings(): bool
    {
        return $this->role?->canManageSettings() ?? false;
    }

    public function canEditAnyCrm(): bool
    {
        return $this->role?->canEditAnyRecord() ?? false;
    }

    public function canEditAnyAgenda(): bool
    {
        return $this->role?->canEditAnyRecord() ?? false;
    }

    public function canViewUnassignedLeads(): bool
    {
        return $this->role?->canViewUnassignedLeads() ?? false;
    }

    public function canEditPerson(Person $person): bool
    {
        return $this->canEditAnyCrm() || (int) $person->owner_id === (int) $this->id;
    }

    public function canViewPerson(Person $person): bool
    {
        return $this->canEditPerson($person);
    }

    public function canEditDeal(Deal $deal): bool
    {
        return $this->canEditAnyCrm() || (int) $deal->owner_id === (int) $this->id;
    }

    public function canViewDeal(Deal $deal): bool
    {
        return $this->canEditDeal($deal);
    }

    public function canEditOrganization(Organization $organization): bool
    {
        return $this->canEditAnyCrm() || (int) $organization->owner_id === (int) $this->id;
    }

    public function canViewOrganization(Organization $organization): bool
    {
        return $this->canEditOrganization($organization);
    }

    public function canEditCalendar(Calendar $calendar): bool
    {
        return (int) $calendar->user_id === (int) $this->id;
    }

    public function canDeleteCalendar(): bool
    {
        return $this->isAdmin();
    }

    public function canEditBookingLink(BookingLink $link): bool
    {
        return (int) $link->user_id === (int) $this->id;
    }

    public function canEditMeeting(Meeting $meeting): bool
    {
        if ($this->canEditAnyAgenda()) {
            return true;
        }

        if ((int) $meeting->user_id === (int) $this->id) {
            return true;
        }

        return $meeting->guests()
            ->where(function ($query) {
                $query->where('user_id', $this->id)
                    ->orWhere('email', strtolower((string) $this->email));
            })
            ->exists();
    }

    public function limitToOwnedCrm(Builder $query, string $ownerColumn = 'owner_id'): Builder
    {
        if ($this->canEditAnyCrm()) {
            return $query;
        }

        return $query->where($ownerColumn, $this->id);
    }
}
