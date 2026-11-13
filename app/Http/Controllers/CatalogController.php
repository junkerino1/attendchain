<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Faculty;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function tutors(?string $faculty_code = null): JsonResponse
    {
        $query = Tutor::with(['faculty:id,code,name', 'user:id,name'])->orderBy('staff_number');
        if ($faculty_code !== null) {
            $query->whereHas('faculty', fn ($faculty) => $faculty->where('code', $faculty_code));
        }

        return response()->json(['message' => 'Tutors retrieved successfully.', 'tutors' => $query->get(['id', 'user_id', 'staff_number', 'faculty_id'])]);
    }

    public function courses(): JsonResponse
    {
        return response()->json(['message' => 'Courses retrieved successfully.', 'courses' => Course::orderBy('code')->get()]);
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
