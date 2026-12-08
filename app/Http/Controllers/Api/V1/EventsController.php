<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventsController extends Controller
{
    /**
     * Agenda: reuniones programadas de ahora en adelante.
     * Acepta los mismos filtros que /events (from, to, calendar_id, status).
     */
    public function agendas(Request $request): JsonResponse
    {
        if (! $request->filled('from')) {
            $request->merge(['from' => now()->toIso8601String()]);
        }

        if (! $request->filled('status')) {
            $request->merge(['status' => 'scheduled']);
        }

        return $this->index($request);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'calendar_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:scheduled,completed,cancelled'],
        ]);

        $user = $request->user();

        $query = Meeting::query()
            ->with(['calendar:id,name,color,timezone', 'person:id,name', 'organizer:id,name,email']);

        if (! $user->canEditAnyAgenda()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('guests', function ($guests) use ($user) {
                        $guests->where('user_id', $user->id)
                            ->orWhere('email', strtolower((string) $user->email));
                    });
            });
        }

        $events = $query
            ->when($data['calendar_id'] ?? null, fn ($q, $calendarId) => $q->where('calendar_id', $calendarId))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('starts_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('starts_at', '<=', $to))
            ->orderBy('starts_at')
            ->limit(100)
            ->get()
            ->map(fn (Meeting $meeting) => $this->serialize($meeting));

        return response()->json(['data' => $events]);
    }

    public function show(Request $request, Meeting $meeting): JsonResponse
    {
        abort_unless($request->user()->canEditMeeting($meeting), 404);

        $meeting->load(['calendar:id,name,color,timezone', 'person:id,name', 'organizer:id,name,email', 'guests']);

        return response()->json([
            'data' => $this->serialize($meeting, detailed: true),
            'verified' => true,
        ]);
    }

    private function serialize(Meeting $meeting, bool $detailed = false): array
    {
        $payload = [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'status' => $meeting->status instanceof MeetingStatus
                ? $meeting->status->value
                : (string) $meeting->status,
            'kind' => $meeting->kind,
            'timezone' => $meeting->timezone,
            'starts_at' => optional($meeting->starts_at)?->toIso8601String(),
            'ends_at' => optional($meeting->ends_at)?->toIso8601String(),
            'location' => $meeting->location,
            'calendar_id' => $meeting->calendar_id,
            'calendar' => $meeting->calendar ? [
                'id' => $meeting->calendar->id,
                'name' => $meeting->calendar->name,
                'color' => $meeting->calendar->swatch(),
            ] : null,
            'person_id' => $meeting->person_id,
            'person' => $meeting->person ? [
                'id' => $meeting->person->id,
                'name' => $meeting->person->name,
            ] : null,
            'organizer' => $meeting->organizer ? [
                'id' => $meeting->organizer->id,
                'name' => $meeting->organizer->name,
                'email' => $meeting->organizer->email,
            ] : null,
        ];

        if ($detailed) {
            $payload['description'] = $meeting->description;
            $payload['guest_note'] = $meeting->guest_note;
            $payload['source'] = $meeting->source;
            $payload['guests'] = $meeting->guests->map(fn ($guest) => [
                'id' => $guest->id,
                'name' => $guest->name,
                'email' => $guest->email,
                'status' => $guest->status?->value ?? $guest->status,
            ])->values();
        }

        return $payload;
    }
}
