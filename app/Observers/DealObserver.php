<?php

namespace App\Observers;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Stage;
use App\Services\EventDispatcher;

class DealObserver
{
    public bool $afterCommit = false;

    public function __construct(
        private EventDispatcher $dispatcher,
    ) {
    }

    public function created(Deal $deal): void
    {
        $deal->loadMissing(['person', 'stage', 'offering', 'owner']);
        $deal->person?->syncContactType();
        $this->dispatcher->dispatch('deal.created', $this->payload($deal));
    }

    public function updated(Deal $deal): void
    {
        $deal->loadMissing(['person', 'stage', 'offering', 'owner']);

        if ($deal->wasChanged('stage_id')) {
            $deal->person?->syncContactType();
            $this->recordStageChange($deal);
            $this->dispatcher->dispatch('deal.stage_changed', $this->payload($deal) + [
                'previous_stage_id' => $deal->getOriginal('stage_id'),
            ]);
        }

        if ($deal->wasChanged('status') && $deal->status === 'won') {
            $this->dispatcher->dispatch('deal.won', $this->payload($deal));
        }

        if ($deal->wasChanged('status') && $deal->status === 'lost') {
            $this->dispatcher->dispatch('deal.lost', $this->payload($deal));
        }

        if ($deal->wasChanged('owner_id') && $deal->person && $deal->person->owner_id !== $deal->owner_id) {
            $deal->person->update(['owner_id' => $deal->owner_id]);
        }
    }

    private function recordStageChange(Deal $deal): void
    {
        $from = Stage::query()->find($deal->getOriginal('stage_id'))?->name ?: 'Sin etapa';
        $to = Stage::query()->find($deal->stage_id)?->name ?: 'Sin etapa';

        Activity::query()->create([
            'person_id' => $deal->person_id,
            'deal_id' => $deal->id,
            'user_id' => auth()->id(),
            'type' => 'pipeline',
            'title' => $from.' → '.$to,
            'body' => 'La oportunidad «'.$deal->title.'» pasó de '.$from.' a '.$to.'.',
            'is_done' => true,
            'done_at' => now(),
        ]);
    }

    private function payload(Deal $deal): array
    {
        return [
            'deal' => [
                'id' => $deal->id,
                'title' => $deal->title,
                'status' => $deal->status,
                'amount' => $deal->amount,
                'stage' => $deal->stage?->slug,
                'stage_name' => $deal->stage?->name,
                'offering' => $deal->offering?->slug,
                'person_id' => $deal->person_id,
                'organization_id' => $deal->organization_id,
                'owner_id' => $deal->owner_id,
            ],
            'person' => $deal->person ? [
                'id' => $deal->person->id,
                'name' => $deal->person->name,
                'phone_e164' => $deal->person->phone_e164,
                'email' => $deal->person->email,
            ] : null,
        ];
    }
}
