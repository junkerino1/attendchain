<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Immutable DTO encapsulating the result of Factory Method user account provisioning.
 */

namespace App\DTOs\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final readonly class ProvisionedUserAccount
{
    /**
     * @param  array<string, mixed>  $profileSummary
     * @param  list<string>  $warnings
     */
    public function __construct(
        public User $user,
        public ?Model $profile,
        public UserRole $role,
        public array $profileSummary,
        public array $warnings = [],
    ) {
    }

    public function canonicalRole(): string
    {
        return $this->role === UserRole::Admin ? 'faculty_admin' : $this->role->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->user->id,
            'email' => $this->user->email,
            'name' => $this->user->name,
            'role' => $this->role->value,
            'canonical_role' => $this->canonicalRole(),
            'status' => $this->user->status?->value,
            'profile_id' => $this->profile?->getKey(),
            'profile_summary' => $this->profileSummary,
            'warnings' => $this->warnings,
        ];
    }
}
