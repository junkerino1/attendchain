<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\TeachingClass;
use App\Models\Tutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseEligibilityController extends Controller
{
    /** Both tabs edit the same pivot. Refuse revocation while a class still uses that eligibility. */
    private function update(Course $course, array $numbers, bool $replace): void
    {
        $ids = Tutor::whereIn('staff_number', $numbers)->pluck('id')->all();
        if ($replace) {
            $removed = $course->eligibletutors()->whereNotIn('tutors.id', $ids)->pluck('tutors.id');
            abort_if(TeachingClass::whereIn('tutor_id', $removed)->whereHas('courseOffering', fn ($q) => $q->where('course_id', $course->id))->exists(),
                409, 'Eligibility is used by existing class assignments. Reassign those classes before removing it.');
            $course->eligibletutors()->sync($ids);
        } else {
            $course->eligibletutors()->syncWithoutDetaching($ids);
        }
    }

    /** Add eligible tutors from the course tab without removing existing links. */
    public function append(Request $request): JsonResponse
    {
        return $this->course($request, null, false);
    }

    /** Save the course tab's full tutor selection, including an empty selection. */
    public function replace(Request $request, string $code): JsonResponse
    {
        return $this->course($request, $code, true);
    }

    private function course(Request $request, ?string $code, bool $replace): JsonResponse
    {
        $input = $request->validate(['course_code' => $replace ? ['prohibited'] : ['required', 'string', 'exists:courses,code'],
            'tutor_numbers' => ['present', 'array', 'list', 'max:200'],
            'tutor_numbers.*' => ['required', 'string', 'distinct', 'exists:tutors,staff_number'], 'term' => ['prohibited']]);
        $course = DB::transaction(function () use ($input, $code, $replace) {
            $course = Course::where('code', $code ?? $input['course_code'])->lockForUpdate()->firstOrFail();
            $this->update($course, $input['tutor_numbers'], $replace);
            return $course->load('eligibletutors.user:id,name');
        });
        return response()->json(['message' => 'Course eligibility updated successfully.', 'course_code' => $course->code,
            'eligible_tutors' => $course->eligibletutors->map(fn ($tutor) => ['tutor_number' => $tutor->staff_number, 'name' => $tutor->name])->values()]);
    }

    /** Full replacement from the tutor tab, serialized in the same course-ID order as assignment. */
    public function tutor(Request $request): JsonResponse
    {
        $input = $request->validate(['tutor_number' => ['required', 'string', 'exists:tutors,staff_number'],
            'eligible_courses' => ['present', 'array', 'list', 'max:200'],
            'eligible_courses.*' => ['required', 'string', 'distinct', 'exists:courses,code'], 'term' => ['prohibited']]);
        $tutor = DB::transaction(function () use ($input) {
            $tutor = Tutor::where('staff_number', $input['tutor_number'])->firstOrFail();
            // Serialize the full replacement against course-side edits in course-ID order.
            $courses = Course::orderBy('id')->lockForUpdate()->get();
            foreach ($courses as $course) {
                $numbers = $course->eligibletutors()->where('tutors.id', '!=', $tutor->id)->pluck('staff_number')->all();
                if (in_array($course->code, $input['eligible_courses'], true)) $numbers[] = $tutor->staff_number;
                $this->update($course, $numbers, true);
            }
            return $tutor->load('eligibleCourses');
        });
        return response()->json(['message' => 'Tutor eligibility updated successfully.', 'tutor' => ['tutor_number' => $tutor->staff_number,
            'name' => $tutor->name, 'eligible_courses' => $tutor->eligibleCourses->map(fn ($c) => ['code' => $c->code, 'name' => $c->name])->values()]]);
    }
}
