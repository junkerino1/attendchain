<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Models\Tutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TutorAvailabilityController extends Controller
{
    /** Read the signed-in tutor's recurring windows; no rows means default availability. */
    public function index(Request $request): JsonResponse
    {
        return $this->respond($this->tutor($request), 'Tutor availability retrieved successfully.');
    }

    /** Replace all personal windows atomically; an explicit empty list restores defaults. */
    public function update(Request $request): JsonResponse
    {
        $tutor = $this->tutor($request);
        $input = $request->validate([
            'tutor_id' => ['prohibited'], 'user_id' => ['prohibited'],
            'tutor_number' => ['prohibited'], 'staff_number' => ['prohibited'],
            'availability' => ['present', 'array', 'list', 'max:100'],
            'availability.*' => ['required', 'array:day_of_week,start_time,end_time'],
            'availability.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'availability.*.start_time' => ['required', 'date_format:H:i'],
            'availability.*.end_time' => ['required', 'date_format:H:i'],
        ]);

        // HH:mm strings sort chronologically. Preserve input indexes for useful field errors.
        $windows = collect($input['availability'])->sortBy(fn ($window) =>
            sprintf('%d-%s', $window['day_of_week'], $window['start_time']));
        $ends = [];
        foreach ($windows as $index => $window) {
            $day = (int) $window['day_of_week'];
            if ($window['end_time'] <= $window['start_time']) {
                throw ValidationException::withMessages([
                    "availability.$index.end_time" => ['End time must be after start time on the same day.'],
                ]);
            }
            if (isset($ends[$day]) && $window['start_time'] < $ends[$day]) {
                throw ValidationException::withMessages([
                    "availability.$index.start_time" => ['Availability windows on the same day must not overlap.'],
                ]);
            }
            $ends[$day] = $window['end_time'];
        }

        return DB::transaction(function () use ($tutor, $windows): JsonResponse {
            // Lock the parent even when no windows exist, serialising concurrent replacements.
            $locked = Tutor::whereKey($tutor->id)->lockForUpdate()->firstOrFail();
            $locked->tutorAvailabilities()->delete();
            foreach ($windows as $window) {
                $locked->tutorAvailabilities()->create([
                    'day_of_week' => (int) $window['day_of_week'],
                    'start_time' => $window['start_time'], 'end_time' => $window['end_time'],
                ]);
            }

            return $this->respond($locked, 'Tutor availability updated successfully.');
        });
    }

    /** Resolve ownership from authentication, never from a client-provided tutor ID. */
    private function tutor(Request $request): Tutor
    {
        $tutor = $request->user()->tutor;
        abort_unless($tutor, 403, 'Your account does not have a tutor profile.');

        return $tutor;
    }

    /** Keep GET/PUT payloads identical and let the existing middleware add the API envelope. */
    private function respond(Tutor $tutor, string $message): JsonResponse
    {
        $windows = $tutor->tutorAvailabilities()->orderBy('day_of_week')->orderBy('start_time')->get();

        return response()->json([
            'message' => $message,
            'tutor_number' => $tutor->staff_number,
            'availability_mode' => $windows->isEmpty() ? 'default' : 'custom',
            'availability' => $windows->map(fn ($window) => [
                'day_of_week' => $window->day_of_week,
                'start_time' => substr($window->start_time, 0, 5),
                'end_time' => substr($window->end_time, 0, 5),
            ])->values(),
        ]);
    }
}
