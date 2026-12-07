<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Standardized JSON API resource for LeaveRequest including State Pattern
 *              available transitions, student/course/session details, and review audit fields.
 */

namespace App\Http\Resources;

use App\Models\LeaveRequest;
use App\Patterns\State\RequestStateContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

/**
 * @mixin LeaveRequest
 */
class LeaveRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stateContext = RequestStateContext::fromStatus($this->status);
        $attachmentPath = $this->attachment_reference;
        $configuredDisk = (string) config('attendchain.storage.attachments_disk', config('filesystems.default', 'local'));
        $metaDisk = is_array($this->metadata) ? ($this->metadata['attachment']['disk'] ?? null) : null;
        $attachmentDisk = is_string($metaDisk) && $metaDisk !== '' ? $metaDisk : $configuredDisk;

        $hasAttachmentFile = false;
        if (
            is_string($attachmentPath)
            && str_starts_with($attachmentPath, 'leave-attachments/')
            && ! str_contains($attachmentPath, '..')
        ) {
            try {
                $diskInstance = Storage::disk($attachmentDisk);
                $s3MissingCreds = $diskInstance->getAdapter() instanceof AwsS3V3Adapter
                    && (empty(config("filesystems.disks.{$attachmentDisk}.key")) || empty(config("filesystems.disks.{$attachmentDisk}.secret")));

                if (! $s3MissingCreds) {
                    $hasAttachmentFile = $diskInstance->exists($attachmentPath);
                }
            } catch (\Throwable) {
                $hasAttachmentFile = false;
            }
        }

        return [
            'id' => $this->id,
            'reference_code' => $this->reference_code,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student?->id,
                'student_number' => $this->student?->student_number,
                'name' => $this->student?->name,
            ]),
            'academic_term_id' => $this->academic_term_id,
            'academic_term_code' => $this->whenLoaded('academicTerm', fn () => $this->academicTerm?->code),
            'course_offering_id' => $this->course_offering_id,
            'course' => $this->whenLoaded('courseOffering', fn () => [
                'course_offering_id' => $this->courseOffering?->id,
                'offering_code' => $this->courseOffering?->offering_code,
                'code' => $this->courseOffering?->course?->code,
                'name' => $this->courseOffering?->course?->name,
            ]),
            'class_session_id' => $this->class_session_id,
            'class_session' => $this->whenLoaded('classSession', fn () => [
                'id' => $this->classSession?->id,
                'session_date' => $this->classSession?->session_date?->toDateString(),
                'starts_at' => $this->classSession?->starts_at?->toIso8601String(),
                'ends_at' => $this->classSession?->ends_at?->toIso8601String(),
                'status' => $this->classSession?->status,
            ]),
            'leave_type' => $this->leave_type,
            'leave_type_label' => LeaveRequest::humanReadableType($this->leave_type),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'total_days' => (int) $this->total_days,
            'reason' => $this->reason,
            'attachment_name' => $this->attachment_name,
            'attachment_reference' => $this->attachment_reference,
            'has_attachment_file' => $hasAttachmentFile,
            'attachment_mime' => is_array($this->metadata) ? ($this->metadata['attachment']['mime_type'] ?? null) : null,
            'status' => $this->status,
            'available_transitions' => $stateContext->availableTransitions(),
            'reviewed_by_user_id' => $this->reviewed_by_user_id,
            'reviewer_name' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'review_remarks' => $this->review_remarks,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'attendance_synced_at' => $this->attendance_synced_at?->toIso8601String(),
            'metadata' => $this->metadata ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
