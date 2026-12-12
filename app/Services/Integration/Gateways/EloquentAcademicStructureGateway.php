<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Gateway retrieving TAR UMT academic structure, enrollments, and timetable sessions
 *              via Module 1 Eloquent ORM models (or Module 1 REST API when HTTP mode is enabled).
 */

namespace App\Services\Integration\Gateways;

use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Models\Tutor;
use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Support\Collection;

class EloquentAcademicStructureGateway implements AcademicStructureGatewayInterface
{
    private string $lastSource = 'eloquent_orm';

    private bool $batchCacheEnabled = false;

    /** @var array<string, array{source: string, rows: Collection}> */
    private array $batchEnrollmentCache = [];

    public function __construct(
        private readonly AttendChainApiProxy $apiProxy
    ) {
    }

    public function beginBatchCache(): void
    {
        $this->batchCacheEnabled = true;
        $this->batchEnrollmentCache = [];
    }

    public function endBatchCache(): void
    {
        $this->batchCacheEnabled = false;
        $this->batchEnrollmentCache = [];
    }

    public function sourceName(): string
    {
        return $this->lastSource;
    }

    public function getFilterOptions(): array
    {
        $terms = AcademicTerm::query()
            ->orderByDesc('start_date')
            ->get(['id', 'code', 'start_date', 'end_date']);

        $faculties = Faculty::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $courseOfferings = CourseOffering::query()
            ->with(['course:id,code,name', 'academicTerm:id,code'])
            ->orderBy('offering_code')
            ->get(['id', 'course_id', 'academic_term_id', 'offering_code']);

        if (request()->user()?->getRawOriginal('role') === 'tutor') {
            $assigned = TeachingClass::query()->where('tutor_id', request()->user()->tutor?->id ?? 0)->pluck('course_offering_id');
            $courseOfferings = $courseOfferings->whereIn('id', $assigned)->values();
            $termIds = $courseOfferings->pluck('academic_term_id')->unique();
            $terms = $terms->whereIn('id', $termIds)->values();
            $faculties = $faculties->where('id', request()->user()->tutor?->faculty_id)->values();
        }

        $facultyId = request()->user()?->admin?->faculty_id;
        $tutors = $facultyId === null ? [] : Tutor::query()
            ->teachingInFaculty($facultyId)
            ->with('user:id,name')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Tutor $tutor) => ['id' => $tutor->id, 'name' => $tutor->name])
            ->values()
            ->all();

        return [
            'tutors' => $tutors,
            'terms' => $terms,
            'faculties' => $faculties,
            'course_offerings' => $courseOfferings,
        ];
    }

    public function getEnrollmentRows(AnalyticsFilter $filter): Collection
    {
        $actor = request()->user();
        $cacheKey = null;
        if ($this->batchCacheEnabled) {
            $cacheKey = ($actor?->id ?? 'guest').'|'.json_encode($filter->toArray());
            if (array_key_exists($cacheKey, $this->batchEnrollmentCache)) {
                $this->lastSource = $this->batchEnrollmentCache[$cacheKey]['source'];

                return $this->batchEnrollmentCache[$cacheKey]['rows'];
            }
        }

        if ($filter->tutorId === null && $this->apiProxy->isModuleHttpEnabled('course_timetable') && $actor?->getRawOriginal('role') !== 'tutor') {
            $remote = $this->apiProxy->get('course_timetable', 'overview', $filter->toArray());
            if (is_array($remote) && isset($remote['enrollments']) && is_array($remote['enrollments'])) {
                $this->lastSource = 'module1_api';
                $result = collect($remote['enrollments']);
                if ($cacheKey !== null) {
                    $this->batchEnrollmentCache[$cacheKey] = ['source' => $this->lastSource, 'rows' => $result];
                }

                return $result;
            }
        }

        $this->lastSource = 'eloquent_orm';

        $query = TeachingClass::query()
            ->with([
                'courseOffering.course',
                'courseOffering.academicTerm',
                'tutor.user',
                'academicGroups.cohort.programme.faculty',
                'academicGroups.students.user',
                'timetableSlots.timetable',
                'timetableSlots.classSessions' => function ($sessionQuery) use ($filter): void {
                    if ($filter->dateFrom !== null) {
                        $sessionQuery->whereDate('session_date', '>=', $filter->dateFrom);
                    }
                    if ($filter->dateTo !== null) {
                        $sessionQuery->whereDate('session_date', '<=', $filter->dateTo);
                    }
                },
            ]);

        if ($filter->academicTermId !== null) {
            $query->whereHas('courseOffering', function ($q) use ($filter): void {
                $q->where('academic_term_id', $filter->academicTermId);
            });
        }

        if ($filter->courseOfferingId !== null) {
            $query->where('course_offering_id', $filter->courseOfferingId);
        }

        if ($filter->facultyId !== null) {
            $query->whereHas('academicGroups.cohort.programme', function ($q) use ($filter): void {
                $q->where('faculty_id', $filter->facultyId);
            });
        }

        $actor = request()->user();
        if ($actor && $actor->getRawOriginal('role') === 'tutor') {
            $query->where('tutor_id', $actor->tutor?->id ?? 0);
        }
        if ($filter->tutorId !== null) {
            $query->where('tutor_id', $filter->tutorId)
                ->whereHas('courseOffering.course', fn ($course) => $course->where('faculty_id', $actor->admin->faculty_id));
        }
        $teachingClasses = $query->get();
        $rows = collect();

        foreach ($teachingClasses as $teachingClass) {
            $offering = $teachingClass->courseOffering;
            $course = $offering?->course;
            $term = $offering?->academicTerm;

            if ($offering === null || $course === null || $term === null) {
                continue;
            }

            $sessions = $teachingClass->timetableSlots
                ->filter(fn ($slot) => $slot->timetable === null || $slot->timetable->status !== 'archived')
                ->flatMap(fn ($slot) => $slot->classSessions)
                ->filter(fn ($session) => $session->status !== 'cancelled');

            $totalScheduledSessions = $sessions->count();
            $completedSessions = $sessions->where('status', 'completed')->count();

            foreach ($teachingClass->academicGroups as $group) {
                $faculty = $group->cohort?->programme?->faculty;
                $programme = $group->cohort?->programme;

                if ($filter->facultyId !== null && $faculty?->id !== $filter->facultyId) {
                    continue;
                }

                foreach ($group->students as $student) {
                    $rows->push([
                        'student_id' => $student->id,
                        'student_user_id' => $student->user_id,
                        'student_number' => $student->student_number,
                        'student_name' => $student->name,
                        'student_email' => $student->user?->email,
                        'academic_term_id' => $term->id,
                        'academic_term_code' => $term->code,
                        'faculty_id' => $faculty?->id,
                        'faculty_code' => $faculty?->code ?? 'N/A',
                        'programme_code' => $programme?->code ?? 'N/A',
                        'academic_group_id' => $group->id,
                        'academic_group_label' => sprintf(
                            '%s-G%d',
                            $group->cohort?->intake_code ?? 'GRP',
                            $group->group_number
                        ),
                        'course_offering_id' => $offering->id,
                        'offering_code' => $offering->offering_code,
                        'course_id' => $course->id,
                        'course_code' => $course->code,
                        'course_name' => $course->name,
                        'class_id' => $teachingClass->id,
                        'class_code' => $teachingClass->class_code,
                        'class_type' => $teachingClass->class_type,
                        'teacher_name' => $teachingClass->tutor?->name ?? 'Unassigned',
                        'total_scheduled_sessions' => $totalScheduledSessions,
                        'completed_sessions' => $completedSessions,
                    ]);
                }
            }
        }

        $result = $rows->values();
        if ($cacheKey !== null) {
            $this->batchEnrollmentCache[$cacheKey] = ['source' => $this->lastSource, 'rows' => $result];
        }

        return $result;
    }

    public function getStudentScheduleOverview(int $studentId, ?int $academicTermId = null): array
    {
        $student = Student::query()
            ->with([
                'user:id,name,email',
                'cohort.programme.faculty',
                'academicGroups' => function ($groupQuery) use ($academicTermId): void {
                    if ($academicTermId !== null) {
                        $groupQuery->where('academic_groups.academic_term_id', $academicTermId);
                    }
                    $groupQuery->with([
                        'academicTerm:id,code,start_date,end_date',
                        'academicLevel:id,year_number,semester_number',
                        'classes.courseOffering.course',
                        'classes.courseOffering.academicTerm',
                        'classes.tutor.user',
                        'classes.timetableSlots' => function ($slotQuery): void {
                            $slotQuery->with([
                                'timetable:id,academic_term_id,version,status',
                                'venue:id,code,venue_type',
                                'classSessions' => function ($sessionQuery): void {
                                    $sessionQuery->orderBy('starts_at');
                                },
                            ]);
                        },
                    ]);
                },
            ])
            ->findOrFail($studentId);

        $weeklySlots = collect();
        $sessions = collect();
        $courseOfferings = collect();

        foreach ($student->academicGroups as $group) {
            foreach ($group->classes as $teachingClass) {
                $offering = $teachingClass->courseOffering;
                $course = $offering?->course;

                if ($offering !== null && $course !== null) {
                    $courseOfferings->put($offering->id, [
                        'course_offering_id' => $offering->id,
                        'offering_code' => $offering->offering_code,
                        'course_code' => $course->code,
                        'course_name' => $course->name,
                        'academic_term_id' => $offering->academic_term_id,
                        'academic_term_code' => $offering->academicTerm?->code ?? '',
                    ]);
                }

                foreach ($teachingClass->timetableSlots as $slot) {
                    if ($slot->timetable?->status !== 'published' || $slot->timetable->academic_term_id !== $group->academic_term_id) {
                        continue;
                    }

                    $weeklySlots->push([
                        'slot_id' => $slot->id,
                        'academic_term_code' => $group->academicTerm?->code ?? '',
                        'course_code' => $course?->code ?? '',
                        'course_name' => $course?->name ?? '',
                        'class_code' => $teachingClass->class_code,
                        'class_type' => $teachingClass->class_type,
                        'teacher_name' => $teachingClass->tutor?->name ?? '',
                        'venue_code' => $slot->venue?->code ?? 'TBA',
                        'day_of_week' => $slot->day_of_week,
                        'start_time' => $slot->start_time,
                        'end_time' => $slot->end_time,
                    ]);

                    foreach ($slot->classSessions as $session) {
                        $sessions->push([
                            'session_id' => $session->id,
                            'course_code' => $course?->code ?? '',
                            'course_name' => $course?->name ?? '',
                            'class_code' => $teachingClass->class_code,
                            'class_type' => $teachingClass->class_type,
                            'venue_code' => $slot->venue?->code ?? 'TBA',
                            'session_date' => $session->session_date?->toDateString(),
                            'starts_at' => $session->starts_at?->toIso8601String(),
                            'ends_at' => $session->ends_at?->toIso8601String(),
                            'status' => $session->status,
                        ]);
                    }
                }
            }
        }

        return [
            'student' => [
                'id' => $student->id,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'email' => $student->user?->email,
                'programme_code' => $student->cohort?->programme?->code,
                'programme_name' => $student->cohort?->programme?->name,
                'faculty_code' => $student->cohort?->programme?->faculty?->code,
                'intake_code' => $student->cohort?->intake_code,
            ],
            'course_offerings' => $courseOfferings->values()->all(),
            'weekly_timetable' => $weeklySlots->sortBy(['day_of_week', 'start_time'])->values()->all(),
            'sessions' => $sessions->sortBy('starts_at')->values()->all(),
        ];
    }
}
