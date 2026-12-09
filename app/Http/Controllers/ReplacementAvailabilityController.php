<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Services\Timetable\ReplacementAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReplacementAvailabilityController extends Controller
{
    /** Search a single date without cancelling, reserving, or submitting a replacement. */
    public function __invoke(Request $request, ReplacementAvailability $availability): JsonResponse
    {
        $input = $request->validate([
            'class_session_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json(['message' => 'Replacement availability retrieved successfully.']
            + $availability->search($request->user(), (int) $input['class_session_id'], $input['date']));
    }
}
