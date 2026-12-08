<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Application service assembling linked-student attendance, timetable sessions,
 *              leave statuses, and parent-scoped alerts strictly for authorized linked parents.
 */

namespace App\Services\ParentPortal;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ParentPortalService
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway,
        private readonly AcademicStructureGatewayInterface $structureGateway,
        private readonly AttendanceDataGatewayInterface $attendanceGateway,
        private readonly LeaveDataGatewayInterface $leaveGateway,
        private readonly ?AnalyticsPolicyGatewayInterface $policyGateway = null
    ) {
    }

    /**
     * @return Collection<int, Student>
     */
    public function getLinkedStudents(User $parentUser): Collection
    {
        $studentIds = $this->userAccessGateway->getLinkedStudentIds($parentUser);

        if ($studentIds === []) {
            return collect();
        }

        $students = Student::query()
            ->with(['cohort.programme.faculty', 'user:id,name,email'])
            ->whereIn('id', $studentIds)
            ->orderBy('student_number')
            ->get();

        $linkedAtByStudentId = Schema::hasTable('parent_student')
            ? DB::table('parent_student')
                ->where('parent_user_id', $parentUser->id)
                ->whereIn('student_id', $studentIds)
                ->pluck('created_at', 'student_id')
            : collect();

        return $students->each(function (Student $student) use ($linkedAtByStudentId): void {
            $rawLinkedAt = $linkedAtByStudentId->get($student->id);
            $student->setAttribute(
                'linked_at',
                $rawLinkedAt !== null ? Carbon::parse($rawLinkedAt)->toIso8601String() : null
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function buildStudentOverview(User $parentUser, Student $student, ?int $academicTermId = null): array
    {
        $isLinked = $this->userAccessGateway->isParentLinkedToStudent($parentUser, $student->id);
        $linkSource = $this->userAccessGateway->sourceName();
        $schedule = $this->structureGateway->getStudentScheduleOverview($student->id, $academicTermId);
        $attendance = $this->attendanceGateway->getStudentAttendanceDetail($student->id, $academicTermId);
        $leaves = $this->leaveGateway->getStudentLeaveOverview($student->id, $academicTermId);
        $policyGateway = $this->policyGateway ?? app(AnalyticsPolicyGatewayInterface::class);
        $policy = $policyGateway->getEffectivePolicy($academicTermId);

        $courses = collect($attendance['courses']);
        $totalSessions = (int) $courses->sum('total_sessions');
        $attendedSessions = (int) $courses->sum('present_count')
            + (int) $courses->sum('late_count')
            + (int) $courses->sum('excused_count');
        $overallPercentage = $totalSessions > 0
            ? round(($attendedSessions / $totalSessions) * 100, 2)
            : null;

        $recentAlerts = NotificationRecord::query()
            ->forRecipient($parentUser->id)
            ->where('student_id', $student->id)
            ->latest()
            ->limit(15)
            ->get();

        $acceptedInvitation = null;
        if (Schema::hasTable('parent_link_invitations')) {
            $invitation = ParentLinkInvitation::query()
                ->where('student_id', $student->id)
                ->where('accepted_by_parent_user_id', $parentUser->id)
                ->latest('accepted_at')
                ->latest('id')
                ->first(['id', 'code_prefix', 'status', 'accepted_at']);

            if ($invitation !== null) {
                $acceptedInvitation = [
                    'id' => (int) $invitation->id,
                    'code_prefix' => $invitation->code_prefix,
                    'status' => $invitation->status,
                    'accepted_at' => $invitation->accepted_at?->toIso8601String(),
                ];
            }
        }

        return [
            'student' => $schedule['student'],
            'policy' => $policy,
            'attendance_status' => $attendance['source'] === 'stub_fixture' ? 'demo' : ($attendance['source'] === 'unavailable' ? 'unavailable' : ($courses->isEmpty() ? 'empty' : 'available')),
            'overall_attendance_percentage' => $overallPercentage,
            'is_below_threshold' => $overallPercentage === null ? null : $overallPercentage < (float) $policy['min_attendance_percentage'],
            'course_attendance' => $courses->all(),
            'recent_sessions' => $attendance['recent_sessions'],
            'weekly_timetable' => $schedule['weekly_timetable'],
            'leave_overview' => $leaves,
            'recent_alerts' => $recentAlerts,
            'link_governance' => [
                'is_linked' => $isLinked,
                'link_source' => $linkSource,
                'accepted_invitation' => $acceptedInvitation,
                'endpoints' => [
                    'list_links' => '/api/users/parent-links',
                    'accept_invitation' => '/api/users/parent-links/accept',
                    'revoke_link' => "/api/users/parent-links/{$student->id}",
                ],
            ],
            'data_sources' => [
                'structure' => $this->structureGateway->sourceName(),
                'attendance' => $attendance['source'],
                'leave' => $leaves['source'],
                'policy' => $policyGateway->sourceName(),
                'access' => $linkSource,
            ],
        ];
    }
}
