<?php

/** Author: LIM SHEREEN (2509846) | M2 consumption of the existing M6 REST contract. */

namespace App\Services\Attendance;

use App\Models\AttendanceRecordChange;
use App\Services\Integration\AttendChainApiProxy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Throwable;

class AttendanceAuditHttpClient
{
    public function __construct(private readonly AttendChainApiProxy $proxy) {}

    public function send(AttendanceRecordChange $event): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Attendance audit HTTP requires a committed transaction.');
        }
        if (config('audit_user.auto_audit.enabled', true)) {
            return ['result' => 'coordination_required'];
        }
        $event = $event->exists ? AttendanceRecordChange::whereKey($event->id)->where('event_id', $event->event_id)->first() : null;
        if ($event === null) {
            return ['result' => 'event_unavailable'];
        }
        if (preg_match('/(^|\.)demo\./i', $event->event_type) || isset($event->after_values['demo'])
            || isset($event->before_values['demo']) || $event->window->records()->whereNotNull('academic_snapshot->demo')->exists()) {
            return ['result' => 'synthetic_disabled'];
        }
        if ($event->actor_type !== 'human' || $event->actor === null || $event->actor->getRawOriginal('status') !== 'active') {
            return ['result' => 'actor_unavailable'];
        }
        $url = (string) config('attendance.audit_api_url');
        $token = (string) config('attendchain.integration.internal_api_token');
        if ($url === '' || $token === '') {
            return ['result' => 'unavailable'];
        }
        try {
            $this->proxy->assertAllowedUrl($url);
            if (parse_url($url, PHP_URL_PATH) !== '/api/audit-logs'
                || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
                return ['result' => 'unavailable'];
            }
            $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https:') ? 443 : 80);
            if (PHP_SAPI === 'cli-server' && (int) request()->getPort() === $port
                && in_array(parse_url($url, PHP_URL_HOST), [request()->getHost(), 'localhost', '127.0.0.1', '::1'], true)) {
                return ['result' => 'unsafe_runtime'];
            }
            $timestamp = CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
            $payload = ['actor_user_id' => $event->actor_user_id, 'module' => 'module2',
                'event_type' => $event->event_type, 'action' => 'Attendance history event recorded.',
                'request_id' => $event->event_id, 'timestamp' => $timestamp,
                'payload' => ['event_id' => $event->event_id, 'operation_id' => $event->operation_id,
                    'event_timestamp' => $event->occurred_at->utc()->format('Y-m-d\TH:i:s\Z')],
                'anchor_on_blockchain' => false, 'generate_ai_summary' => false];
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $headers = ['X-Request-Id' => $event->event_id, 'X-Timestamp' => $timestamp];
            $secret = (string) config('audit_user.security.hmac_secret');
            if ($secret !== '') {
                $headers['X-Audit-Timestamp'] = $timestamp;
                $headers['X-Audit-Signature'] = hash_hmac('sha256', $timestamp.'.'.$body, $secret);
            }
            $response = Http::acceptJson()->withToken($token)->withHeaders($headers)
                ->withOptions(['allow_redirects' => false])->connectTimeout(3)
                ->timeout(max(1, min(15, (int) config('attendchain.integration.http_timeout_seconds', 5))))
                ->withBody($body, 'application/json')->post($url);
            if ($response->status() !== 201) {
                return ['result' => $response->status() === 409 ? 'unresolved_duplicate' : 'unavailable', 'http_status' => $response->status()];
            }
            if (strlen($response->body()) > 262144) {
                return ['result' => 'invalid_acknowledgement'];
            }
            $ack = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR);
            $data = $ack['data'] ?? null;
            if (($ack['status'] ?? null) !== 201 || ! is_array($data)
                || ! is_int($data['id'] ?? null) || $data['id'] < 1
                || ($data['request_id'] ?? null) !== $event->event_id
                || ($data['user_id'] ?? null) !== $event->actor_user_id
                || ($data['module'] ?? null) !== 'module2' || ($data['event_type'] ?? null) !== $event->event_type
                || ($data['action_payload']['event_id'] ?? null) !== $event->event_id
                || ($data['action_payload']['operation_id'] ?? null) !== $event->operation_id
                || ($data['verification_status'] ?? null) !== 'unanchored'
                || ! array_key_exists('blockchain_tx_hash', $data) || $data['blockchain_tx_hash'] !== null
                || ! is_string($ack['timestamp'] ?? null) || ! CarbonImmutable::hasFormat($ack['timestamp'], 'Y-m-d\TH:i:s\Z')) {
                return ['result' => 'invalid_acknowledgement'];
            }

            return ['result' => 'accepted', 'audit_log_id' => $data['id'], 'response_timestamp' => $ack['timestamp']];
        } catch (Throwable) {
            return ['result' => 'unavailable'];
        }
    }
}
