<?php

/** Author: LIM SHEREEN (2509846) | Isolated M2 approved-leave consumption regressions. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceApprovedLeaveClient;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceLeaveConsumptionTest extends AttendanceTestCase
{
    public function test_closure_provider_failure_returns_a_clear_error_and_preserves_unresolved_attendance(): void
    {
        $window = $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        Http::fake(fn () => throw new ConnectionException('Private provider detail must not appear.'));
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/close'), ['reason' => 'Close completed attendance fixture.'])
            ->assertStatus(503)->assertJsonPath('data.code', 'APPROVED_LEAVE_UNAVAILABLE')
            ->assertJsonPath('message', 'Approved leave information is temporarily unavailable. Please try again later.');
        $this->assertNull($window->fresh()->finalized_at);
        $this->assertNull($window->records()->sole()->outcome);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::commit();
        Http::preventStrayRequests();
        config(['attendance.leave_http_enabled' => true,
            'attendchain.integration.internal_api_token' => 'approved-http-test-token']);
    }

    private function absent(bool $verified = false): AttendanceRecord
    {
        $this->open();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));
        $this->closeFixture($this->session);
        if ($verified) {
            app(AttendanceLifecycleService::class)->verify($this->tutor, $this->session);
        }

        return AttendanceRecord::firstOrFail();
    }

    private function closeFixture($session): void
    {
        $enabled = config('attendance.leave_http_enabled');
        config(['attendance.leave_http_enabled' => false]);
        try {
            app(AttendanceLifecycleService::class)->close($this->tutor, $session, 'Completed isolated fixture.');
        } finally {
            config(['attendance.leave_http_enabled' => $enabled]);
        }
    }

    private function leave(): LeaveRequest
    {
        return LeaveRequest::create(['reference_code' => (string) Str::uuid(), 'student_id' => $this->student->student->id,
            'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
            'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Isolated fixture.', 'status' => 'approved']);
    }

    private function rowFor(LeaveRequest $leave): array
    {
        return ['id' => $leave->id, 'student_id' => $leave->student_id, 'academic_term_id' => $leave->academic_term_id,
            'course_offering_id' => $leave->course_offering_id, 'class_session_id' => $leave->class_session_id,
            'status' => $leave->status, 'start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString()];
    }

    private function response($request, array $rows, ?int $next = null)
    {
        $id = $request->header('X-Request-Id')[0];

        return Http::response(['status' => 200, 'success' => true,
            'meta' => ['request_id' => $id, 'timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z')],
            'data' => ['student_id' => $this->student->student->id, 'academic_term_id' => $this->termId,
                'requests' => $rows, 'next_after_id' => $next]], 200, ['X-Request-Id' => $id]);
    }

    public function test_remote_leave_is_used_and_verified_absence_returns_to_pending_idempotently(): void
    {
        $record = $this->absent(true);
        $leave = $this->leave();
        Http::fake(function ($r) use ($leave) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('GET', $r->method());
            $this->assertSame($this->termId, $r['academic_term_id']);
            $this->assertTrue($r->hasHeader('Authorization', 'Bearer approved-http-test-token'));
            $this->assertTrue(Str::isUuid($r->header('X-Request-Id')[0]));
            $this->assertTrue($r->hasHeader('X-Timestamp'));

            return $this->response($r, [$this->rowFor($leave)]);
        });
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('excused', $record->fresh()->outcome->value);
        $this->assertSame('verified', $record->fresh()->verification_status->value);
        $this->assertNull($record->fresh()->verified_by_user_id);
        $this->assertSame($leave->id, $record->fresh()->leave_request_id);
        $event = AttendanceRecordChange::where('event_type', 'attendance.leave_reconciled')->sole();
        $this->assertSame('verified', $event->before_values['verification_status']);
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        Http::assertSentCount(1);
    }

    public function test_authoritative_empty_response_does_not_reconcile_using_database_alone(): void
    {
        $record = $this->absent();
        $this->leave();
        Http::fake(fn ($r) => $this->response($r, []));
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('absent', $record->fresh()->outcome->value);
    }

    public static function failures(): array
    {
        return [[401], [403], [503], ['timeout'], ['json'], ['student'], ['term'], ['pending'], ['date'], ['tracking']];
    }

    #[DataProvider('failures')]
    public function test_failed_or_invalid_provider_response_never_excuses_attendance(int|string $failure): void
    {
        $record = $this->absent();
        $leave = $this->leave();
        Http::fake(function ($r) use ($failure, $leave) {
            if ($failure === 'timeout') {
                throw new ConnectionException('Isolated timeout.');
            }
            if (is_int($failure)) {
                return Http::response([], $failure);
            }
            if ($failure === 'json') {
                return Http::response('invalid-json');
            }
            $row = $this->rowFor($leave);
            match ($failure) {
                'student' => $row['student_id'] += 99,
                'term' => $row['academic_term_id'] += 99,
                'pending' => $row['status'] = 'pending',
                'date' => $row['start_date'] = '2026-02-31',
                default => null
            };
            $response = $this->response($r, [$row]);
            if ($failure === 'tracking') {
                return Http::response(json_decode($response->body(), true), 200);
            }

            return $response;
        });
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('absent', $record->fresh()->outcome->value);
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.leave_reconciled')->count());
    }

    public function test_leave_state_is_revalidated_after_http_before_attendance_is_updated(): void
    {
        $record = $this->absent();
        $leave = $this->leave();
        Http::fake(function ($r) use ($leave) {
            $row = $this->rowFor($leave);
            $leave->update(['status' => 'cancelled']);

            return $this->response($r, [$row]);
        });
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('absent', $record->fresh()->outcome->value);
    }

    public function test_cursor_pages_are_collected_before_transaction_and_only_matching_scope_applies(): void
    {
        $record = $this->absent();
        $first = $this->leave();
        $first->update(['start_date' => '2026-12-07', 'end_date' => '2026-12-07']);
        $second = $this->leave();
        Http::fake(function ($r) use ($first, $second) {
            $this->assertSame(0, DB::transactionLevel());

            return $r['after_id'] === 0 ? $this->response($r, [$this->rowFor($first)], $first->id)
                : $this->response($r, [$this->rowFor($second)]);
        });
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame($second->id, $record->fresh()->leave_request_id);
        Http::assertSentCount(2);
    }

    public function test_student_term_snapshot_is_reused_across_multiple_class_sessions(): void
    {
        $this->absent();
        $other = $this->session->replicate();
        $other->fill(['session_date' => '2026-12-07', 'starts_at' => '2026-12-07 10:00:00', 'ends_at' => '2026-12-07 12:00:00'])->save();
        CarbonImmutable::setTestNow('2026-12-07 02:00:00 UTC');
        app(AttendanceService::class)->open($this->tutor, $other);
        CarbonImmutable::setTestNow('2026-12-07 04:00:00 UTC');
        $this->closeFixture($other);
        $leave = $this->leave();
        $leave->update(['end_date' => '2026-12-07', 'total_days' => 2]);
        Http::fake(fn ($r) => $this->response($r, [$this->rowFor($leave)]));
        $this->assertSame(2, app(AttendanceLeaveService::class)->reconcile());
        Http::assertSentCount(1);
        $this->assertSame(2, AttendanceRecord::where('outcome', 'excused')->count());
    }

    public function test_later_page_failure_discards_the_entire_remote_snapshot(): void
    {
        $record = $this->absent();
        $leave = $this->leave();
        Http::fake(fn ($r) => $r['after_id'] === 0 ? $this->response($r, [$this->rowFor($leave)], $leave->id)
            : Http::response([], 503));
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('absent', $record->fresh()->outcome->value);
        Http::assertSentCount(2);
    }

    public function test_normal_closure_consumes_http_leave_before_locks_and_is_idempotent(): void
    {
        $window = $this->open();
        $leave = $this->leave();
        Http::fake(function ($r) use ($leave) {
            $this->assertSame(0, DB::transactionLevel());

            return $this->response($r, [$this->rowFor($leave)]);
        });
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $life = app(AttendanceLifecycleService::class);
        $life->close($this->tutor, $this->session, 'Normal attendance closure.');
        $record = $window->records()->sole();
        $this->assertSame('excused', $record->outcome->value);
        $this->assertSame($leave->id, $record->leave_request_id);
        $this->assertSame('verified', $record->verification_status->value);
        $life->close($this->tutor, $this->session, 'Repeated attendance closure.');
        Http::assertSentCount(1);
    }

    public function test_provider_failure_leaves_normal_finalisation_unmodified_and_retryable(): void
    {
        $window = $this->open();
        $this->leave();
        Http::fake(fn () => Http::response([], 503));
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        try {
            app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Normal attendance closure.');
            $this->fail('Provider failure must not be treated as no approved leave.');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
        $this->assertNull($window->fresh()->finalized_at);
        $this->assertNull($window->records()->sole()->outcome);
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.closed')->count());
    }

    public function test_m3_push_path_does_not_call_back_into_m3(): void
    {
        $this->absent();
        $leave = $this->leave();
        Http::fake();
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile($leave->id));
        Http::assertNothingSent();
    }

    public function test_outer_transaction_defers_remote_work_without_sending_http(): void
    {
        $this->absent();
        Http::fake();
        DB::beginTransaction();
        try {
            $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
            try {
                app(AttendanceApprovedLeaveClient::class)->fetch($this->student->student->id, $this->termId);
                $this->fail('Transaction guard was bypassed.');
            } catch (\RuntimeException) {
                $this->assertTrue(true);
            }
        } finally {
            DB::rollBack();
        }
        Http::assertNothingSent();
    }

    public function test_present_and_late_are_preserved_without_http_calls(): void
    {
        $record = $this->absent();
        $this->leave();
        Http::fake();
        foreach (['present', 'late'] as $outcome) {
            $record->forceFill(['outcome' => $outcome])->save();
            $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
            $this->assertSame($outcome, $record->fresh()->outcome->value);
        }
        Http::assertNothingSent();
    }
}
