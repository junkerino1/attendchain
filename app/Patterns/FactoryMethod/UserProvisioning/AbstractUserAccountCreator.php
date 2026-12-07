<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Abstract Creator implementing the GoF Factory Method template workflow for secure user provisioning.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning;

use App\Contracts\Users\RoleAccountProductInterface;
use App\DTOs\Users\ProvisionedUserAccount;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Users\ProfilePictureUrlResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class AbstractUserAccountCreator
{
    /**
     * Factory Method overridden by concrete role creators to instantiate the matching role product.
     */
    abstract protected function createAccountProduct(): RoleAccountProductInterface;

    public function supportedRole(): UserRole
    {
        return $this->createAccountProduct()->role();
    }

    /**
     * Template workflow: validates base + role payload, creates User with explicit forceFill
     * for privileged role/status attributes, attaches the role profile inside a transaction,
     * and returns a ProvisionedUserAccount DTO.
     *
     * @param  array<string, mixed>  $payload
     */
    public function provision(array $payload): ProvisionedUserAccount
    {
        $product = $this->createAccountProduct();

        $normalized = $payload;
        $normalized['name'] = trim(strip_tags((string) ($payload['name'] ?? '')));
        $normalized['email'] = strtolower(trim((string) ($payload['email'] ?? '')));

        $status = $this->validateBaseAccountFields($normalized);
        $product->validatePayload($normalized);

        return DB::transaction(function () use ($product, $normalized, $status): ProvisionedUserAccount {
            $safeAttributes = [
                'name' => $normalized['name'],
                'email' => $normalized['email'],
            ];

            if (isset($normalized['password']) && is_string($normalized['password']) && $normalized['password'] !== '') {
                $safeAttributes['password'] = $normalized['password'];
            }

            if (array_key_exists('profile_picture_url', $normalized) && $normalized['profile_picture_url'] !== null && $normalized['profile_picture_url'] !== '') {
                $safeAttributes['profile_picture_url'] = app(ProfilePictureUrlResolver::class)
                    ->normalizeForStorage(trim((string) $normalized['profile_picture_url']));
            }

            $user = User::query()->create($safeAttributes);

            // Mass-assignment defense: privileged role & status fields are never in User::$fillable.
            $user->forceFill([
                'role' => $product->role(),
                'status' => $status,
            ])->save();

            $profile = $product->attachProfile($user, $normalized);
            $summary = $product->summary($user);

            $user->load([
                'student.cohort.programme.faculty',
                'tutor.faculty',
                'admin.faculty',
                'children',
            ]);

            return new ProvisionedUserAccount(
                user: $user,
                profile: $profile,
                role: $product->role(),
                profileSummary: $summary,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function validateBaseAccountFields(array $normalized): UserStatus
    {
        $errors = [];

        if ($normalized['name'] === '' || mb_strlen($normalized['name']) < 2) {
            $errors['name'][] = 'A valid full name (at least 2 characters) is required.';
        }

        if ($normalized['email'] === '' || filter_var($normalized['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'A valid email address is required.';
        } elseif (User::query()->where('email', $normalized['email'])->exists()) {
            $errors['email'][] = 'An account with this email address already exists.';
        }

        $rawStatus = $normalized['status'] ?? UserStatus::Active->value;
        $status = $rawStatus instanceof UserStatus
            ? $rawStatus
            : UserStatus::tryFrom(strtolower(trim((string) $rawStatus)));

        if ($status === null) {
            $errors['status'][] = 'Status must be one of: pending, active, suspended.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $status ?? UserStatus::Active;
    }
}
