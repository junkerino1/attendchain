<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: API Resource transforming User models and loaded role profiles into sanitized JSON payloads.
 */

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Student;
use App\Models\User;
use App\Services\Users\ProfilePictureUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rawRole = $this->role instanceof UserRole
            ? $this->role->value
            : $this->getRawOriginal('role');

        $canonicalRole = $rawRole === 'admin'
            ? 'faculty_admin'
            : (is_string($rawRole) && $rawRole !== '' ? $rawRole : 'guest');

        $status = $this->status instanceof UserStatus
            ? $this->status->value
            : $this->getRawOriginal('status');

        $data = [
            'id' => (int) $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $canonicalRole,
            'raw_role' => is_string($rawRole) && $rawRole !== '' ? $rawRole : null,
            'status' => is_string($status) && $status !== '' ? $status : null,
            'profile_picture_url' => app(ProfilePictureUrlResolver::class)->resolveForResponse($this->profile_picture_url),
            'google_linked' => ! empty($this->google_sub),
            'has_api_token' => ! empty($this->api_token_hash),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($this->relationLoaded('student') && $this->student !== null) {
            $student = $this->student;
            $studentProfile = [
                'id' => (int) $student->id,
                'student_number' => $student->student_number,
                'cohort_id' => $student->cohort_id,
                'intake_code' => $student->cohort?->intake_code,
                'programme_code' => $student->cohort?->programme?->code,
                'programme_name' => $student->cohort?->programme?->name,
                'faculty_code' => $student->cohort?->programme?->faculty?->code,
                'faculty_name' => $student->cohort?->programme?->faculty?->name,
            ];

            if ($student->relationLoaded('parents')) {
                $studentProfile['linked_parents'] = $student->parents
                    ->map(static fn (User $parent): array => [
                        'id' => (int) $parent->id,
                        'name' => $parent->name,
                        'email' => $parent->email,
                        'status' => $parent->status instanceof UserStatus
                            ? $parent->status->value
                            : $parent->getRawOriginal('status'),
                    ])
                    ->values()
                    ->all();
            }

            $data['student_profile'] = $studentProfile;
        }

        if ($this->relationLoaded('tutor') && $this->tutor !== null) {
            $tutor = $this->tutor;
            $data['tutor_profile'] = [
                'id' => (int) $tutor->id,
                'staff_number' => $tutor->staff_number,
                'faculty_id' => $tutor->faculty_id,
                'faculty_code' => $tutor->faculty?->code,
                'faculty_name' => $tutor->faculty?->name,
            ];
        }

        if ($this->relationLoaded('admin') && $this->admin !== null) {
            $admin = $this->admin;
            $data['admin_profile'] = [
                'id' => (int) $admin->id,
                'staff_number' => $admin->staff_number,
                'faculty_id' => $admin->faculty_id,
                'faculty_code' => $admin->faculty?->code,
                'faculty_name' => $admin->faculty?->name,
            ];
        }

        if ($this->relationLoaded('children') && $rawRole === 'parent') {
            $data['linked_children'] = $this->children
                ->map(static fn (Student $child): array => [
                    'student_id' => (int) $child->id,
                    'student_number' => $child->student_number,
                    'name' => $child->name,
                    'email' => $child->user?->email,
                    'cohort_id' => $child->cohort_id,
                    'intake_code' => $child->cohort?->intake_code,
                    'programme_code' => $child->cohort?->programme?->code,
                    'faculty_code' => $child->cohort?->programme?->faculty?->code,
                ])
                ->values()
                ->all();
        }

        return $data;
    }
}
