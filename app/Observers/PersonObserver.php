<?php

namespace App\Observers;

use App\Models\Person;
use App\Services\DealService;
use App\Services\EventDispatcher;

class PersonObserver
{
    public function __construct(
        private EventDispatcher $dispatcher,
        private DealService $deals,
    ) {
    }

    public bool $afterCommit = false;

    public function created(Person $person): void
    {
        $this->dispatcher->dispatch('person.created', $this->payload($person));
        $this->deals->ensureLeadDeal($person);
    }

    public function updated(Person $person): void
    {
        $this->dispatcher->dispatch('person.updated', $this->payload($person));

        if ($person->wasChanged('owner_id')) {
            $person->deals()->update(['owner_id' => $person->owner_id]);
        }

        if ($person->wasChanged('name')) {
            $person->deals()
                ->where('title', $person->getOriginal('name'))
                ->update(['title' => $person->name]);
        }
    }

    private function payload(Person $person): array
    {
        return [
            'person' => [
                'id' => $person->id,
                'name' => $person->name,
                'phone_e164' => $person->phone_e164,
                'email' => $person->email,
                'source' => $person->source,
                'owner_id' => $person->owner_id,
            ],
        ];
    }
}
