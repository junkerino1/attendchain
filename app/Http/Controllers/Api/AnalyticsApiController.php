<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics (Exposed REST API)
 * Description: Exposes JSON analytics endpoints for overview, turn-up rates, low-attendance
 *              risk intervention, leave/replacement trends, and alert triggering.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Http\Requests\Analytics\TriggerLowAttendanceAlertRequest;
use App\Models\AnalyticsAlertPolicy;
use App\Services\Analytics\AnalyticsReportService;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsApiController extends Controller
{
    public function __construct(
        private readonly AnalyticsReportService $analyticsService
    ) {
    }

    public function overview(AnalyticsFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        $strategy = (string) ($request->validated('strategy') ?? 'all');
        $payload = $this->analyticsService->buildOverview($request->toFilterDto(), $strategy);

        return response()->json([
            'status' => 'ok',
            'data' => $payload,
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function filters(Request $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        return response()->json([
            'status' => 'ok',
            'data' => $this->analyticsService->getFilterOptions(),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function turnUpRates(AnalyticsFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        return response()->json([
            'status' => 'ok',
            'data' => $this->analyticsService->runStrategy('turn_up', $request->toFilterDto()),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function lowAttendance(AnalyticsFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        return response()->json([
            'status' => 'ok',
            'data' => $this->analyticsService->runStrategy('low_attendance', $request->toFilterDto()),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function leaveReplacementTrends(AnalyticsFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        return response()->json([
            'status' => 'ok',
            'data' => $this->analyticsService->runStrategy('leave_trends', $request->toFilterDto()),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function notifyLowAttendance(TriggerLowAttendanceAlertRequest $request): JsonResponse
    {
        Gate::authorize('triggerAlerts', AnalyticsAlertPolicy::class);

        $validated = $request->validated();

        $result = $this->analyticsService->triggerLowAttendanceAlerts(
            studentId: isset($validated['student_id']) ? (int) $validated['student_id'] : null,
            courseOfferingId: isset($validated['course_offering_id']) ? (int) $validated['course_offering_id'] : null,
            academicTermId: isset($validated['academic_term_id']) ? (int) $validated['academic_term_id'] : null,
            force: (bool) ($validated['force'] ?? false),
        );

        return response()->json([
            'status' => 'ok',
            'data' => $result,
        ], $result['notifications_created'] > 0 ? 201 : 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function exportCsv(AnalyticsFilterRequest $request): StreamedResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        $strategy = (string) ($request->validated('strategy') ?? 'low_attendance');
        $csvData = $this->analyticsService->prepareCsvExport($request->toFilterDto(), $strategy);
        $filename = sprintf('attendchain_%s_%s.csv', $strategy, now()->format('Ymd_His'));

        return response()->streamDownload(function () use ($csvData): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fputcsv($handle, $csvData['headers']);
            foreach ($csvData['rows'] as $row) {
                // Prevent CSV formula injection when opening exported sheets in Excel
                $safeRow = array_map(static function ($cell) {
                    if (is_string($cell) && preg_match('/^[=+\-@\t\r]/', ltrim($cell, ' ')) === 1) {
                        return "'".$cell;
                    }

                    return $cell;
                }, $row);
                fputcsv($handle, $safeRow);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }
}
