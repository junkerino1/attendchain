<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Exceptions\TimetableGenerationException;
use App\Http\Controllers\Controller;
use App\Models\TeachingClass;
use App\Services\Timetable\TimetableGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GenerateTimetableController extends Controller
{
    /** Validate the requested term and level, then return the generated draft or a diagnostic. */
    public function generate(Request $request, TimetableGenerator $generator): JsonResponse
    {
        // Keep generation behind a configured token until faculty-admin authorization exists.
        // $token = config('timetable.api_token');
        // if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
        //     return response()->json(['message' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        // }

        // Validate the request input for term_code and academic_level.
        $validator = Validator::make($request->all(), [
            'term_code' => ['required', 'string', 'max:30'],
            'academic_level' => ['sometimes', 'required', 'string', 'max:40'],
        ]);
        // check if there are any validation errors and return a 422 response with the errors if so
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid_input', 'errors' => $validator->errors()], 422);
        }

        // Start the timer to measure generation duration.
        $started = hrtime(true);
        try {
            // assign the validated input to a variable and pass it to the generator
            $input = $validator->validated();

            // generate timetable draft
            // parameter: term_code, academic_level (optional)
            $draft = $generator->generate($input['term_code'], academicLevel: $input['academic_level'] ?? null);
        } catch (TimetableGenerationException $exception) {
            return response()->json([
                'status' => $exception->status,
                'diagnostics' => [$exception->getMessage()],
                'blocked_class_id' => $exception->classId,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ], $exception->status === 'invalid_input' ? 422 : 409);
        }

        $count = $draft->timetableSlots()->count();

        $required = (int) TeachingClass::whereHas('courseOffering', fn ($query) =>
            $query->where('academic_term_id', $draft->academic_term_id))->sum('sessions_per_week');

        return response()->json([
            'status' => 'success',
            'academic_level' => $input['academic_level'] ?? null,
            'term_complete' => $count === $required,
            'draft_id' => $draft->id,
            'version' => $draft->version,
            'required_sessions' => $required,
            'scheduled_sessions' => $count,
            'unscheduled_sessions' => max(0, $required - $count),
            'hard_constraint_violations' => 0,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ], 201);
    }
}
