<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Idempotent Eloquent seeder populating TAR UMT term leave quota policies,
 *              student leave quota ledgers, sample student leave requests, and tutor
 *              class-replacement requests across pending, approved, and rejected states.
 */

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\ClassGroup;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AttendChainModule3Seeder extends Seeder
{
    public function run(): void
    {
        $this->ensurePrerequisites();

        $password = Hash::make('password');

        $adminUser = User::query()->where('email', 'admin@tarc.edu.my')->firstOrFail();
        $tutorOngUser = User::query()->where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();

        $tutorLimUser = User::query()->updateOrCreate(
            ['email' => 'tutor.lim@tarc.edu.my'],
            ['name' => 'Ms. Lim Siew Mei (Tutor)', 'password' => $password]
        );
        $tutorLimUser->forceFill(['role' => 'tutor', 'status' => 'active'])->save();

        $focs = Faculty::query()->where('code', 'FOCS')->firstOrFail();
        $term = AcademicTerm::query()->where('code', '2026-10')->firstOrFail();

        $tutorOng = Tutor::query()->where('staff_number', 'STF-1042')->firstOrFail();
        Tutor::query()->updateOrCreate(
            ['staff_number' => 'STF-1088'],
            [
                'user_id' => $tutorLimUser->id,
                'faculty_id' => $focs->id,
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
                'used_days' => 0,
                'pending_days' => 0,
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
            ->whereHas('timetableSlot.class', function ($q) use ($tutorOng): void {
                $q->where('tutor_id', $tutorOng->id);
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
                    'tutor_id' => $tutorOng->id,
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
                    'tutor_id' => $tutorOng->id,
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

    private function ensurePrerequisites(): void
    {
        $password = Hash::make('password');

        $adminUser = User::query()->updateOrCreate(
            ['email' => 'admin@tarc.edu.my'],
            ['name' => 'Dr. Siti Faculty Admin', 'password' => $password]
        );

        $parentLim = User::query()->updateOrCreate(
            ['email' => 'parent.lim@tarc.edu.my'],
            ['name' => 'Mr. Lim Kok Seng (Parent)', 'password' => $password]
        );

        $parentTan = User::query()->updateOrCreate(
            ['email' => 'parent.tan@tarc.edu.my'],
            ['name' => 'Mdm. Tan Mei Ling (Parent)', 'password' => $password]
        );

        $tutorUser = User::query()->updateOrCreate(
            ['email' => 'tutor.ong@tarc.edu.my'],
            ['name' => 'Mr. Ong Wei Ming (Tutor)', 'password' => $password]
        );

        $studentUser1 = User::query()->updateOrCreate(
            ['email' => 'student.wei@tarc.edu.my'],
            ['name' => 'Lim Jia Wei', 'password' => $password]
        );

        $studentUser2 = User::query()->updateOrCreate(
            ['email' => 'student.hui@tarc.edu.my'],
            ['name' => 'Lim Jia Hui', 'password' => $password]
        );

        $studentUser3 = User::query()->updateOrCreate(
            ['email' => 'student.tan@tarc.edu.my'],
            ['name' => 'Tan Zhi Hao', 'password' => $password]
        );

        $studentUser4 = User::query()->updateOrCreate(
            ['email' => 'student.wong@tarc.edu.my'],
            ['name' => 'Wong Kar Yan', 'password' => $password]
        );

        foreach ([
            [$adminUser, 'admin'],
            [$parentLim, 'parent'],
            [$parentTan, 'parent'],
            [$tutorUser, 'tutor'],
            [$studentUser1, 'student'],
            [$studentUser2, 'student'],
            [$studentUser3, 'student'],
            [$studentUser4, 'student'],
        ] as [$user, $role]) {
            $user->forceFill(['role' => $role, 'status' => 'active'])->save();
        }

        $focs = Faculty::query()->firstOrCreate(
            ['code' => 'FOCS'],
            ['name' => 'Faculty of Computing and Information Technology']
        );

        $programme = Programme::query()->firstOrCreate(
            ['code' => 'RSD'],
            ['faculty_id' => $focs->id, 'name' => 'Bachelor of Information Technology (Software Systems Development)']
        );

        $cohort = Cohort::query()->firstOrCreate(
            ['programme_id' => $programme->id, 'intake_code' => '202506']
        );

        $level = AcademicLevel::query()->firstOrCreate([
            'programme_id' => $programme->id,
            'year_number' => 2,
            'semester_number' => 1,
        ]);

        $term = AcademicTerm::query()->firstOrCreate(
            ['code' => '2026-10'],
            ['start_date' => '2026-10-05', 'end_date' => '2027-01-24']
        );

        $group1 = AcademicGroup::query()->firstOrCreate([
            'cohort_id' => $cohort->id,
            'academic_level_id' => $level->id,
            'academic_term_id' => $term->id,
            'group_number' => 1,
        ]);

        $students = [
            Student::query()->updateOrCreate(
                ['student_number' => '25WMR09801'],
                ['user_id' => $studentUser1->id, 'cohort_id' => $cohort->id]
            ),
            Student::query()->updateOrCreate(
                ['student_number' => '25WMR09802'],
                ['user_id' => $studentUser2->id, 'cohort_id' => $cohort->id]
            ),
            Student::query()->updateOrCreate(
                ['student_number' => '25WMR09803'],
                ['user_id' => $studentUser3->id, 'cohort_id' => $cohort->id]
            ),
            Student::query()->updateOrCreate(
                ['student_number' => '25WMR09804'],
                ['user_id' => $studentUser4->id, 'cohort_id' => $cohort->id]
            ),
        ];

        if (Schema::hasTable('parent_student')) {
            $parentLim->children()->syncWithoutDetaching([$students[0]->id, $students[1]->id]);
            $parentTan->children()->syncWithoutDetaching([$students[2]->id]);
        }

        foreach ($students as $student) {
            StudentGroup::query()->firstOrCreate(
                ['student_id' => $student->id, 'academic_term_id' => $term->id],
                ['academic_group_id' => $group1->id]
            );
        }

        $tutor = Tutor::query()->updateOrCreate(
            ['staff_number' => 'STF-1042'],
            ['user_id' => $tutorUser->id, 'faculty_id' => $focs->id]
        );

        $venueLab = Venue::query()->firstOrCreate(
            ['code' => 'DK-B204'],
            ['venue_type' => 'lab', 'capacity' => 40, 'access_type' => 'all']
        );

        $venueHall = Venue::query()->firstOrCreate(
            ['code' => 'H-A101'],
            ['venue_type' => 'hall', 'capacity' => 120, 'access_type' => 'all']
        );

        $courseIp = Course::query()->firstOrCreate(
            ['code' => 'BMIT3173'],
            ['name' => 'Integrative Programming', 'faculty_id' => $focs->id]
        );

        $courseDb = Course::query()->firstOrCreate(
            ['code' => 'BMCS2013'],
            ['name' => 'Database Systems', 'faculty_id' => $focs->id]
        );

        $offeringIp = CourseOffering::query()->firstOrCreate(
            ['offering_code' => 'BMIT3173-202610'],
            ['course_id' => $courseIp->id, 'academic_term_id' => $term->id]
        );

        $offeringDb = CourseOffering::query()->firstOrCreate(
            ['offering_code' => 'BMCS2013-202610'],
            ['course_id' => $courseDb->id, 'academic_term_id' => $term->id]
        );

        $classIpPrac = TeachingClass::query()->firstOrCreate(
            ['course_offering_id' => $offeringIp->id, 'class_code' => 'P1'],
            [
                'tutor_id' => $tutor->id,
                'class_type' => 'practical',
                'duration_minutes' => 120,
                'sessions_per_week' => 1,
                'required_venue_type' => 'lab',
            ]
        );

        $classDbLec = TeachingClass::query()->firstOrCreate(
            ['course_offering_id' => $offeringDb->id, 'class_code' => 'L1'],
            [
                'tutor_id' => $tutor->id,
                'class_type' => 'lecture',
                'duration_minutes' => 120,
                'sessions_per_week' => 1,
                'required_venue_type' => 'hall',
            ]
        );

        ClassGroup::query()->firstOrCreate(['class_id' => $classIpPrac->id, 'academic_group_id' => $group1->id]);
        ClassGroup::query()->firstOrCreate(['class_id' => $classDbLec->id, 'academic_group_id' => $group1->id]);

        $timetable = Timetable::query()->firstOrCreate(
            ['academic_term_id' => $term->id, 'version' => 1],
            ['status' => 'published']
        );

        $slotIp = TimetableSlot::query()->firstOrCreate(
            [
                'timetable_id' => $timetable->id,
                'class_id' => $classIpPrac->id,
                'day_of_week' => 2,
                'start_time' => '09:00:00',
            ],
            [
                'venue_id' => $venueLab->id,
                'end_time' => '11:00:00',
                'is_locked' => true,
            ]
        );

        $slotDb = TimetableSlot::query()->firstOrCreate(
            [
                'timetable_id' => $timetable->id,
                'class_id' => $classDbLec->id,
                'day_of_week' => 4,
                'start_time' => '14:00:00',
            ],
            [
                'venue_id' => $venueHall->id,
                'end_time' => '16:00:00',
                'is_locked' => true,
            ]
        );

        foreach ([$slotIp, $slotDb] as $slot) {
            for ($w = 0; $w < 10; $w++) {
                $date = now()->subWeeks(7 - $w)->startOfWeek()->addDays($slot->day_of_week - 1);
                $status = $w < 8 ? 'completed' : 'scheduled';
                $existing = ClassSession::query()
                    ->where('timetable_slot_id', $slot->id)
                    ->whereDate('session_date', $date->toDateString())
                    ->first();

                if ($existing === null) {
                    ClassSession::query()->create([
                        'timetable_slot_id' => $slot->id,
                        'session_date' => $date->toDateString(),
                        'starts_at' => $date->copy()->setTimeFromTimeString($slot->start_time),
                        'ends_at' => $date->copy()->setTimeFromTimeString($slot->end_time),
                        'venue_id' => $slot->venue_id,
                        'status' => $status,
                    ]);
                }
            }
        }
    }
}
