<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Product contract for the User Provisioning Factory Method design pattern.
 */

namespace App\Contracts\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

interface RoleAccountProductInterface
{
    public function role(): UserRole;

    /**
     * Validate role-specific provisioning attributes before creating the account.
     *
     * @param  array<string, mixed>  $payload
     */
    public function validatePayload(array $payload): void;

    /**
     * Attach the role-specific profile model (or initial parent links) to the provisioned User.
     *
     * @param  array<string, mixed>  $payload
     */
    public function attachProfile(User $user, array $payload): ?Model;

    /**
     * Return a sanitized summary of the attached role profile for audit logs and API responses.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array;
}
