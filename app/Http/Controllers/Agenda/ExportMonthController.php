<?php

namespace App\Http\Controllers\Agenda;

use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\Calendar;
use App\Models\Meeting;
use App\Models\SpecialEvent;
use App\Services\Agenda\AgendaProvisioner;
use App\Support\AgendaLabels;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class ExportMonthController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $month = (string) $request->query('month', '');
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1, 404);

        $sheet = $this->sheet($request, $month);

        $html = view('agenda.month-export', $sheet)->render();

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="agenda-'.$month.'.pdf"',
        ]);
    }

    public function sheet(Request $request, string $month): array
    {
        $calendars = Calendar::query()->orderBy('name')->get();
        $calendarId = $this->calendarId($calendars, (string) $request->query('calendar', 'all'));
        $calendar = $calendarId ? $calendars->firstWhere('id', $calendarId) : null;
        $timezone = $calendar?->timezone
            ?: $calendars->firstWhere('user_id', $request->user()->id)?->timezone
            ?: $calendars->first()?->timezone
            ?: AgendaProvisioner::DEFAULT_TIMEZONE;

        $cursor = Carbon::parse($month.'-01', $timezone);
        $gridStart = $cursor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $gridStart->copy()->addDays(42);

        $meetings = Meeting::query()
            ->with(['calendar', 'person'])
            ->where('status', '!=', MeetingStatus::Cancelled->value)
            ->when($calendarId, fn ($query) => $query->where('calendar_id', $calendarId))
            ->where('starts_at', '<', $gridEnd->copy()->utc())
            ->where('ends_at', '>', $gridStart->copy()->utc())
            ->orderBy('starts_at')
            ->get();

        $byDay = [];
        foreach ($meetings as $meeting) {
            $byDay[$meeting->starts_at->copy()->timezone($timezone)->toDateString()][] = [
                'time' => $meeting->starts_at->copy()->timezone($timezone)->format('H:i'),
                'title' => $meeting->title,
                'person' => $meeting->person?->name,
                'color' => $meeting->calendar?->swatch() ?? '#0f766e',
            ];
        }

        $specials = SpecialEvent::query()
            ->where('starts_at', '>=', $gridStart->copy()->utc())
            ->where('starts_at', '<', $gridEnd->copy()->utc())
            ->orderBy('starts_at')
            ->get();
        foreach ($specials as $event) {
            $start = $event->localStart($timezone);
            $byDay[$start->toDateString()][] = [
                'time' => $start->format('H:i'),
                'title' => $event->title,
                'person' => null,
                'color' => SpecialEvent::SWATCH,
            ];
        }

        $weeks = [];
        for ($week = 0; $week < 6; $week++) {
            $days = [];
            for ($weekday = 0; $weekday < 7; $weekday++) {
                $day = $gridStart->copy()->addDays(($week * 7) + $weekday);
                $key = $day->toDateString();
                $days[] = [
                    'number' => $day->day,
                    'inMonth' => $day->month === $cursor->month,
                    'meetings' => collect($byDay[$key] ?? [])->sortBy('time')->values()->all(),
                ];
            }
            $weeks[] = $days;
        }

        $monthLabel = ucfirst(AgendaLabels::monthName((int) $cursor->month)).' '.$cursor->year;

        return [
            'monthLabel' => $monthLabel,
            'calendarName' => $calendar?->name ?? 'Todos los calendarios',
            'weekdays' => array_values(AgendaLabels::shortWeekdays()),
            'weeks' => $weeks,
        ];
    }

    private function calendarId(Collection $calendars, string $value): ?int
    {
        if ($value === '' || $value === 'all') {
            return null;
        }

        return $calendars->firstWhere('id', (int) $value)?->id;
    }
}
