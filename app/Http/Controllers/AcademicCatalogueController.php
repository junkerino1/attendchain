<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Faculty;
use App\Models\Programme;
use App\Support\AcademicCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicCatalogueController extends Controller
{
    /** Programme structure is reusable: creates the programme, explicit academic levels, and curriculum links without cohorts, groups, or offerings. */
    public function programme(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z][A-Z0-9]*$/', 'unique:programmes,code'],
            'name' => ['required', 'string', 'max:255'],
            'faculty_code' => ['required', 'string', 'exists:faculties,code'],
            'academic_levels' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'academic_levels.*.year' => ['required', 'integer', 'between:1,10'],
            'academic_levels.*.semester' => ['required', 'integer', 'between:1,10'],
            'academic_levels.*.course_codes' => ['sometimes', 'array', 'list', 'max:100'],
            'academic_levels.*.course_codes.*' => ['required', 'string', 'exists:courses,code'],
            'term' => ['prohibited'],
            'intake_code' => ['prohibited'],
            'group_count' => ['prohibited'],
        ]);

        $seenLevels = [];
        $allCourseCodes = [];
        foreach ($input['academic_levels'] as $index => $levelInput) {
            $levelKey = $levelInput['year'].'-'.$levelInput['semester'];
            if (isset($seenLevels[$levelKey])) {
                throw ValidationException::withMessages([
                    "academic_levels.{$index}" => ["Duplicate academic level year {$levelInput['year']} semester {$levelInput['semester']}."],
                ]);
            }
            $seenLevels[$levelKey] = true;

            $courseCodes = $levelInput['course_codes'] ?? [];
            if (count($courseCodes) !== count(array_unique($courseCodes))) {
                throw ValidationException::withMessages([
                    "academic_levels.{$index}.course_codes" => ['Course codes within an academic level must be distinct.'],
                ]);
            }
            foreach ($courseCodes as $code) {
                $allCourseCodes[$code] = true;
            }
        }

        $programme = DB::transaction(function () use ($input, $allCourseCodes): Programme {
            $faculty = Faculty::where('code', $input['faculty_code'])->sole();
            $programme = Programme::create([
                'code' => $input['code'],
                'name' => $input['name'],
                'faculty_id' => $faculty->id,
            ]);

            $coursesByCode = $allCourseCodes === []
                ? collect()
                : Course::whereIn('code', array_keys($allCourseCodes))->get()->keyBy('code');

            foreach ($input['academic_levels'] as $levelInput) {
                $level = $programme->academicLevels()->create([
                    'year_number' => $levelInput['year'],
                    'semester_number' => $levelInput['semester'],
                ]);

                $courseCodes = $levelInput['course_codes'] ?? [];
                if ($courseCodes !== []) {
                    $attachments = [];
                    foreach ($courseCodes as $code) {
                        $attachments[$coursesByCode->get($code)->id] = ['requirement_type' => 'compulsory'];
                    }
                    $level->courses()->attach($attachments);
                }
            }

            return $programme->load([
                'faculty:id,code,name',
                'academicLevels' => fn ($levels) => $levels->orderBy('year_number')->orderBy('semester_number'),
                'academicLevels.programme',
                'academicLevels.courses' => fn ($courses) => $courses->orderBy('courses.code'),
            ]);
        });

        return response()->json([
            'message' => 'Programme and academic levels created successfully.',
            'programme' => [
                'id' => $programme->id,
                'code' => $programme->code,
                'name' => $programme->name,
                'faculty' => [
                    'code' => $programme->faculty->code,
                    'name' => $programme->faculty->name,
                ],
                'academic_levels' => $programme->academicLevels->map(fn (AcademicLevel $level) => [
                    'id' => $level->id,
                    'academic_level' => AcademicCode::forLevel($level),
                    'year' => $level->year_number,
                    'semester' => $level->semester_number,
                    'courses' => $level->courses->map(fn (Course $course) => [
                        'code' => $course->code,
                        'name' => $course->name,
                        'requirement_type' => $course->pivot->requirement_type,
                    ])->values(),
                ])->values(),
            ],
        ], 201);
    }

    /** Resolve public display codes centrally, including programme codes containing digits. */
    private function level(string $code): AcademicLevel
    {
        $level = AcademicLevel::with('programme')->get()->first(fn ($level) => AcademicCode::forLevel($level) === $code);
        abort_unless($level, 404, 'Academic level not found.');
        return $level;
    }

    /** Read the current catalogue curriculum, independent of any term. */
    public function curriculum(string $level): JsonResponse
    {
        $model = $this->level($level);
        return response()->json(['message' => 'Curriculum retrieved successfully.', 'academic_level' => $level,
            'courses' => $model->courses()->orderBy('courses.code')->get(['courses.code', 'courses.name'])->map(fn ($course) =>
                ['code' => $course->code, 'name' => $course->name, 'requirement_type' => $course->pivot->requirement_type])->values()]);
    }

    /** Replace the default curriculum only; existing offerings keep their own links and classes. */
    public function updateCurriculum(Request $request, string $level): JsonResponse
    {
        $input = $request->validate(['course_codes' => ['present', 'array', 'list', 'max:100'],
            'course_codes.*' => ['required', 'string', 'distinct', 'exists:courses,code'], 'term' => ['prohibited']]);
        $model = $this->level($level);
        DB::transaction(function () use ($model, $input) {
            Programme::whereKey($model->programme_id)->lockForUpdate()->firstOrFail();
            $links = Course::whereIn('code', $input['course_codes'])->pluck('id')->mapWithKeys(fn ($id) => [$id => ['requirement_type' => 'compulsory']])->all();
            $model->courses()->sync($links);
        });
        return response()->json(['message' => 'Curriculum updated successfully.', 'academic_level' => $level, 'course_codes' => $input['course_codes']]);
    }

    /** Validate course defaults, without preparing or changing any dated teaching arrangements. */
    private function courseInput(Request $request, bool $new): array
    {
        $rules = ['name' => ['required', 'string', 'max:255'], 'faculty_code' => ['required', 'string', 'exists:faculties,code'],
            'offering' => ['prohibited'], 'term' => ['prohibited'], 'academic_level' => ['prohibited'],
            'lecturer' => ['prohibited'], 'tutors' => ['prohibited']];
        $rules['code'] = $new ? ['required', 'string', 'max:30', 'unique:courses,code'] : ['prohibited'];
        foreach (['lecture', 'tutorial', 'practical'] as $type) $rules[$type.'_hours'] = ['required', 'numeric', 'between:0,4', 'multiple_of:0.5'];
        $input = $request->validate($rules);
        if ($input['lecture_hours'] + $input['tutorial_hours'] + $input['practical_hours'] <= 0) {
            throw ValidationException::withMessages(['hours' => ['At least one class duration must be greater than zero.']]);
        }
        $input['faculty_id'] = Faculty::where('code', $input['faculty_code'])->sole()->id;
        unset($input['faculty_code']);
        return $input;
    }

    /** Create defaults only; offerings and teaching staff are prepared in the term workflow. */
    public function course(Request $request): JsonResponse
    {
        $course = Course::create($this->courseInput($request, true));
        return response()->json(['message' => 'Course created successfully.', 'course' => $course->load('faculty:id,code,name')], 201);
    }

    /** Editing defaults never rewrites the duration of already-created classes. */
    public function updateCourse(Request $request, string $code): JsonResponse
    {
        $course = Course::where('code', $code)->firstOrFail();
        $course->update($this->courseInput($request, false));
        return response()->json(['message' => 'Course defaults updated successfully.', 'course' => $course->load('faculty:id,code,name')]);
    }
}
