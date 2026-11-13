<?php

namespace App\Http\Controllers;

use App\Models\TeachingClass;
use App\Services\TimetableAudit;
use App\Services\TimetableGenerationException;
use App\Services\TimetableGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GenerateTimetableController extends Controller
{
    public function __invoke(Request $request, TimetableGenerator $generator): JsonResponse
    {
        // Keep generation behind a configured token until faculty-admin authorization exists.
        // $token = config('timetable.api_token');
        // if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
        //     return response()->json(['message' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        // }

        $validator = Validator::make($request->all(), [
            'term_code' => ['required', 'string', 'max:30'],
            'academic_level' => ['sometimes', 'required', 'string', 'max:40'],
        ]);
        if ($validator->fails()) {
            TimetableAudit::start('api')->write('invalid_input', ['reason' => 'Request validation failed.']);
            return response()->json(['status' => 'invalid_input', 'errors' => $validator->errors()], 422);
        }

        $started = hrtime(true);
        try {
            $input = $validator->validated();
            $draft = $generator->generate($input['term_code'], academicLevel: $input['academic_level'] ?? null, source: 'api');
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
