<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicLevelCourse;
use App\Models\AcademicTerm;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseOfferingLevel;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Tutor;
use App\Models\TeachingClass;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Session202701Seeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $term = AcademicTerm::firstOrCreate(['code' => '202701'], [
                'start_date' => '2027-01-18',
                'end_date' => '2027-04-25',
            ]);
            $faculty = Faculty::firstOrCreate(['code' => 'FOCS'], [
                'name' => 'Faculty of Computer Science',
            ]);

            $programmes = [
                'RSD' => 'Degree In Software System Development',
                'RIS' => 'Degree in Information Security',
            ];
            $levels = [];
            $groups = [];
            foreach ($programmes as $code => $name) {
                $programme = Programme::firstOrCreate(['code' => $code], [
                    'faculty_id' => $faculty->id,
                    'name' => $name,
                ]);
                $cohort = Cohort::firstOrCreate([
                    'programme_id' => $programme->id,
                    'intake_code' => '202701',
                ]);
                $levels[$code] = AcademicLevel::firstOrCreate([
                    'programme_id' => $programme->id,
                    'year_number' => 2,
                    'semester_number' => 3,
                ]);
                foreach (range(1, 5) as $number) {
                    $groups[$code][$number] = AcademicGroup::firstOrCreate([
                        'cohort_id' => $cohort->id,
                        'academic_level_id' => $levels[$code]->id,
                        'academic_term_id' => $term->id,
                        'group_number' => $number,
                    ])->id;
                }
            }

            // Hours per weekly meeting, in lecture/tutorial/practical order.
            $courses = [
                'BMCS2063' => ['DATA STRUCTURES AND ALGORITHMS', ['RSD'], [2, 1, 2]],
                'BMCS2053' => ['OBJECT-ORIENTED ANALYSIS AND DESIGN', ['RSD', 'RIS'], [2, 1, 2]],
                'BMSE2163' => ['SOFTWARE ENGINEERING', ['RSD'], [2, 1, 0]],
                'BMIT2203' => ['HUMAN COMPUTER INTERACTION', ['RSD'], [2, 0, 2]],
                'BMIT2013' => ['WEB-BASED INTEGRATED SYSTEMS', ['RSD'], [2, 0, 2]],
                'BMMS1653' => ['DISCRETE STRUCTURES', ['RIS'], [2, 1, 0]],
                'BMIT2043' => ['INTRODUCTION TO INTERNET SECURITY', ['RIS'], [2, 1, 0]],
                'BMIS2113' => ['INFORMATION TECHNOLOGY INFRASTRUCTURE', ['RIS'], [2, 1, 0]],
                'BMCS2003' => ['ARTIFICIAL INTELLIGENCE', ['RIS'], [2, 1, 2]],
            ];

            foreach ($courses as $code => [$name, $participants, [$lecture, $tutorial, $practical]]) {
                $course = Course::firstOrCreate(['code' => $code], ['name' => $name, 'faculty_id' => $faculty->id]);
                $offering = CourseOffering::firstOrCreate(['offering_code' => "202701-{$code}"], [
                    'course_id' => $course->id,
                    'academic_term_id' => $term->id,
                ]);
                $tutor = Tutor::firstOrCreate(['staff_number' => "202701-{$code}"], [
                    'faculty_id' => $faculty->id,
                ]);

                $lectureGroups = [];
                foreach ($participants as $programmeCode) {
                    $level = $levels[$programmeCode];
                    AcademicLevelCourse::firstOrCreate([
                        'course_id' => $course->id,
                        'academic_level_id' => $level->id,
                    ], ['requirement_type' => 'compulsory']);
                    CourseOfferingLevel::firstOrCreate([
                        'course_offering_id' => $offering->id,
                        'academic_level_id' => $level->id,
                    ]);

                    foreach ($groups[$programmeCode] as $number => $groupId) {
                        $lectureGroups[] = $groupId;
                        $section = "{$programmeCode}2S3G{$number}";
                        if ($tutorial > 0) {
                            $this->addClass($offering, $tutor, "{$code}-T-{$section}", 'tutorial', $tutorial, 'classroom', [$groupId]);
                        }
                        if ($practical > 0) {
                            $this->addClass($offering, $tutor, "{$code}-P-{$section}", 'practical', $practical, 'lab', [$groupId]);
                        }
                    }
                }

                $this->addClass($offering, $tutor, "{$code}-L01", 'lecture', $lecture, 'hall', $lectureGroups);
            }
        });
    }

    private function addClass(
        CourseOffering $offering,
        Tutor $tutor,
        string $code,
        string $type,
        int $hours,
        string $venueType,
        array $groupIds,
    ): void {
        $class = TeachingClass::firstOrCreate([
            'course_offering_id' => $offering->id,
            'class_code' => $code,
        ], [
            'tutor_id' => $tutor->id,
            'class_type' => $type,
            'duration_minutes' => $hours * 60,
            'sessions_per_week' => 1,
            'required_venue_type' => $venueType,
        ]);

        $class->academicGroups()->syncWithoutDetaching($groupIds);
    }
}
