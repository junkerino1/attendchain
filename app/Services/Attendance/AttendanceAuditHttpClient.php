<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecordChange;
use App\Models\User;
use App\Services\Audit\AuditPayloadRedactor;
use App\Services\Integration\AttendChainApiProxy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;
use Throwable;

class AttendanceAuditHttpClient
{
    public function __construct(private readonly AttendChainApiProxy $proxy) {}

    public function isSynthetic(AttendanceRecordChange $event): bool
    {
        return preg_match('/(^|\.)demo\./i', $event->event_type) === 1
            || isset($event->before_values['demo']) || isset($event->after_values['demo'])
            || ($event->window?->records()->whereNotNull('academic_snapshot->demo')->exists() ?? false);
    }

    /** Existing M6 POST contract; stable event UUID provides provider-side idempotency. */
    public function send(AttendanceRecordChange $event): array
    {
        if ($event->getConnection()->transactionLevel() !== 0) {
            throw new LogicException('Attendance audit HTTP requires a committed transaction.');
        }
        $event = AttendanceRecordChange::on($event->getConnectionName())->whereKey($event->id)
            ->where('event_id', $event->event_id)->first();
        if ($event === null) {
            return ['result' => 'event_unavailable'];
        }
        if ($this->isSynthetic($event)) {
            return ['result' => 'synthetic_disabled'];
        }
        try {
            $url = $this->url();
            if ($event->audit_log_id !== null) {
                $ack = $this->envelope($this->request($event, true)->get($url.'/'.$event->audit_log_id), 200);
                $log = $ack['data'];
            } else {
                $timestamp = $this->now();
                $body = json_encode(['actor_user_id' => $this->actorId($event), 'module' => 'module2',
                    'event_type' => $event->event_type, 'action' => 'Attendance history event recorded.',
                    'request_id' => $event->event_id, 'timestamp' => $timestamp,
                    'payload' => $this->payload($event), 'anchor_on_blockchain' => true,
                    'generate_ai_summary' => false], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                $headers = [];
                $secret = (string) config('audit_user.security.hmac_secret');
                if ($secret !== '') {
                    $headers = ['X-Audit-Timestamp' => $timestamp,
                        'X-Audit-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, $secret)];
                }
                $response = $this->request($event)->withHeaders($headers)->withBody($body, 'application/json')->post($url);
                if ($response->status() === 409) {
                    // A lost creation response must recover the existing event, never use another UUID.
                    $ack = $this->envelope($this->request($event, true)->get($url, [
                        'module' => 'module2', 'search' => $event->event_id, 'per_page' => 100,
                    ]), 200);
                    $log = collect($ack['data']['items'] ?? [])->first(fn ($item) =>
                        is_array($item) && ($item['request_id'] ?? null) === $event->event_id);
                } else {
                    $ack = $this->envelope($response, 201);
                    $log = $ack['data'];
                }
            }
            $this->validateLog($event, $log);

            return ['result' => 'accepted', 'audit_log_id' => $log['id'],
                'transaction_reference' => $log['blockchain_tx_hash'] ?? null,
                'payload_hash' => $log['payload_hash'], 'response_timestamp' => $ack['timestamp']];
        } catch (Throwable) {
            return ['result' => 'unavailable'];
        }
    }

    /** Calls M6's existing receipt/hash-chain verification, not merely its create endpoint. */
    public function verify(AttendanceRecordChange $event): array
    {
        if ($event->getConnection()->transactionLevel() !== 0) {
            throw new LogicException('Receipt verification requires committed attendance.');
        }
        try {
            $url = $this->url().'/'.$event->audit_log_id;
            if (! is_string($event->audit_tx_hash) || trim($event->audit_tx_hash) === '') {
                // Creation may have succeeded while its ledger was down. Re-anchor the SAME log.
                $response = $this->request($event, true, 'anchor')->post($url.'/anchor');
                if ($response->status() !== 409) {
                    $ack = $this->envelope($response, 200);
                    $this->validateLog($event, $ack['data']);
                }
                // If a preceding attempt anchored it but lost its response, verify retrieves its proof.
            }
            $ack = $this->envelope($this->request($event, true, 'verify')->post($url.'/verify', [
                'request_id' => $event->event_id.'-verify', 'timestamp' => $this->now(),
            ]), 200);
            $data = $ack['data'];
            $log = $data['audit_log'] ?? null;
            $this->validateLog($event, $log);
            $receipt = $data['verification'] ?? null;
            if (($data['is_valid'] ?? null) !== true || ! is_array($receipt)
                || ! is_int($receipt['id'] ?? null) || $receipt['id'] < 1
                || ($receipt['log_id'] ?? null) !== $event->audit_log_id
                || ($receipt['request_id'] ?? null) !== $event->event_id.'-verify'
                || ($receipt['is_valid'] ?? null) !== true || ($receipt['previous_hash_valid'] ?? null) !== true
                || ($receipt['blockchain_match'] ?? null) !== true
                || ($receipt['computed_hash'] ?? null) !== $event->audit_payload_hash
                || ($log['payload_hash'] ?? null) !== $event->audit_payload_hash
                || ($log['verification_status'] ?? null) !== 'verified'
                || ! is_string($log['blockchain_tx_hash'] ?? null) || trim($log['blockchain_tx_hash']) === ''
                || ($receipt['blockchain_hash'] ?? null) !== $log['blockchain_tx_hash']
                || ! is_string($receipt['provider'] ?? null) || $receipt['provider'] === ''
                || $receipt['provider'] !== ($log['blockchain_provider'] ?? null)
                || ! $this->validTimestamp($receipt['verified_at'] ?? null)) {
                return ['result' => 'invalid_receipt'];
            }

            return ['result' => 'verified', 'transaction_reference' => $log['blockchain_tx_hash'],
                'response_timestamp' => $ack['timestamp'],
                'receipt' => array_intersect_key($receipt, array_flip(['id', 'log_id', 'request_id',
                    'computed_hash', 'blockchain_hash', 'previous_hash_valid', 'blockchain_match',
                    'is_valid', 'provider', 'verified_at']))];
        } catch (Throwable) {
            return ['result' => 'unavailable'];
        }
    }

    public function payload(AttendanceRecordChange $event): array
    {
        // Use the same redaction as the existing M6 contract before binding the change digest.
        $payload = app(AuditPayloadRedactor::class)->redactPayload([
            'change_id' => $event->id, 'event_id' => $event->event_id, 'operation_id' => $event->operation_id,
            'attendance_window_id' => $event->attendance_window_id, 'attendance_record_id' => $event->attendance_record_id,
            'actor_type' => $event->actor_type, 'actor_user_id' => $event->actor_user_id,
            'event_timestamp' => $event->occurred_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'before_values' => $event->before_values, 'after_values' => $event->after_values,
            'reason' => $event->reason, 'leave_request_id' => $event->leave_request_id,
        ]);
        $payload['change_digest'] = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return $payload;
    }

    private function validateLog(AttendanceRecordChange $event, mixed $log): void
    {
        if (! is_array($log) || ! is_int($log['id'] ?? null) || $log['id'] < 1
            || ($event->audit_log_id !== null && $log['id'] !== $event->audit_log_id)
            || ($log['request_id'] ?? null) !== $event->event_id
            || ($log['module'] ?? null) !== 'module2' || ($log['event_type'] ?? null) !== $event->event_type
            || ($event->actor_user_id !== null && ($log['user_id'] ?? null) !== $event->actor_user_id)
            || ($log['action_payload'] ?? null) != $this->payload($event)
            || ! is_string($log['payload_hash'] ?? null) || preg_match('/^[a-f0-9]{64}$/Di', $log['payload_hash']) !== 1
            || (($log['blockchain_tx_hash'] ?? null) !== null && (! is_string($log['blockchain_tx_hash']) || strlen($log['blockchain_tx_hash']) > 1024))) {
            throw new RuntimeException('Invalid M6 event correlation.');
        }
    }

    private function actorId(AttendanceRecordChange $event): int
    {
        // Preserve the original actor in the payload. System events use M6's active-admin convention.
        $actor = $event->actor ?? User::query()->where('role', 'admin')->where('status', 'active')->orderBy('id')->first();
        if ($actor === null) {
            throw new RuntimeException('No existing audit principal available.');
        }

        return (int) $actor->id;
    }

    private function url(): string
    {
        $url = rtrim((string) config('attendance.audit_api_url'), '/');
        $this->proxy->assertAllowedUrl($url);
        if (parse_url($url, PHP_URL_PATH) !== '/api/audit-logs'
            || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
            throw new RuntimeException('Invalid M6 endpoint.');
        }
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https:') ? 443 : 80);
        if (PHP_SAPI === 'cli-server' && (int) request()->getPort() === $port
            && in_array(parse_url($url, PHP_URL_HOST), [request()->getHost(), 'localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('A separate M6 listener is required.');
        }

        return $url;
    }

    private function request(AttendanceRecordChange $event, bool $management = false, string $suffix = 'lookup'): PendingRequest
    {
        $token = (string) ($management ? config('attendance.audit_management_token') : config('attendchain.integration.internal_api_token'));
        if ($token === '') {
            throw new RuntimeException('Required M6 credential unavailable.');
        }

        return Http::acceptJson()->withToken($token)->withHeaders([
            'X-Request-Id' => $event->event_id.($management ? '-'.$suffix : ''), 'X-Timestamp' => $this->now(),
        ])->withOptions(['allow_redirects' => false])->connectTimeout(3)
            ->timeout(max(1, min(15, (int) config('attendchain.integration.http_timeout_seconds', 5))));
    }

    private function envelope(Response $response, int $status): array
    {
        if ($response->status() !== $status || strlen($response->body()) > 262144) {
            throw new RuntimeException('M6 response unavailable.');
        }
        $ack = json_decode($response->body(), true, 64, JSON_THROW_ON_ERROR);
        if (($ack['status'] ?? null) !== $status || ! is_array($ack['data'] ?? null)
            || ! $this->validTimestamp($ack['timestamp'] ?? null)) {
            throw new RuntimeException('Invalid M6 response envelope.');
        }

        return $ack;
    }

    private function validTimestamp(mixed $value): bool
    {
        return is_string($value) && CarbonImmutable::hasFormat($value, 'Y-m-d\TH:i:s\Z');
    }

    private function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
    }
}
