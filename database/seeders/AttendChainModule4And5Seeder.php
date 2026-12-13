<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 (Academic Analytics) & Module 5 (Parent Portal & Notification Management)
 * Description: Idempotent Eloquent seeder populating TAR UMT academic structure, demo users,
 *              parent-student links, timetables, sessions, and alert threshold policies for standalone testing.
 */

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\AnalyticsAlertPolicy;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\Tutor;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AttendChainModule4And5Seeder extends Seeder
{
    public function run(): void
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

        foreach ([[$adminUser, 'admin'], [$parentLim, 'parent'], [$parentTan, 'parent'], [$tutorUser, 'tutor'], [$studentUser1, 'student'], [$studentUser2, 'student'], [$studentUser3, 'student']] as [$user, $role]) {
            $user->forceFill(['role' => $role, 'status' => 'active'])->save();
        }

        $focs = Faculty::query()->firstOrCreate(
            ['code' => 'FOCS'],
            ['name' => 'Faculty of Computing and Information Technology']
        );

        $adminProfile = $adminUser->admin()->firstOrCreate([], ['faculty_id' => $focs->id, 'staff_number' => 'M45-DEMO-ADMIN']);
        if ($adminProfile->faculty_id === null) {
            $adminProfile->forceFill(['faculty_id' => $focs->id])->save();
        }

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
                ['user_id' => null, 'cohort_id' => $cohort->id]
            ),
        ];

        foreach ($students as $student) {
            StudentGroup::query()->firstOrCreate(
                ['student_id' => $student->id, 'academic_term_id' => $term->id],
                ['academic_group_id' => $group1->id]
            );
        }

        $parentLim->children()->syncWithoutDetaching([$students[0]->id, $students[1]->id]);
        $parentTan->children()->syncWithoutDetaching([$students[2]->id]);

        $teacher = Tutor::query()->updateOrCreate(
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
                'tutor_id' => $teacher->id,
                'class_type' => 'practical',
                'duration_minutes' => 120,
                'sessions_per_week' => 1,
                'required_venue_type' => 'lab',
            ]
        );

        $classDbLec = TeachingClass::query()->firstOrCreate(
            ['course_offering_id' => $offeringDb->id, 'class_code' => 'L1'],
            [
                'tutor_id' => $teacher->id,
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

        // Create 8 completed past sessions + 2 upcoming scheduled sessions per slot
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
                        'status' => $status,
                    ]);
                }
            }
        }

        // Module 4 owned alert threshold policy
        AnalyticsAlertPolicy::query()->updateOrCreate(
            ['academic_term_id' => $term->id],
            [
                'min_attendance_percentage' => 80.00,
                'late_warning_threshold' => 3,
                'alert_cooldown_days' => 7,
                'is_active' => true,
            ]
        );

    }
}
