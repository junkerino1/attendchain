<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Course staffing · AttendChain</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f5f6fa; color: #17233c; font: 15px system-ui, sans-serif; }
        header { background: #152644; color: white; padding: 1rem clamp(1rem, 4vw, 3rem); font-weight: 700; }
        main { max-width: 1080px; margin: auto; padding: clamp(1rem, 4vw, 3rem); }
        a { color: #1d4ed8; }
        h1 { margin: .5rem 0 1rem; }
        form { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-bottom: 1.5rem; }
        select, button { font: inherit; padding: .45rem .7rem; border-radius: .35rem; border: 1px solid #a4b2c7; }
        button { background: #1d4ed8; color: white; border-color: #1d4ed8; }
        details { background: white; border: 1px solid #dce3ee; border-radius: .6rem; margin-bottom: .75rem; padding: 1rem; }
        summary { cursor: pointer; font-weight: 700; }
        .status { display: inline-block; margin-left: .35rem; padding: .2rem .55rem; border-radius: 1rem; font-size: .8rem; color: #713f12; background: #fef3c7; }
        .ready { color: #14532d; background: #dcfce7; }
        .table { overflow: auto; }
        table { border-collapse: collapse; width: 100%; min-width: 480px; text-align: left; }
        td, th { padding: .55rem; border-bottom: 1px solid #e3e8f0; }
        .meta { color: #475569; }
        .editor { background: #f8fafc; border: 1px solid #dce3ee; border-radius: .5rem; padding: 1rem; margin: 1rem 0; }
        .editor h2 { margin: 0 0 .65rem; font-size: 1.05rem; }
        .editor form { margin-bottom: .8rem; align-items: end; }
        .field { display: grid; gap: .3rem; }
        input[type=password] { font: inherit; padding: .45rem .7rem; border: 1px solid #a4b2c7; border-radius: .35rem; width: min(100%, 23rem); }
        fieldset { min-width: 0; width: 100%; padding: .6rem .8rem; border: 1px solid #dce3ee; border-radius: .35rem; }
        .choices { display: flex; flex-wrap: wrap; gap: .5rem 1.2rem; }
        .choices label { display: inline-flex; align-items: center; gap: .3rem; }
        .notice:empty { display: none; }
        .notice { color: #166534; font-weight: 600; }
        .notice.error { color: #9f1239; }
        button:disabled { opacity: .55; cursor: wait; }
    </style>
</head>
<body>
<header>AttendChain</header>
<main>
    <a href="{{ route('timetable.index', ['term' => $term?->code]) }}">Back to weekly timetable</a>
    <h1>Course staffing</h1>
    <form method="get" action="{{ route('timetable.staffing') }}">
        <label for="term">Academic term</label>
        <select id="term" name="term">
            @forelse ($terms as $option)
                <option value="{{ $option->code }}" @selected($term?->id === $option->id)>{{ $option->code }}</option>
            @empty
                <option value="">No terms</option>
            @endforelse
        </select>
        <button type="submit">Show staffing</button>
    </form>

    @if ($offerings->isNotEmpty())
        <div class="editor">
            <label class="field" for="staff-token">Staffing API token
                <input id="staff-token" type="password" autocomplete="off" spellcheck="false" aria-describedby="staff-token-help">
            </label>
            <p id="staff-token-help" class="meta">Enter your TIMETABLE_API_TOKEN to save changes. It stays on this page until you leave or refresh.</p>
            <noscript>Enable JavaScript to make staffing changes from this page.</noscript>
        </div>
    @endif

    @if ($tutors->isNotEmpty())
        <section class="editor" data-eligibility-editor>
            <h2>Assign a course to a tutor</h2>
            <form method="post" action="{{ url('/api/tutor/eligibility') }}" data-staff-action="eligibility">
                <label class="field">tutor
                    <select name="tutor_id" required>
                        <option value="">Select a tutor</option>
                        @foreach ($tutors as $tutor)
                            <option value="{{ $tutor->id }}" data-tutor-number="{{ $tutor->staff_number }}">{{ $tutor->name }} · {{ $tutor->staff_number }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">Course
                    <select name="course_id">
                        <option value="">Select a course</option>
                        @foreach ($offerings->unique('course_id') as $offering)
                            <option value="{{ $offering->course_id }}" data-course-code="{{ $offering->course->code }}">{{ $offering->course->code }} · {{ $offering->course->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" data-list-eligibility>View eligible courses</button>
                <button type="submit">Assign course</button>
            </form>
            <p class="notice" role="status" tabindex="-1"></p>
        </section>
    @endif

    @forelse ($offerings as $offering)
        @php
            $issue = $issues[$offering->id];
            $eligible = $offering->course->eligibletutors->sortBy('name');
            $lectures = $offering->classes->where('class_type', 'lecture');
            $sections = $offering->classes->whereIn('class_type', ['tutorial', 'practical']);
            $confirmed = $offering->staff_assigned_at !== null;
            $assignedLecturer = $confirmed ? $lectures->first()?->tutor_id : null;
        @endphp
        <details data-offering="{{ $offering->id }}" data-course="{{ $offering->course_id }}">
            <summary>
                {{ $offering->course->code }} · {{ $offering->course->name }}
                <span class="status {{ $issue === null ? 'ready' : '' }}">{{ $issue === null ? 'Ready' : 'Needs assignment' }}</span>
            </summary>
            <p class="meta">Course ID {{ $offering->course_id }} · Offering ID {{ $offering->id }}</p>
            <p>Eligible tutors:
                {{ $offering->course->eligibletutors->map(fn ($tutor) => $tutor->name.' (#'.$tutor->id.')')->implode(', ') ?: 'None registered' }}
            </p>
            @if ($issue !== null)
                <p>{{ $issue }}</p>
            @endif
            <div class="editor">
                @if ($eligible->isNotEmpty() && $offering->classes->isNotEmpty())
                    <h2>Assign teaching staff</h2>
                    <form method="post" action="{{ url('/api/course/assign') }}" data-staff-action="assign">
                        <input type="hidden" name="offering_code" value="{{ $offering->offering_code }}">
                        @if ($lectures->isNotEmpty())
                            <label class="field">Lecturer
                                <select name="lecturer" required>
                                    <option value="">Select a lecturer</option>
                                    @foreach ($eligible as $tutor)
                                        <option value="{{ $tutor->id }}" @selected($assignedLecturer === $tutor->id)>{{ $tutor->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <p>Automatic distribution</p>
                        @if ($sections->isNotEmpty())
                            <fieldset data-auto-tutors>
                                <legend>Eligible tutor pool (optional)</legend>
                                <div class="choices">
                                    @foreach ($eligible as $tutor)
                                        <label>
                                            <input type="checkbox" name="tutors[]" value="{{ $tutor->id }}">
                                            {{ $tutor->name }}
                                        </label>
                                    @endforeach
                                </div>
                                <p class="meta">Leave all unchecked to use the eligible tutor list. AttendChain balances weekly meetings across the pool.</p>
                            </fieldset>
                        @endif
                        <button type="submit">Save automatic assignment</button>
                    </form>
                    @if ($sections->isNotEmpty())
                        <h2>Manual assignment</h2>
                        <p class="meta">Save one group at a time. Matching tutorials and practicals move together. Confirm an unassigned offering with automatic distribution first.</p>
                        @foreach ($sections->filter(fn ($class) => $class->academicGroups->count() === 1)->groupBy(fn ($class) => $class->academicGroups->first()->id) as $bundle)
                            @php
                                $class = $bundle->first();
                                $group = $class->academicGroups->first();
                                $level = $group->academicLevel;
                                $currentTutor = $bundle->pluck('tutor_id')->unique()->count() === 1 ? $class->tutor_id : null;
                            @endphp
                            <form method="post" action="{{ url('/api/class/assign') }}" data-staff-action="manual">
                                <input type="hidden" name="class_id" value="{{ $class->id }}">
                                <label class="field">{{ $level->programme->code }}{{ $level->year_number }}S{{ $level->semester_number }}G{{ $group->group_number }} · {{ $group->cohort?->intake_code }}
                                    <select name="tutor_id" required>
                                        <option value="">Select a tutor</option>
                                        @foreach ($eligible as $tutor)
                                            <option value="{{ $tutor->id }}" @selected($currentTutor === $tutor->id)>{{ $tutor->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button type="submit">Save group tutor</button>
                            </form>
                        @endforeach
                    @endif
                @elseif ($offering->classes->isNotEmpty())
                    <p>Assign this course to a tutor above to start staffing the offering.</p>
                @endif
                <p class="notice" role="status" tabindex="-1"></p>
            </div>
            @if ($offering->classes->isNotEmpty())
                <div class="table">
                    <table>
                        <thead><tr><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Groups</th><th scope="col">Assigned staff</th></tr></thead>
                        <tbody>
                        @foreach ($offering->classes as $class)
                            <tr>
                                <td>{{ $class->class_code }}</td>
                                <td>{{ ucfirst($class->class_type) }}</td>
                                <td>{{ $class->academicGroups->map(fn ($group) => $group->academicLevel->programme->code.$group->academicLevel->year_number.'S'.$group->academicLevel->semester_number.'G'.$group->group_number)->implode(', ') }}</td>
                                <td>{{ $offering->staff_assigned_at ? ($class->tutor?->name ?? 'Unassigned') : 'Unconfirmed' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </details>
    @empty
        <p>No course offerings are available for this term.</p>
    @endforelse
</main>
<script src="{{ asset('js/course-staffing.js') }}" defer></script>
</body>
</html>
