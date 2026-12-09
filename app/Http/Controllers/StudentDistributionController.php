<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Services\Timetable\StudentDistribution;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentDistributionController extends Controller
{
    /** Accept a pasted newline/comma/whitespace list or a JSON array; context comes from server defaults. */
    public function __invoke(Request $request, StudentDistribution $distribution): JsonResponse
    {
        if (is_string($request->input('student_numbers'))) {
            $request->merge(['student_numbers' => preg_split('/[\s,;]+/', trim($request->input('student_numbers')), -1, PREG_SPLIT_NO_EMPTY)]);
        }
        $input = $request->validate(['academic_level' => ['required', 'string', 'max:40'],
            'student_numbers' => ['required', 'array', 'list', 'min:1', 'max:5000'],
            'student_numbers.*' => ['required', 'string', 'max:30'],
            'max_students_per_group' => ['sometimes', 'integer', 'between:1,500'],
            'term' => ['prohibited'], 'intake_code' => ['prohibited'], 'academic_group_id' => ['prohibited']]);
        $numbers = array_map('trim', $input['student_numbers']);
        $unique = array_values(array_unique($numbers));
        $data = $distribution->distribute($input['academic_level'], $unique,
            (int) ($input['max_students_per_group'] ?? config('academic.max_students_per_group')));

        return response()->json(['message' => 'Students distributed successfully.',
            'duplicates_skipped' => count($numbers) - count($unique)] + $data);
    }
}
