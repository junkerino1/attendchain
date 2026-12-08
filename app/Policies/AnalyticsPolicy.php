<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Secure Coding (RBAC Authorization)
 * Description: Authorization policy restricting analytics reporting, alert policy updates,
 *              and bulk low-attendance dispatch to Faculty Administrators (and scoped Tutor views).
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Models\User;

class AnalyticsPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function viewOverview(User $user): bool
    {
        return in_array($this->userAccessGateway->resolveRole($user), ['faculty_admin', 'tutor'], true);
    }

    public function viewEffectivePolicy(User $user): bool
    {
        return in_array(
            $this->userAccessGateway->resolveRole($user),
            ['faculty_admin', 'tutor', 'student', 'parent'],
            true
        );
    }

    public function managePolicies(User $user, ?AnalyticsAlertPolicy $policy = null): bool
    {
        return $this->userAccessGateway->resolveRole($user) === 'faculty_admin';
    }

    public function triggerAlerts(User $user): bool
    {
        return $this->userAccessGateway->resolveRole($user) === 'faculty_admin';
    }
}
