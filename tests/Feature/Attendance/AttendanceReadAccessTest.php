<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Services\ApiJwt;
use App\Services\Attendance\AttendanceHistory;
use App\Services\Attendance\AttendanceLifecycleService;

class AttendanceReadAccessTest extends AttendanceTestCase
{
    private function record(): AttendanceRecord
    {
        $window = $this->open();
        $record = app(AttendanceLifecycleService::class)->manual($this->tutor, $this->session,
            $this->student->student->id, 'present', 'Tutor confirmed the attendance fixture.');
        $record->forceFill(['is_flagged' => true, 'flag_reasons' => ['location_missing'], 'check_in_ip' => '198.51.100.1'])->save();
        app(AttendanceHistory::class)->record($window, $record, $this->tutor, 'attendance.flags_updated', null,
            ['is_flagged' => true, 'flag_reasons' => ['location_missing'], 'check_in_ip' => '198.51.100.1']);
        return $record;
    }

    public function test_parent_bearer_token_can_read_linked_child_records_and_history_without_staff_telemetry(): void
    {
        $record = $this->record();
        $parent = $this->user('parent');
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $this->student->student->id]);
        $this->withToken(app(ApiJwt::class)->issue($parent))->getJson('/api/attendance/records/'.$record->id)->assertOk()
            ->assertJsonPath('data.id', $record->id)->assertJsonMissingPath('data.check_in_ip')->assertJsonMissingPath('data.flag_reasons');
        $this->getJson('/api/attendance/records?student_id='.$record->student_id)->assertOk()->assertJsonCount(1, 'data.records')
            ->assertJsonMissingPath('data.records.0.check_in_ip');
        $this->getJson('/api/attendance/records/'.$record->id.'/changes')->assertOk()
            ->assertJsonMissingPath('data.changes.0.after_values.check_in_ip')
            ->assertJsonMissingPath('data.changes.0.after_values.flag_reasons');
    }

    public function test_parent_cannot_read_an_unlinked_student_or_a_whole_roster_or_mutate_attendance(): void
    {
        $record = $this->record();
        $parent = $this->user('parent');
        $this->withToken(app(ApiJwt::class)->issue($parent))->getJson('/api/attendance/records/'.$record->id)->assertForbidden();
        $this->getJson('/api/attendance/records/'.$record->id.'/changes')->assertForbidden();
        $this->getJson('/api/attendance/records?student_id='.$record->student_id)->assertForbidden();
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $record->student_id]);
        $this->getJson($this->api('/'.$this->session->id.'/roster'))->assertForbidden();
        $this->getJson($this->api('/'.$this->session->id.'/changes'))->assertForbidden();
        $this->postJson('/api/attendance/records/'.$record->id.'/verify')->assertForbidden();
        $this->postJson('/api/attendance/records/'.$record->id.'/cancel', ['reason' => 'Parent must not change attendance.', 'version' => $record->version])->assertForbidden();
        $this->assertSame($record->version, $record->fresh()->version);
    }

    public function test_faculty_administrator_can_read_records_and_history_but_other_faculties_cannot(): void
    {
        $record = $this->record();
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'READ-ADMIN']);
        $this->withToken(app(ApiJwt::class)->issue($admin))->getJson('/api/attendance/records/'.$record->id)->assertOk()
            ->assertJsonPath('data.check_in_ip', '198.51.100.1');
        $this->getJson('/api/attendance/records/'.$record->id.'/changes')->assertOk();
        $this->getJson('/api/attendance/browse?kind=students')->assertOk();
        $this->getJson($this->api('/'.$this->session->id.'/roster'))->assertOk();
        $this->postJson('/api/attendance/records/'.$record->id.'/verify')->assertForbidden();
        $otherFaculty = $this->row('faculties', ['code' => 'READ-OTHER', 'name' => 'Other faculty']);
        $other = $this->user('admin');
        $this->row('admins', ['user_id' => $other->id, 'faculty_id' => $otherFaculty, 'staff_number' => 'OTHER-ADMIN']);
        $this->withToken(app(ApiJwt::class)->issue($other))->getJson('/api/attendance/records/'.$record->id)->assertForbidden();
        $this->getJson('/api/attendance/records/'.$record->id.'/changes')->assertForbidden();
    }

    public function test_demo_seeder_repairs_only_a_missing_administrator_faculty_assignment(): void
    {
        $admin = $this->user('admin');
        $admin->forceFill(['email' => 'admin@tarc.edu.my'])->save();
        $profile = $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => null, 'staff_number' => 'PROFILE-REPAIR']);
        $this->seed(\Database\Seeders\AttendChainModule4And5Seeder::class);
        $facultyId = \App\Models\Faculty::where('code', 'FOCS')->sole()->id;
        $this->assertDatabaseHas('admins', ['id' => $profile, 'user_id' => $admin->id, 'faculty_id' => $facultyId]);
        $this->assertSame(1, \App\Models\Admin::where('user_id', $admin->id)->count());
    }
}
