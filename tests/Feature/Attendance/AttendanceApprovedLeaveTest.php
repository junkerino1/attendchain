<?php

/** Author: LIM SHEREEN (2509846) | Isolated tests for the single additive M3 approved-leave endpoint. */

namespace Tests\Feature\Attendance;

use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class AttendanceApprovedLeaveTest extends AttendanceTestCase
{
    protected function headers(array $changes = []): array
    {
        return array_replace(['X-Request-Id' => (string) Str::uuid(),
            'X-Timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z')], $changes);
    }

    protected function endpoint(array $filters = []): string
    {
        return '/api/leaves/student/'.$this->student->student->id.'/approved?'.http_build_query(
            array_replace(['academic_term_id' => $this->termId], $filters));
    }

    protected function approved(string $status = 'approved', array $values = []): LeaveRequest
    {
        return LeaveRequest::create(array_replace(['reference_code' => (string) Str::uuid(),
            'student_id' => $this->student->student->id, 'academic_term_id' => $this->termId,
            'leave_type' => 'medical', 'start_date' => '2026-12-06', 'end_date' => '2026-12-06',
            'total_days' => 1, 'reason' => 'Private reason not exposed', 'status' => $status], $values));
    }

    public function test_internal_service_get_is_read_only_approved_only_and_minimises_fields(): void
    {
        $leave = $this->approved();
        $this->approved('pending');
        $this->approved('rejected');
        $this->approved('cancelled');
        config(['attendchain.integration.internal_api_token' => 'isolated-approved-token']);
        $writes = [];
        DB::listen(function ($q) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace|create|alter|drop|truncate)\b/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });
        $quota = DB::table('leave_quotas')->count();
        $headers = $this->headers();
        $response = $this->withToken('isolated-approved-token')->getJson($this->endpoint(), $headers);
        $response->assertOk()->assertJsonPath('data.requests.0.id', $leave->id)
            ->assertJsonCount(1, 'data.requests')->assertJsonPath('meta.request_id', $headers['X-Request-Id'])
            ->assertJsonPath('data.next_after_id', null)->assertHeader('X-Request-Id', $headers['X-Request-Id']);
        $this->assertSame(['id', 'student_id', 'academic_term_id', 'course_offering_id', 'class_session_id',
            'status', 'start_date', 'end_date'], array_keys($response->json('data.requests.0')));
        $this->assertSame($quota, DB::table('leave_quotas')->count());
        $this->assertSame([], $writes);
    }

    public function test_students_cannot_read_other_students_and_tutors_must_teach_the_student(): void
    {
        $this->actingAs($this->student)->getJson($this->endpoint(), $this->headers())->assertOk();
        $other = $this->user('student');
        $this->actingAs($other)->getJson($this->endpoint(), $this->headers())->assertForbidden();
        $this->actingAs($this->tutor)->getJson($this->endpoint(), $this->headers())->assertOk();
        $this->actingAs($this->user('tutor'))->getJson($this->endpoint(), $this->headers())->assertForbidden();
    }

    public function test_faculty_access_is_scoped_without_changing_existing_policies(): void
    {
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'APR-A']);
        $this->actingAs($admin)->getJson($this->endpoint(), $this->headers())->assertOk();
        DB::table('admins')->where('user_id', $admin->id)->update(['faculty_id' => $this->row('faculties', ['code' => 'OTHER', 'name' => 'Other'])]);
        $admin->unsetRelation('admin');
        $this->actingAs($admin)->getJson($this->endpoint(), $this->headers())->assertForbidden();
    }

    public function test_missing_authentication_is_rejected(): void
    {
        $this->getJson($this->endpoint(), $this->headers())->assertUnauthorized();
    }

    public static function tracking(): array
    {
        return [['X-Request-Id', ''], ['X-Request-Id', 'not-a-uuid'], ['X-Timestamp', ''],
            ['X-Timestamp', 'yesterday'], ['X-Timestamp', '2026-12-01T00:00:00Z']];
    }

    #[DataProvider('tracking')]
    public function test_request_tracking_is_required_and_validated(string $header, string $value): void
    {
        $this->actingAs($this->student)->getJson($this->endpoint(), $this->headers([$header => $value]))->assertUnprocessable();
    }

    public function test_academic_filters_exclude_mismatches_and_preserve_global_leave(): void
    {
        $global = $this->approved('approved', ['academic_term_id' => null]);
        $matching = $this->approved('approved', ['course_offering_id' => $this->session->timetableSlot->class->course_offering_id,
            'class_session_id' => $this->session->id]);
        $this->approved('approved', ['start_date' => '2026-12-07', 'end_date' => '2026-12-08']);
        $otherTerm = $this->row('academic_terms', ['code' => 'OTHER', 'start_date' => '2027-01-01', 'end_date' => '2027-03-01']);
        $this->approved('approved', ['academic_term_id' => $otherTerm]);
        $this->actingAs($this->student)->getJson($this->endpoint(['class_session_id' => $this->session->id,
            'date_from' => '2026-12-06', 'date_to' => '2026-12-06']), $this->headers())
            ->assertOk()->assertJsonCount(2, 'data.requests')->assertJsonPath('data.requests.0.id', $global->id)
            ->assertJsonPath('data.requests.1.id', $matching->id);
        $this->getJson($this->endpoint(['academic_term_id' => $otherTerm, 'class_session_id' => $this->session->id]), $this->headers())
            ->assertUnprocessable();
    }

    public function test_cursor_pagination_is_bounded_and_nonduplicating(): void
    {
        $first = $this->approved();
        $second = $this->approved();
        $this->actingAs($this->student)->getJson($this->endpoint(['per_page' => 1]), $this->headers())
            ->assertOk()->assertJsonPath('data.next_after_id', $first->id)->assertJsonCount(1, 'data.requests');
        $this->getJson($this->endpoint(['per_page' => 1, 'after_id' => $first->id]), $this->headers())
            ->assertOk()->assertJsonPath('data.requests.0.id', $second->id)->assertJsonPath('data.next_after_id', null);
        $this->getJson($this->endpoint(['per_page' => 101]), $this->headers())->assertUnprocessable();
    }

    public function test_each_date_filter_can_be_used_independently(): void
    {
        $this->approved();
        $this->actingAs($this->student)->getJson($this->endpoint(['date_to' => '2026-12-06']), $this->headers())
            ->assertOk()->assertJsonCount(1, 'data.requests');
        $this->getJson($this->endpoint(['date_from' => '2026-12-07']), $this->headers())
            ->assertOk()->assertJsonCount(0, 'data.requests');
        $this->getJson($this->endpoint(['date_from' => '2026-12-07', 'date_to' => '2026-12-06']), $this->headers())
            ->assertUnprocessable();
    }

    public function test_general_leave_outside_requested_academic_calendar_is_excluded(): void
    {
        $this->approved('approved', ['academic_term_id' => null, 'start_date' => '2027-01-01', 'end_date' => '2027-01-02']);
        $this->actingAs($this->student)->getJson($this->endpoint(), $this->headers())->assertOk()->assertJsonCount(0, 'data.requests');
    }

    public function test_existing_student_overview_contract_remains_available(): void
    {
        $this->approved();
        $response = $this->actingAs($this->student)->getJson('/api/leaves/student/'.$this->student->student->id.'?academic_term_id='.$this->termId);
        $response->assertOk()->assertJsonStructure(['data' => ['source', 'quota', 'requests']]);
    }
}
