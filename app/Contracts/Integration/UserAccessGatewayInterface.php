<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 & Security Integration
 * Description: Contract for resolving user roles, parent-student authorization links,
 *              and API token identity from Module 7 (or temporary config mapping until Module 7 merges).
 */

namespace App\Contracts\Integration;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

interface UserAccessGatewayInterface
{
    public function resolveRole(User $user): string;

    /**
     * @return array<int, int>
     */
    public function getLinkedStudentIds(User $parentUser): array;

    public function isParentLinkedToStudent(User $parentUser, int $studentId): bool;

    /**
     * @return Collection<int, User>
     */
    public function getLinkedParentsForStudent(Student $student): Collection;

    public function resolveUserByBearerToken(string $bearerToken): ?User;

    public function sourceName(): string;
}
