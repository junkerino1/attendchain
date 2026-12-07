<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Standardized JSON API resource for LeaveRequest including State Pattern
 *              available transitions, student/course/session details, review audit fields,
 *              and 2-hour AWS S3 pre-signed attachment URL serialization.
 */

namespace App\Http\Resources;

use App\Models\LeaveRequest;
use App\Patterns\State\RequestStateContext;
use App\Services\Storage\S3MediaStorageService;
use Carbon\CarbonImmutable;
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
        $storage = app(S3MediaStorageService::class);
        $metadata = is_array($this->metadata) ? $this->metadata : [];

        $attachmentPath = $this->attachment_reference;
        $configuredDisk = (string) config('attendchain.storage.attachments_disk', config('filesystems.default', 'local'));
        $metaDisk = $metadata['attachment']['disk'] ?? null;
        $attachmentDisk = is_string($metaDisk) && $metaDisk !== '' ? $metaDisk : $configuredDisk;
        $attachmentMime = $metadata['attachment']['mime_type'] ?? null;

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

        $safeAttachmentPath = is_string($attachmentPath)
            && $storage->isSafePath($attachmentPath, ['leave-attachments']);

        $responseOptions = $storage->inlineResponseOptions(
            $this->attachment_name,
            is_string($attachmentPath) ? $attachmentPath : '',
            is_string($attachmentMime) ? $attachmentMime : null
        );

        $attachmentUrl = null;
        $attachmentUrlExpiresAt = null;
        $attachmentUrlTtlSeconds = null;

        $hasStaticS3Creds = ! empty(config("filesystems.disks.{$attachmentDisk}.key"))
            && ! empty(config("filesystems.disks.{$attachmentDisk}.secret"));

        if (
            $safeAttachmentPath
            && ($hasAttachmentFile || $metaDisk === 's3' || ($storage->isS3Disk($attachmentDisk) && $hasStaticS3Creds))
        ) {
            $signed = $storage->temporarySignedUrlDetails(
                $attachmentDisk,
                $attachmentPath,
                $responseOptions,
                null,
                ['leave-attachments']
            );

            if ($signed['signed'] && is_string($signed['url'])) {
                $attachmentUrl = $signed['url'];
                $attachmentUrlExpiresAt = $signed['expires_at'];
                $attachmentUrlTtlSeconds = $signed['ttl_seconds'];
            } elseif ($hasAttachmentFile) {
                $attachmentUrl = url('/api/leaves/'.$this->id.'/attachment');
                $attachmentUrlExpiresAt = null;
                $attachmentUrlTtlSeconds = null;
            }
        } elseif (is_string($attachmentPath) && $attachmentPath !== '') {
            $trimmedAttachmentPath = trim($attachmentPath);
            if (preg_match('/^(?:https?|s3):\/\//i', $trimmedAttachmentPath) === 1) {
                $s3SigningDisk = $storage->isS3Disk($attachmentDisk) ? $attachmentDisk : 's3';
                $signedUrl = $storage->signUrlIfS3(
                    $trimmedAttachmentPath,
                    ['leave-attachments', 'images', 'pdfs', 'documents'],
                    $s3SigningDisk,
                    null,
                    $responseOptions
                );

                if (is_string($signedUrl) && $signedUrl !== '') {
                    if ($signedUrl !== $trimmedAttachmentPath) {
                        $attachmentUrl = $signedUrl;
                        $ttlSeconds = S3MediaStorageService::DEFAULT_SIGNED_URL_TTL_MINUTES * 60;
                        $expiresAt = null;
                        $queryString = (string) parse_url($signedUrl, PHP_URL_QUERY);
                        if ($queryString !== '') {
                            parse_str($queryString, $queryParams);
                            if (isset($queryParams['X-Amz-Expires']) && is_numeric($queryParams['X-Amz-Expires'])) {
                                $ttlSeconds = max(1, (int) $queryParams['X-Amz-Expires']);
                            }
                            if (isset($queryParams['X-Amz-Date']) && is_string($queryParams['X-Amz-Date'])) {
                                try {
                                    $parsedDate = CarbonImmutable::createFromFormat('Ymd\THis\Z', $queryParams['X-Amz-Date'], 'UTC');
                                    if ($parsedDate instanceof CarbonImmutable) {
                                        $expiresAt = $parsedDate->addSeconds($ttlSeconds)->format('Y-m-d\TH:i:s\Z');
                                    }
                                } catch (\Throwable) {
                                    $expiresAt = null;
                                }
                            }
                        }
                        $attachmentUrlTtlSeconds = $ttlSeconds;
                        $attachmentUrlExpiresAt = $expiresAt ?? CarbonImmutable::now('UTC')->addSeconds($ttlSeconds)->format('Y-m-d\TH:i:s\Z');
                    } elseif (preg_match('/^https?:\/\//i', $trimmedAttachmentPath) === 1) {
                        $attachmentUrl = $signedUrl;
                    }
                }
            }
        }

        if (
            isset($metadata['attachment'])
            && is_array($metadata['attachment'])
            && isset($metadata['attachment']['url'])
            && is_string($metadata['attachment']['url'])
        ) {
            $s3SigningDisk = $storage->isS3Disk($attachmentDisk) ? $attachmentDisk : 's3';
            $metadata['attachment']['url'] = $storage->signUrlIfS3(
                $metadata['attachment']['url'],
                S3MediaStorageService::ALLOWED_DIRECTORIES,
                $s3SigningDisk,
                null,
                $responseOptions
            );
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
            'attachment_mime' => is_string($attachmentMime) ? $attachmentMime : null,
            'attachment_url' => $attachmentUrl,
            'attachment_url_expires_at' => $attachmentUrlExpiresAt,
            'attachment_url_ttl_seconds' => $attachmentUrlTtlSeconds,
            'status' => $this->status,
            'available_transitions' => $stateContext->availableTransitions(),
            'reviewed_by_user_id' => $this->reviewed_by_user_id,
            'reviewer_name' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'review_remarks' => $this->review_remarks,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'attendance_synced_at' => $this->attendance_synced_at?->toIso8601String(),
            'metadata' => $metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
