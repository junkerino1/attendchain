<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Models\Course;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Faculty;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Timetable\CourseOfferingSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    /** List term codes newest first, using calendar dates rather than code ordering. */
    public function getTermCode(): JsonResponse
    {
        return response()->json([
            'message' => 'Term codes retrieved successfully.',
            'term_codes' => AcademicTerm::orderByDesc('start_date')->orderBy('code')->pluck('code'),
        ]);
    }

    /** List distinct academic-level codes, optionally owned by a faculty. */
    public function getAcademicLevel(Request $request): JsonResponse
    {
        $input = $request->validate([
            'faculty' => ['sometimes', 'required', 'string', 'max:20', 'exists:faculties,code'],
        ]);
        $query = AcademicLevel::with('programme:id,code');
        if (isset($input['faculty'])) {
            $query->whereHas('programme.faculty', fn ($faculty) => $faculty->where('code', $input['faculty']));
        }

        return response()->json([
            'message' => 'Academic levels retrieved successfully.',
            'academic_levels' => $query->get()->map(fn (AcademicLevel $level) => AcademicCode::forLevel($level))
                ->unique()->sort(SORT_NATURAL)->values(),
        ]);
    }

    /** Return only the faculty fields needed by selection dropdowns. */
    public function faculties(): JsonResponse
    {
        return response()->json([
            'message' => 'Faculties retrieved successfully.',
            'faculties' => Faculty::orderBy('name')->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /** List group choices for the admin timetable filters. Faculty follows the programme. */
    public function academicGroups(Request $request): JsonResponse
    {
        $input = $request->validate([
            'term' => ['sometimes', 'required', 'string', 'max:30', 'exists:academic_terms,code'],
            'faculty' => ['sometimes', 'required', 'string', 'max:20', 'exists:faculties,code'],
            'academic_group' => ['sometimes', 'required', 'string', 'max:60'],
        ]);
        $query = AcademicGroup::with(['academicTerm', 'academicLevel.programme.faculty']);
        if (isset($input['term'])) {
            $query->whereHas('academicTerm', fn ($term) => $term->where('code', $input['term']));
        }
        if (isset($input['faculty'])) {
            $query->whereHas('academicLevel.programme.faculty', fn ($faculty) => $faculty->where('code', $input['faculty']));
        }
        $groups = $query->get()->map(function (AcademicGroup $group): array {
            $level = $group->academicLevel;
            return [
                'academic_group' => AcademicCode::groupForLevel($level, $group->group_number),
                'term' => $group->academicTerm->code,
                'faculty' => $level->programme->faculty->code,
            ];
        });
        if (isset($input['academic_group'])) {
            $groups = $groups->filter(fn ($group) => strtoupper($group['academic_group']) === strtoupper($input['academic_group']));
        }

        // A displayed code can cover multiple cohorts; offer that filter choice once.
        $groups = $groups->unique(fn ($group) => json_encode($group))
            ->sortBy(fn ($group) => [$group['term'], $group['faculty'], $group['academic_group']])->values();

        return response()->json(['message' => 'Academic groups retrieved successfully.', 'academic_groups' => $groups]);
    }

    public function tutors(?string $faculty_code = null): JsonResponse
    {
        $query = Tutor::with(['faculty:id,code,name', 'user:id,name'])->orderBy('staff_number');
        if ($faculty_code !== null) {
            $query->whereHas('faculty', fn ($faculty) => $faculty->where('code', $faculty_code));
        }

        return response()->json(['message' => 'Tutors retrieved successfully.', 'tutors' => $query->get(['id', 'user_id', 'staff_number', 'faculty_id'])]);
    }

    /** List courses, with the lecture tutor's name for an optional selected term. */
    public function courses(Request $request): JsonResponse
    {
        $input = $request->validate([
            'faculty' => ['sometimes', 'required', 'string', 'max:20', 'exists:faculties,code'],
            'term' => ['sometimes', 'required', 'string', 'max:30', 'exists:academic_terms,code'],
        ]);
        $query = Course::with('faculty:id,code,name')->orderBy('code');
        if (isset($input['faculty'])) {
            $query->whereHas('faculty', fn ($faculty) => $faculty->where('code', $input['faculty']));
        }

        if (isset($input['term'])) {
            // Load lecture assignments in batches; tutorials and practicals do not identify the lecturer.
            // Count distinct members of the offering's class groups in this term.
            // The same student can attend a lecture, tutorial and practical, but counts only once.
            $studentCounts = DB::table('course_offerings as offerings')
                ->join('academic_terms as terms', 'terms.id', '=', 'offerings.academic_term_id')
                ->join('classes', 'classes.course_offering_id', '=', 'offerings.id')
                ->join('class_groups', 'class_groups.class_id', '=', 'classes.id')
                ->join('student_group as memberships', 'memberships.academic_group_id', '=', 'class_groups.academic_group_id')
                ->whereColumn('memberships.academic_term_id', 'offerings.academic_term_id')
                ->where('terms.code', $input['term'])
                ->groupBy('offerings.course_id')
                ->selectRaw('offerings.course_id, COUNT(DISTINCT memberships.student_id) as total_students');
            $query->leftJoinSub($studentCounts, 'enrollment_counts', 'enrollment_counts.course_id', '=', 'courses.id')
                ->select('courses.*')->selectRaw('COALESCE(enrollment_counts.total_students, 0) as total_students');

            $query->with(['courseOfferings' => fn ($offerings) => $offerings
                ->whereHas('academicTerm', fn ($term) => $term->where('code', $input['term']))
                ->orderBy('id')
                ->with(['classes' => fn ($classes) => $classes->where('class_type', 'lecture')
                    ->orderBy('id')->with('tutor.user:id,name')])]);
        }

        $courses = $query->get()->map(function (Course $course) use ($input): array {
            // Without a term, leave the name empty rather than mixing assignments across semesters.
            // Multiple offerings use the first assigned lecture in offering/class ID order.
            $lecture = isset($input['term']) ? $course->courseOfferings
                ->flatMap(fn ($offering) => $offering->classes)
                ->first(fn ($class) => $class->tutor !== null) : null;
            $data = $course->toArray();
            unset($data['course_offerings']);
            $data['lecturer'] = $lecture?->tutor?->name;
            $data['total_students'] = isset($input['term']) ? (int) $course->total_students : null;

            return $data;
        });

        return response()->json(['message' => 'Courses retrieved successfully.', 'courses' => $courses]);
    }

    public function storeTutor(Request $request): JsonResponse
    {
        $input = $request->validate([
            'staff_number' => ['required', 'string', 'max:30', 'unique:tutors,staff_number'],
            'faculty_code' => ['required', 'string', 'exists:faculties,code'],
            'user_id' => ['nullable', 'integer', 'unique:tutors,user_id', 'exists:users,id,role,tutor'],
            'name' => ['required_without:user_id', 'nullable', 'string', 'max:255'],
        ]);
        $input['faculty_id'] = Faculty::where('code', $input['faculty_code'])->firstOrFail()->id;
        $tutor = DB::transaction(function () use ($input): Tutor {
            if (! isset($input['user_id'])) {
                // Preserve the name for a tutor who has yet to receive a login.
                $user = User::create([
                    'name' => $input['name'],
                    'email' => 'tutor-'.bin2hex(random_bytes(16)).'@profiles.invalid',
                ]);
                $user->forceFill(['role' => 'tutor', 'status' => 'pending'])->save();
                $input['user_id'] = $user->id;
            }
            unset($input['faculty_code'], $input['name']);

            return Tutor::create($input);
        });

        return response()->json(['message' => 'Tutor created successfully.', 'tutor' => $tutor], 201);
    }

    /** Create a course and its required, fully staffed term offering in one transaction. */
    public function storeCourse(Request $request, CourseOfferingSetup $setup): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:courses,code'],
            'faculty_code' => ['required', 'string', 'max:20', 'exists:faculties,code'],
            'name' => ['required', 'string', 'max:255'],
            'offering' => ['required', 'array'],
        ]);
        $data = DB::transaction(function () use ($input, $setup): array {
            $course = Course::create(['code' => $input['code'], 'name' => $input['name'],
                'faculty_id' => Faculty::where('code', $input['faculty_code'])->firstOrFail()->id]);
            $offering = $setup->create($course, $input['offering'], true);

            return ['course' => $course->load('faculty:id,code,name'),
                'offering' => $setup->response($offering)];
        });

        return response()->json(['message' => 'Course created successfully.'] + $data, 201);
    }
}
