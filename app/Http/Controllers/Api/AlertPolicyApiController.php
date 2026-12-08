<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics (Exposed REST API)
 * Description: Exposes JSON endpoints to inspect and update low-attendance alert policy thresholds.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\UpdateAlertPolicyRequest;
use App\Http\Resources\AlertPolicyResource;
use App\Models\AnalyticsAlertPolicy;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AlertPolicyApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewOverview', AnalyticsAlertPolicy::class);

        $policies = AnalyticsAlertPolicy::query()
            ->with('academicTerm:id,code')
            ->orderBy('academic_term_id')
            ->get();

        return response()->json([
            'status' => 'ok',
            'effective_global_policy' => AnalyticsAlertPolicy::resolveEffectivePolicy(null),
            'data' => AlertPolicyResource::collection($policies),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function effective(Request $request): JsonResponse
    {
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true;
        if (! $isInternalService) {
            Gate::authorize('viewEffectivePolicy', AnalyticsAlertPolicy::class);
        }

        $validated = $request->validate([
            'academic_term_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $termId = isset($validated['academic_term_id']) ? (int) $validated['academic_term_id'] : null;

        return response()->json([
            'status' => 'ok',
            'data' => AnalyticsAlertPolicy::resolveEffectivePolicy($termId),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }

    public function upsert(UpdateAlertPolicyRequest $request): JsonResponse
    {
        Gate::authorize('managePolicies', AnalyticsAlertPolicy::class);

        $validated = $request->validated();
        $termId = isset($validated['academic_term_id']) ? (int) $validated['academic_term_id'] : null;

        $policy = AnalyticsAlertPolicy::query()->updateOrCreate(
            ['academic_term_id' => $termId],
            [
                'min_attendance_percentage' => (float) $validated['min_attendance_percentage'],
                'late_warning_threshold' => (int) $validated['late_warning_threshold'],
                'alert_cooldown_days' => (int) $validated['alert_cooldown_days'],
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            ]
        );

        $policy->load('academicTerm:id,code');

        return response()->json([
            'status' => 'ok',
            'data' => new AlertPolicyResource($policy),
        ], 200, [
            'X-Request-Id' => StandardApiResponse::resolveRequestId($request),
        ]);
    }
}
