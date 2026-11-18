{{-- Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Weekly timetable · AttendChain</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f5f6fa; color: #17233c; font: 15px system-ui, sans-serif; }
        header { background: #152644; color: #fff; padding: 1rem clamp(1rem, 4vw, 3rem); font-weight: 700; }
        main { max-width: 1480px; margin: auto; padding: clamp(1rem, 4vw, 3rem); }
        h1 { margin: 0 0 .4rem; font-size: clamp(1.8rem, 4vw, 2.5rem); letter-spacing: -.04em; }
        h2 { margin: 0; font-size: 1.15rem; }
        .muted { color: #475569; }
        .filters { display: flex; align-items: end; flex-wrap: wrap; gap: 1rem; padding: 1rem; margin: 1.5rem 0; background: #fff; border: 1px solid #dce3ee; border-radius: .75rem; }
        label { display: grid; gap: .35rem; flex: 1 1 10rem; font-weight: 650; }
        select, button { min-height: 2.65rem; border-radius: .4rem; padding: .4rem .7rem; font: inherit; }
        select { width: 100%; border: 1px solid #a4b2c7; color: inherit; background: #fff; }
        button { border: 0; background: #1d4ed8; color: white; font-weight: 650; cursor: pointer; }
        .section-title { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .65rem; margin-bottom: .8rem; }
        .status { background: #e1e9f9; border-radius: 1rem; padding: .25rem .65rem; font-size: .82rem; }
        .empty { background: #fff; padding: 1rem; border: 1px solid #dce3ee; border-radius: .75rem; }
        .matrix { background: #fff; border: 1px solid #dce3ee; border-radius: .75rem; overflow: auto; }
        table { width: 100%; min-width: 850px; table-layout: fixed; border-collapse: collapse; }
        th, td { border: 1px solid #e3e8f0; padding: .4rem; }
        thead th { padding: .7rem .4rem; background: #edf2fa; text-align: left; }
        th.time { width: 4.5rem; font-variant-numeric: tabular-nums; }
        tbody th { background: #fafbfe; font-weight: 500; font-size: .8rem; }
        tbody td { height: 2.2rem; vertical-align: top; }
        .slot { border-left: 4px solid #2856ae; background: #e8effe; padding: .5rem; }
        .slot.tutorial { border-left-color: #0e766e; background: #e2f3f0; }
        .slot.practical { border-left-color: #9a4e0e; background: #fff0dd; }
        .slot strong, .slot span, .slot small { display: block; overflow-wrap: anywhere; }
        .slot span { font-size: .78rem; margin: .2rem 0; }
        .slot small { font-size: .76rem; }
        :focus-visible { outline: 3px solid #2456c1; outline-offset: 3px; }
    </style>
</head>
<body>
<header>AttendChain</header>
<main>
    <h1>Weekly timetable</h1>
    <a href="{{ route('timetable.staffing', ['term' => $term?->code]) }}">Course staffing</a>
    <form class="filters" method="get" action="{{ route('timetable.index') }}">
        <label>Academic term
            <select name="term" onchange="this.form.elements.level.value=''; this.form.elements.group.value=''; this.form.requestSubmit()">
                @forelse ($terms as $option)
                    <option value="{{ $option->code }}" @selected($term?->id === $option->id)>{{ $option->code }}</option>
                @empty
                    <option value="">No terms</option>
                @endforelse
            </select>
        </label>
        <label>Academic level
            <select name="level" onchange="this.form.elements.group.value=''; this.form.requestSubmit()">
                @forelse ($levels as $option)
                    <option value="{{ $option->id }}" @selected($level?->id === $option->id)>
                        {{ \App\Support\AcademicCode::forLevel($option) }}
                    </option>
                @empty
                    <option value="">No levels for this term</option>
                @endforelse
            </select>
        </label>
        <label>Academic group
            <select name="group" onchange="this.form.requestSubmit()">
                @forelse ($groups as $option)
                    <option value="{{ $option->id }}" @selected($group?->id === $option->id)>
                        Group {{ $option->group_number }} · {{ $option->cohort->intake_code }}
                    </option>
                @empty
                    <option value="">No groups for this level</option>
                @endforelse
            </select>
        </label>
        <button type="submit">Show timetable</button>
    </form>

    @if ($group !== null)
        <div class="section-title">
            <h2>{{ \App\Support\AcademicCode::groupForLevel($level, $group->group_number) }}</h2>
            @if ($draft !== null)
                <span class="status">{{ ucfirst($draft->status) }} · Version {{ $draft->version }}</span>
            @endif
        </div>
    @endif

    @if ($term === null || $group === null)
        <p class="empty">No academic group is available for this selection.</p>
    @elseif ($draft === null)
        <p class="empty">No timetable has been generated for this term yet.</p>
    @elseif ($cells === [])
        <p class="empty">This group has no scheduled classes in this timetable version.</p>
    @else
        <div class="matrix" tabindex="0" role="region" aria-label="Weekly timetable grid">
            <table aria-label="Scheduled classes by day and time">
                <thead>
                <tr>
                    <th class="time" scope="col">Time</th>
                    @foreach ($days as $day)
                        <th scope="col">{{ $day }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $start => $row)
                    <tr>
                        <th scope="row">{{ sprintf('%02d:%02d', intdiv($start, 60), $start % 60) }}</th>
                        @foreach ($row as $cell)
                            @if ($cell === null)
                                <td></td>
                            @else
                                @php
                                    $slot = $cell['slot'];
                                    $class = $slot->class;
                                    $course = $class->courseOffering->course;
                                @endphp
                                <td class="slot {{ $class->class_type }}" rowspan="{{ $cell['span'] }}">
                                    <strong>{{ $course->code }}</strong>
                                    <span>{{ $course->name }}</span>
                                    <small>{{ ucfirst($class->class_type) }} · {{ $slot->venue->code }}</small>
                                    <small>{{ substr($slot->start_time, 0, 5) }}–{{ substr($slot->end_time, 0, 5) }}</small>
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</main>
</body>
</html>
