<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Idempotent Eloquent seeder populating TAR UMT term leave quota policies,
 *              student leave quota ledgers, sample student leave requests, and tutor
 *              class-replacement requests across pending, approved, and rejected states.
 */

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AttendChainModule3Seeder extends Seeder
{
    public function run(): void
    {
        if (AcademicTerm::query()->where('code', '2026-10')->doesntExist()) {
            $this->call(AttendChainModule4And5Seeder::class);
        }

        $password = Hash::make('password');

        $adminUser = User::query()->whereIn('email', ['admin@tarc.edu.my', 'admin@tarumt.edu.my'])->firstOrFail();
        $tutorOngUser = User::query()->whereIn('email', ['tutor.ong@tarc.edu.my', 'tutor.ong@tarumt.edu.my'])->firstOrFail();

        $tutorLimUser = User::query()->updateOrCreate(
            ['email' => 'tutor.lim@tarc.edu.my'],
            ['name' => 'Ms. Lim Siew Mei (Tutor)', 'password' => $password]
        );

        $focs = Faculty::query()->where('code', 'FOCS')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();

        $teacherOng = Teacher::query()->where('staff_number', 'STF-1042')->firstOrFail();
        Teacher::query()->updateOrCreate(
            ['staff_number' => 'STF-1088'],
            [
                'user_id' => $tutorLimUser->id,
                'faculty_id' => $focs->id,
                'name' => 'Ms. Lim Siew Mei',
            ]
        );

        $studentWei = Student::query()->where('student_number', '25WMR09801')->firstOrFail();
        $studentHui = Student::query()->where('student_number', '25WMR09802')->firstOrFail();
        $studentTan = Student::query()->where('student_number', '25WMR09803')->firstOrFail();

        $offeringIp = CourseOffering::query()->where('offering_code', 'BMIT3173-202610')->firstOrFail();
        $offeringDb = CourseOffering::query()->where('offering_code', 'BMCS2013-202610')->firstOrFail();

        $venueLab = Venue::query()->where('code', 'DK-B204')->first()
            ?? Venue::query()->first();

        // 1. Term Default Leave Quota Policy (student_id = NULL)
        LeaveQuota::query()->updateOrCreate(
            [
                'student_id' => null,
                'academic_term_id' => $term->id,
            ],
            [
                'annual_limit' => 10,
                'medical_limit' => 14,
                'emergency_limit' => 5,
                'used_days' => 0,
                'pending_days' => 0,
                'carry_forward_days' => 0,
                'is_active' => true,
                'remarks' => 'TAR UMT 2026-10 standard student leave quota policy',
            ]
        );

        // 2. Per-Student Leave Quota Ledgers
        LeaveQuota::query()->updateOrCreate(
            ['student_id' => $studentWei->id, 'academic_term_id' => $term->id],
            [
                'annual_limit' => 10,
                'medical_limit' => 14,
                'emergency_limit' => 5,
                'used_days' => 2,
                'pending_days' => 1,
                'carry_forward_days' => 0,
                'is_active' => true,
                'remarks' => 'Standard quota ledger for Lim Jia Wei',
            ]
        );

        LeaveQuota::query()->updateOrCreate(
            ['student_id' => $studentHui->id, 'academic_term_id' => $term->id],
            [
                'annual_limit' => 10,
                'medical_limit' => 14,
                'emergency_limit' => 5,
                'used_days' => 0,
                'pending_days' => 1,
                'carry_forward_days' => 0,
                'is_active' => true,
                'remarks' => 'Standard quota ledger for Lim Jia Hui',
            ]
        );

        LeaveQuota::query()->updateOrCreate(
            ['student_id' => $studentTan->id, 'academic_term_id' => $term->id],
            [
                'annual_limit' => 10,
                'medical_limit' => 14,
                'emergency_limit' => 5,
                'used_days' => 0,
                'pending_days' => 0,
                'carry_forward_days' => 0,
                'is_active' => true,
                'remarks' => 'Standard quota ledger for Tan Zhi Hao',
            ]
        );

        // 3. Sample Student Leave Applications
        LeaveRequest::query()->updateOrCreate(
            ['reference_code' => 'LV-202610-0001'],
            [
                'student_id' => $studentWei->id,
                'academic_term_id' => $term->id,
                'course_offering_id' => $offeringIp->id,
                'leave_type' => LeaveRequest::TYPE_MEDICAL,
                'start_date' => '2026-10-13',
                'end_date' => '2026-10-14',
                'total_days' => 2,
                'reason' => 'Hospital medical checkup and recovery with official MC attached.',
                'attachment_name' => 'mc_25WMR09801_oct13.pdf',
                'attachment_reference' => 'leaves/202610/mc_25WMR09801_oct13.pdf',
                'status' => LeaveRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => $adminUser->id,
                'review_remarks' => 'Verified clinic medical certificate.',
                'reviewed_at' => now()->subDays(12),
                'attendance_synced_at' => now()->subDays(12),
                'metadata' => ['attendance_sync' => ['source' => 'local_event_recorded', 'outcome' => 'excused']],
            ]
        );

        LeaveRequest::query()->updateOrCreate(
            ['reference_code' => 'LV-202611-0002'],
            [
                'student_id' => $studentWei->id,
                'academic_term_id' => $term->id,
                'course_offering_id' => $offeringDb->id,
                'leave_type' => LeaveRequest::TYPE_COMPASSIONATE,
                'start_date' => '2026-11-18',
                'end_date' => '2026-11-18',
                'total_days' => 1,
                'reason' => 'Immediate family emergency travel to Penang.',
                'attachment_name' => 'supporting_letter.pdf',
                'attachment_reference' => 'leaves/202611/supporting_letter.pdf',
                'status' => LeaveRequest::STATUS_PENDING,
                'metadata' => ['submitted_by_user_id' => $studentWei->user_id],
            ]
        );

        LeaveRequest::query()->updateOrCreate(
            ['reference_code' => 'LV-202611-0003'],
            [
                'student_id' => $studentHui->id,
                'academic_term_id' => $term->id,
                'course_offering_id' => $offeringIp->id,
                'leave_type' => LeaveRequest::TYPE_ACADEMIC_EVENT,
                'start_date' => '2026-11-20',
                'end_date' => '2026-11-20',
                'total_days' => 1,
                'reason' => 'Representing TAR UMT FOCS at National Inter-Varsity Programming Competition.',
                'attachment_name' => 'focs_competition_nomination.pdf',
                'attachment_reference' => 'leaves/202611/focs_competition_nomination.pdf',
                'status' => LeaveRequest::STATUS_PENDING,
                'metadata' => ['submitted_by_user_id' => $studentHui->user_id],
            ]
        );

        LeaveRequest::query()->updateOrCreate(
            ['reference_code' => 'LV-202610-0004'],
            [
                'student_id' => $studentTan->id,
                'academic_term_id' => $term->id,
                'course_offering_id' => $offeringDb->id,
                'leave_type' => LeaveRequest::TYPE_PERSONAL,
                'start_date' => '2026-10-22',
                'end_date' => '2026-10-22',
                'total_days' => 1,
                'reason' => 'Personal errand without supporting documentation.',
                'status' => LeaveRequest::STATUS_REJECTED,
                'reviewed_by_user_id' => $adminUser->id,
                'review_remarks' => 'Personal leave during practical assessment requires prior tutor endorsement.',
                'reviewed_at' => now()->subDays(8),
                'metadata' => ['submitted_by_user_id' => $studentTan->user_id],
            ]
        );

        // 4. Sample Tutor Class Replacement Requests
        $sessions = ClassSession::query()
            ->whereHas('timetableSlot.class', function ($q) use ($teacherOng): void {
                $q->where('teacher_id', $teacherOng->id);
            })
            ->orderBy('session_date')
            ->get();

        if ($sessions->count() >= 2) {
            $firstSession = $sessions[0];
            $secondSession = $sessions[1];

            ClassReplacementRequest::query()->updateOrCreate(
                ['reference_code' => 'CR-202610-0001'],
                [
                    'class_session_id' => $firstSession->id,
                    'teacher_id' => $teacherOng->id,
                    'course_offering_id' => $offeringIp->id,
                    'proposed_venue_id' => $venueLab?->id,
                    'proposed_date' => '2026-10-31',
                    'proposed_start_time' => '10:00:00',
                    'proposed_end_time' => '12:00:00',
                    'reason' => 'Make-up practical session due to public holiday on Tuesday.',
                    'status' => ClassReplacementRequest::STATUS_APPROVED,
                    'has_venue_conflict' => false,
                    'has_tutor_conflict' => false,
                    'reviewed_by_user_id' => $adminUser->id,
                    'review_remarks' => 'Approved Saturday morning lab slot.',
                    'reviewed_at' => now()->subDays(10),
                    'metadata' => ['submitted_by_user_id' => $tutorOngUser->id],
                ]
            );

            ClassReplacementRequest::query()->updateOrCreate(
                ['reference_code' => 'CR-202611-0002'],
                [
                    'class_session_id' => $secondSession->id,
                    'teacher_id' => $teacherOng->id,
                    'course_offering_id' => $offeringIp->id,
                    'proposed_venue_id' => $venueLab?->id,
                    'proposed_date' => '2026-11-28',
                    'proposed_start_time' => '14:00:00',
                    'proposed_end_time' => '16:00:00',
                    'reason' => 'Official university academic workshop attendance; rescheduling practical to Saturday afternoon.',
                    'status' => ClassReplacementRequest::STATUS_PENDING,
                    'has_venue_conflict' => false,
                    'has_tutor_conflict' => false,
                    'metadata' => ['submitted_by_user_id' => $tutorOngUser->id],
                ]
            );
        }
    }
}
