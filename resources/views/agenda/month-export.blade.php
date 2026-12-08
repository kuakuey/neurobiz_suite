<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agenda {{ $monthLabel }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            color: #0f172a;
            font-family: "DejaVu Sans", sans-serif;
        }

        h1 {
            margin: 0;
            text-align: center;
            font-size: 18px;
            letter-spacing: 0.01em;
        }

        .meta {
            margin: 2px 0 8px;
            text-align: center;
            color: #64748b;
            font-size: 11px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        th {
            padding: 4px 0;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            font-size: 10px;
            font-weight: 600;
            text-align: center;
        }

        td {
            height: 26mm;
            padding: 3px 4px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }

        td.out { background: #f8fafc; }

        td.out .num { color: #94a3b8; }

        .num {
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }

        .event {
            margin-top: 2px;
            overflow: hidden;
            font-size: 8px;
            line-height: 1.25;
        }

        .dot {
            display: inline-block;
            width: 5px;
            height: 5px;
            margin-right: 2px;
            border-radius: 99px;
            vertical-align: middle;
        }

        .who { color: #64748b; }
    </style>
</head>
<body>
    <h1>{{ $monthLabel }}</h1>
    <p class="meta">{{ $calendarName }}</p>

    <table>
        <thead>
            <tr>
                @foreach ($weekdays as $weekday)
                    <th>{{ $weekday }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($weeks as $week)
                <tr>
                    @foreach ($week as $day)
                        <td class="{{ $day['inMonth'] ? '' : 'out' }}">
                            <div class="num">{{ $day['number'] }}</div>
                            @foreach ($day['meetings'] as $meeting)
                                <div class="event">
                                    <span class="dot" style="background: {{ $meeting['color'] }}"></span>
                                    <strong>{{ $meeting['time'] }}</strong>
                                    {{ $meeting['title'] }}
                                    @if ($meeting['person'])
                                        <span class="who">· {{ $meeting['person'] }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
