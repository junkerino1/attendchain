<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Secure Coding (BOLA / IDOR Mitigation)
 * Description: Authorization policy restricting notification viewing, read-marking, and retry
 *              operations strictly to the notification recipient or authorized Faculty Admin.
 */

namespace App\Policies;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\NotificationRecord;
use App\Models\User;

class NotificationPolicy
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway
    ) {
    }

    public function view(User $user, NotificationRecord $notification): bool
    {
        if ((int) $notification->recipient_user_id === (int) $user->id) {
            return true;
        }

        return $this->userAccessGateway->resolveRole($user) === 'faculty_admin';
    }

    public function markRead(User $user, NotificationRecord $notification): bool
    {
        return (int) $notification->recipient_user_id === (int) $user->id;
    }

    public function retry(User $user, NotificationRecord $notification): bool
    {
        return $this->userAccessGateway->resolveRole($user) === 'faculty_admin';
    }
}
