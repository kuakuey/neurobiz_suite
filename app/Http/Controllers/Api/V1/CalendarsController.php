<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Calendar;
use App\Services\Agenda\AgendaProvisioner;
use App\Support\AgendaLabels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CalendarsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Calendar::query()
            ->withCount('meetings')
            ->orderBy('name');

        if (! $user->canEditAnyAgenda()) {
            $query->where('user_id', $user->id);
        }

        $calendars = $query->get()->map(fn (Calendar $calendar) => $this->serialize($calendar));

        return response()->json(['data' => $calendars]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'in:'.implode(',', array_keys(AgendaLabels::colors()))],
            'timezone' => ['nullable', 'timezone'],
            'is_active' => ['sometimes', 'boolean'],
            'buffer_before_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'buffer_after_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'min_notice_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'slot_interval_minutes' => ['sometimes', 'integer', 'in:15,20,30,60'],
            'max_meetings_per_day' => ['nullable', 'integer', 'min:1', 'max:24'],
            'hours' => ['sometimes', 'array'],
            'hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'hours.*.starts_at' => ['required', 'date_format:H:i'],
            'hours.*.ends_at' => ['required', 'date_format:H:i'],
        ]);

        $hours = array_key_exists('hours', $data)
            ? $data['hours']
            : collect(range(1, 5))->map(fn (int $weekday) => [
                'weekday' => $weekday,
                'starts_at' => '09:00',
                'ends_at' => '17:00',
            ])->all();

        foreach ($hours as $hour) {
            if ($hour['starts_at'] >= $hour['ends_at']) {
                throw ValidationException::withMessages([
                    'hours' => 'Cada día necesita una hora de fin posterior al inicio.',
                ]);
            }
        }

        $calendar = Calendar::query()->create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? '#7c3aed',
            'timezone' => $data['timezone'] ?? AgendaProvisioner::DEFAULT_TIMEZONE,
            'is_active' => $data['is_active'] ?? true,
            'buffer_before_minutes' => $data['buffer_before_minutes'] ?? 0,
            'buffer_after_minutes' => $data['buffer_after_minutes'] ?? 10,
            'min_notice_minutes' => $data['min_notice_minutes'] ?? 60,
            'slot_interval_minutes' => $data['slot_interval_minutes'] ?? 30,
            'max_meetings_per_day' => $data['max_meetings_per_day'] ?? null,
        ]);

        foreach ($hours as $hour) {
            $calendar->availabilities()->create([
                'weekday' => $hour['weekday'],
                'starts_at' => $hour['starts_at'],
                'ends_at' => $hour['ends_at'],
            ]);
        }

        $calendar->load(['availabilities', 'overrides']);
        $calendar->loadCount('meetings');

        return response()->json([
            'data' => $this->serialize($calendar, detailed: true),
        ], 201);
    }

    public function show(Request $request, Calendar $calendar): JsonResponse
    {
        $user = $request->user();
        $allowed = $user->canEditAnyAgenda() || $user->canEditCalendar($calendar);
        abort_unless($allowed, 404);

        $calendar->loadCount('meetings');
        $calendar->load(['availabilities', 'overrides']);

        return response()->json([
            'data' => $this->serialize($calendar, detailed: true),
            'verified' => true,
        ]);
    }

    private function serialize(Calendar $calendar, bool $detailed = false): array
    {
        $payload = [
            'id' => $calendar->id,
            'user_id' => $calendar->user_id,
            'name' => $calendar->name,
            'description' => $calendar->description,
            'color' => $calendar->swatch(),
            'timezone' => $calendar->timezone,
            'is_active' => (bool) $calendar->is_active,
            'meetings_count' => (int) ($calendar->meetings_count ?? 0),
        ];

        if ($detailed) {
            $payload['buffer_before_minutes'] = $calendar->buffer_before_minutes;
            $payload['buffer_after_minutes'] = $calendar->buffer_after_minutes;
            $payload['min_notice_minutes'] = $calendar->min_notice_minutes;
            $payload['slot_interval_minutes'] = $calendar->slot_interval_minutes;
            $payload['max_meetings_per_day'] = $calendar->max_meetings_per_day;
            $payload['availabilities'] = $calendar->availabilities;
            $payload['overrides'] = $calendar->overrides;
        }

        return $payload;
    }
}
