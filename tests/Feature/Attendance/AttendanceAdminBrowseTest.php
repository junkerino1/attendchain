<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;

class AttendanceAdminBrowseTest extends AttendanceTestCase
{
    private function admin(?int $faculty = null): User
    {
        $user = $this->user('admin');
        $this->row('admins', ['user_id' => $user->id, 'faculty_id' => $faculty ?? $this->facultyId, 'staff_number' => 'BROWSE'.$user->id]);
        return $user;
    }

    public function test_directories_show_entities_before_any_attendance_is_recorded(): void
    {
        $this->actingAs($this->admin());
        $this->getJson('/api/attendance/browse?kind=students')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $this->student->student->id);
        $this->getJson('/api/attendance/browse?kind=courses&student_id='.$this->student->student->id)->assertOk()
            ->assertJsonPath('data.items.0.code', 'M2COURSE');
        $this->getJson('/api/attendance/browse?kind=classes')->assertOk()->assertJsonPath('data.items.0.name', 'M2C');
        $this->getJson('/api/attendance/browse?kind=tutors')->assertOk()->assertJsonPath('data.items.0.name', $this->tutor->name);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_filters_never_expand_faculty_scope_or_allow_other_roles(): void
    {
        $otherFaculty = $this->row('faculties', ['code' => 'OTHER', 'name' => 'Other faculty']);
        $this->actingAs($this->admin($otherFaculty));
        foreach (['students', 'courses', 'classes', 'tutors'] as $kind) {
            $this->getJson('/api/attendance/browse?kind='.$kind.'&student_id='.$this->student->student->id.'&tutor_id='.$this->tutor->tutor->id)
                ->assertOk()->assertJsonCount(0, 'data.items')->assertJsonCount(0, 'data.tutors');
        }
        foreach ([$this->student, $this->tutor] as $user) {
            $this->actingAs($user)->getJson('/api/attendance/browse?kind=students')->assertForbidden();
            $this->getJson('/api/attendance/sessions?tutor_id='.$this->tutor->tutor->id)->assertUnprocessable();
        }
    }

    public function test_student_tutor_week_and_session_order_filters_are_scoped_before_pagination(): void
    {
        $later = $this->session->replicate();
        $later->forceFill(['session_date' => '2026-12-20', 'starts_at' => '2026-12-20 10:00:00', 'ends_at' => '2026-12-20 12:00:00'])->save();
        $this->actingAs($this->admin());
        $filter = '&academic_term_id='.$this->termId.'&student_id='.$this->student->student->id.'&tutor_id='.$this->tutor->tutor->id;
        $this->getJson('/api/attendance/sessions?direction=asc&per_page=1'.$filter)->assertOk()
            ->assertJsonPath('data.sessions.0.session_id', $this->session->id)->assertJsonPath('data.pagination.total', 2);
        $this->getJson('/api/attendance/sessions?direction=asc&academic_week=3'.$filter)->assertOk()
            ->assertJsonCount(1, 'data.sessions')->assertJsonPath('data.sessions.0.session_id', $later->id);
        $this->getJson('/api/attendance/browse?kind=classes&academic_week=2'.$filter)->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/attendance/browse?kind=courses&student_id=999999')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/attendance/sessions?tutor_id=999999')->assertOk()->assertJsonCount(0, 'data.sessions');
    }

    public function test_search_pagination_and_directory_validation(): void
    {
        $this->actingAs($this->admin());
        $this->getJson('/api/attendance/browse?kind=students&per_page=1&search=M2S')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/attendance/browse?kind=students&search=missing')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/attendance/browse?kind=bad')->assertUnprocessable();
        $this->getJson('/api/attendance/browse?kind=students&academic_week=2')->assertUnprocessable();
    }

    public function test_student_course_records_are_ordered_by_academic_date_across_pages_and_week_filters(): void
    {
        $ids = [];
        foreach (['2026-12-06', '2026-12-20', '2026-12-13'] as $date) {
            $session = $date === '2026-12-06' ? $this->session : $this->session->replicate();
            $session->forceFill(['session_date' => $date, 'starts_at' => "$date 10:00:00", 'ends_at' => "$date 12:00:00"])->save();
            CarbonImmutable::setTestNow("$date 02:00:00 UTC");
            app(AttendanceLifecycleService::class)->manual($this->tutor, $session, $this->student->student->id, 'present', 'Tutor confirmed attendance fixture.');
            $ids[$date] = $session->id;
        }
        $this->actingAs($this->admin());
        $scope = '&student_id='.$this->student->student->id.'&academic_term_id='.$this->termId
            .'&course_id='.$this->session->timetableSlot->class->courseOffering->course_id.'&sort=date&direction=asc';
        $this->getJson('/api/attendance/records?per_page=1&page=2'.$scope)->assertOk()
            ->assertJsonPath('data.pagination.total', 3)->assertJsonPath('data.records.0.class_session_id', $ids['2026-12-13']);
        $this->getJson('/api/attendance/records?date_from=2026-12-08&date_to=2026-12-14'.$scope)->assertOk()
            ->assertJsonCount(1, 'data.records')->assertJsonPath('data.records.0.class_session_id', $ids['2026-12-13']);
    }
}
