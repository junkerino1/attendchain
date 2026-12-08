<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics Integration
 * Description: Composite gateway retrieving effective alert policy thresholds via Module 4 REST API
 *              (GET /api/analytics/policies/effective) when enabled, or Eloquent ORM fallback.
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Services\Integration\AttendChainApiProxy;

class CompositeAnalyticsPolicyGateway implements AnalyticsPolicyGatewayInterface
{
    private string $lastSource = 'eloquent_orm';

    private bool $resolvingRemote = false;

    public function __construct(
        private readonly AttendChainApiProxy $apiProxy
    ) {
    }

    public function sourceName(): string
    {
        return $this->lastSource;
    }

    public function getEffectivePolicy(?int $academicTermId = null): array
    {
        if (! $this->resolvingRemote && $this->apiProxy->isModuleHttpEnabled('analytics')) {
            $query = $academicTermId !== null ? ['academic_term_id' => $academicTermId] : [];
            $this->resolvingRemote = true;

            try {
                $remote = $this->apiProxy->get('analytics', 'effective_policy', $query);
            } finally {
                $this->resolvingRemote = false;
            }

            if (is_array($remote) && isset($remote['min_attendance_percentage']) && is_numeric($remote['min_attendance_percentage'])) {
                $this->lastSource = 'module4_api';

                return [
                    'policy_id' => isset($remote['policy_id']) ? (int) $remote['policy_id'] : null,
                    'academic_term_id' => array_key_exists('academic_term_id', $remote)
                        ? ($remote['academic_term_id'] !== null ? (int) $remote['academic_term_id'] : null)
                        : $academicTermId,
                    'min_attendance_percentage' => (float) $remote['min_attendance_percentage'],
                    'late_warning_threshold' => isset($remote['late_warning_threshold'])
                        ? (int) $remote['late_warning_threshold']
                        : (int) config('attendchain.analytics.default_late_warning_threshold', 3),
                    'alert_cooldown_days' => isset($remote['alert_cooldown_days'])
                        ? (int) $remote['alert_cooldown_days']
                        : (int) config('attendchain.analytics.default_alert_cooldown_days', 7),
                ];
            }
        }

        $this->lastSource = 'eloquent_orm';

        return AnalyticsAlertPolicy::resolveEffectivePolicy($academicTermId);
    }
}
