<?php

/** Author: LIM SHEREEN (2509846) | M2 HTTP consumption of the additive approved-leave contract. */

namespace App\Services\Attendance;

use App\Services\Integration\AttendChainApiProxy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AttendanceApprovedLeaveClient
{
    public function __construct(private readonly AttendChainApiProxy $proxy) {}

    /** Complete bounded snapshot, or failure; never confuse provider failure with no approved leave. */
    public function fetch(int $studentId, int $termId): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Approved-leave HTTP must run outside attendance transactions.');
        }
        $base = rtrim((string) config('attendchain.integration.modules.leave.base_url'), '/');
        $url = $base.'/api/leaves/student/'.$studentId.'/approved';
        $this->proxy->assertAllowedUrl($url);
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https:') ? 443 : 80);
        if (PHP_SAPI === 'cli-server' && (int) request()->getPort() === $port
            && in_array(parse_url($url, PHP_URL_HOST), [request()->getHost(), 'localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('A separate approved-leave provider listener is required.');
        }
        $token = (string) config('attendchain.integration.internal_api_token');
        if ($token === '') {
            throw new RuntimeException('Approved-leave service authentication is unavailable.');
        }
        $all = [];
        $cursor = 0;
        for ($page = 0; $page < 100; $page++) {
            $requestId = (string) Str::uuid();
            $response = Http::acceptJson()->withToken($token)->withHeaders([
                'X-Request-Id' => $requestId, 'X-Timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
            ])->withOptions(['allow_redirects' => false])->connectTimeout(3)
                ->timeout(max(1, min(15, (int) config('attendchain.integration.http_timeout_seconds', 5))))
                ->get($url, ['academic_term_id' => $termId, 'after_id' => $cursor, 'per_page' => 100]);
            if ($response->status() !== 200 || strlen($response->body()) > 262144) {
                throw new RuntimeException('Approved-leave provider unavailable.');
            }
            $body = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR);
            $data = $body['data'] ?? null;
            if (($body['status'] ?? null) !== 200 || ($body['success'] ?? null) !== true
                || ! is_string($body['meta']['timestamp'] ?? null)
                || ! CarbonImmutable::hasFormat($body['meta']['timestamp'], 'Y-m-d\TH:i:s\Z')
                || ($body['meta']['request_id'] ?? null) !== $requestId
                || $response->header('X-Request-Id') !== $requestId
                || ! is_array($data) || ($data['student_id'] ?? null) !== $studentId
                || ($data['academic_term_id'] ?? null) !== $termId
                || ! is_array($data['requests'] ?? null) || ! array_is_list($data['requests'])
                || count($data['requests']) > 100 || ! array_key_exists('next_after_id', $data)) {
                throw new RuntimeException('Approved-leave response could not be validated.');
            }
            $last = $cursor;
            foreach ($data['requests'] as $leave) {
                if (! is_array($leave) || ! is_int($leave['id'] ?? null) || $leave['id'] <= $last
                    || ($leave['student_id'] ?? null) !== $studentId || ($leave['status'] ?? null) !== 'approved') {
                    throw new RuntimeException('Approved-leave identity or status mismatch.');
                }
                foreach (['academic_term_id', 'course_offering_id', 'class_session_id'] as $field) {
                    if (! array_key_exists($field, $leave) || ($leave[$field] !== null && (! is_int($leave[$field]) || $leave[$field] < 1))) {
                        throw new RuntimeException('Approved-leave academic scope is incomplete.');
                    }
                }
                if ($leave['academic_term_id'] !== null && $leave['academic_term_id'] !== $termId) {
                    throw new RuntimeException('Approved-leave academic term mismatch.');
                }
                foreach (['start_date', 'end_date'] as $field) {
                    $date = $leave[$field] ?? null;
                    if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                        || CarbonImmutable::createFromFormat('!Y-m-d', $date)->toDateString() !== $date) {
                        throw new RuntimeException('Approved-leave dates are invalid.');
                    }
                }
                if ($leave['end_date'] < $leave['start_date']) {
                    throw new RuntimeException('Approved-leave date range is invalid.');
                }
                $all[] = $leave;
                $last = $leave['id'];
            }
            if ($data['next_after_id'] === null) {
                return $all;
            }
            if ($last === $cursor || $data['next_after_id'] !== $last) {
                throw new RuntimeException('Approved-leave pagination is invalid.');
            }
            $cursor = $last;
        }
        throw new RuntimeException('Approved-leave retrieval exceeded its bounded page limit.');
    }
}
