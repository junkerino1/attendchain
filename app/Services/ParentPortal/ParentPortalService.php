<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Application service assembling linked-student attendance, timetable sessions,
 *              leave statuses, and parent-scoped alerts strictly for authorized linked parents.
 */

namespace App\Services\ParentPortal;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Contracts\Integration\LeaveDataGatewayInterface;
use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\AnalyticsAlertPolicy;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

class ParentPortalService
{
    public function __construct(
        private readonly UserAccessGatewayInterface $userAccessGateway,
        private readonly AcademicStructureGatewayInterface $structureGateway,
        private readonly AttendanceDataGatewayInterface $attendanceGateway,
        private readonly LeaveDataGatewayInterface $leaveGateway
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

        return Student::query()
            ->with(['cohort.programme.faculty', 'user:id,name,email'])
            ->whereIn('id', $studentIds)
            ->orderBy('student_number')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function buildStudentOverview(User $parentUser, Student $student, ?int $academicTermId = null): array
    {
        $schedule = $this->structureGateway->getStudentScheduleOverview($student->id, $academicTermId);
        $attendance = $this->attendanceGateway->getStudentAttendanceDetail($student->id, $academicTermId);
        $leaves = $this->leaveGateway->getStudentLeaveOverview($student->id, $academicTermId);
        $policy = AnalyticsAlertPolicy::resolveEffectivePolicy($academicTermId);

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
            'data_sources' => [
                'structure' => $this->structureGateway->sourceName(),
                'attendance' => $attendance['source'],
                'leave' => $leaves['source'],
                'access' => $this->userAccessGateway->sourceName(),
            ],
        ];
    }
}
