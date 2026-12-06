<?php

/** Author: LIM SHEREEN (2509846) | M2 actual frontend metadata and action contract. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use Carbon\CarbonImmutable;

class AttendanceFrontendContractTest extends AttendanceTestCase
{
    public function test_tutor_receives_actual_schedule_metadata_and_read_only_eligible_students(): void
    {
        $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id))->assertOk()
            ->assertJsonPath('data.starts_at', '2026-12-06T02:00:00+00:00')
            ->assertJsonPath('data.course_name', 'Course')->assertJsonPath('data.venue_code', 'M2V')
            ->assertJsonPath('data.capabilities.open', true)->assertJsonCount(1, 'data.eligible_students');
        $this->assertSame(0, AttendanceWindow::count());
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_student_never_receives_eligible_class_roster_or_tutor_write_permissions(): void
    {
        $response = $this->actingAs($this->student)->getJson($this->api('/'.$this->session->id))->assertOk()
            ->assertJsonPath('data.capabilities.open', false)->assertJsonPath('data.capabilities.manual', false);
        $this->assertArrayNotHasKey('eligible_students', $response->json('data'));
    }

    public function test_session_filters_and_dynamic_term_context_are_server_calculated(): void
    {
        $this->actingAs($this->tutor)->getJson($this->api('?academic_term_id='.$this->termId.'&academic_week=1&search=M2COURSE'))
            ->assertOk()->assertJsonCount(1, 'data.sessions')->assertJsonPath('data.terms.0.current_week', 1)
            ->assertJsonPath('data.classes.0.course_name', 'Course');
        $this->getJson($this->api('?window_state=closed'))->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('?window_state=not_recorded'))->assertOk()->assertJsonCount(1, 'data.sessions');
        $this->getJson($this->api('?academic_term_id='.$this->termId.'&academic_week=2'))->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('?academic_week=1'))->assertUnprocessable();
        $this->getJson($this->api('?direction=invalid'))->assertUnprocessable();
    }

    public function test_credentials_contain_real_server_expiry_and_session_reference_only_for_tutor(): void
    {
        $this->open();
        $response = $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id.'/credentials'))
            ->assertOk()->assertJsonPath('data.session_id', $this->session->id)
            ->assertJsonPath('data.pin_expires_at', '2026-12-06T04:00:00+00:00');
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $response->json('data.pin'));
        $this->actingAs($this->student)->getJson($this->api('/'.$this->session->id.'/credentials'))->assertForbidden();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id))->assertOk()
            ->assertJsonPath('data.capabilities.credentials', false)->assertJsonPath('data.capabilities.open', false);
    }
}
