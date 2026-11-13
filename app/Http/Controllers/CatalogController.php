<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Faculty;
use App\Models\Tutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function tutors(?string $faculty_code = null): JsonResponse
    {
        $query = Tutor::with('faculty:id,code,name')->orderBy('staff_number');
        if ($faculty_code !== null) {
            $query->whereHas('faculty', fn ($faculty) => $faculty->where('code', $faculty_code));
        }

        return response()->json(['message' => 'Tutors retrieved successfully.', 'tutors' => $query->get(['id', 'name', 'staff_number', 'faculty_id'])]);
    }

    public function courses(): JsonResponse
    {
        return response()->json(['message' => 'Courses retrieved successfully.', 'courses' => Course::orderBy('code')->get()]);
    }

    public function storeTutor(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'staff_number' => ['required', 'string', 'max:30', 'unique:tutors,staff_number'],
            'faculty_code' => ['required', 'string', 'exists:faculties,code'],
            'user_id' => ['nullable', 'integer', 'unique:tutors,user_id', 'exists:users,id,role,tutor'],
        ]);
        $input['faculty_id'] = Faculty::where('code', $input['faculty_code'])->firstOrFail()->id;
        unset($input['faculty_code']);
        $tutor = Tutor::create($input);

        return response()->json(['message' => 'Tutor created successfully.', 'tutor' => $tutor], 201);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:courses,code'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        $course = Course::create($input);

        return response()->json(['message' => 'Course created successfully.', 'course' => $course], 201);
    }
}
