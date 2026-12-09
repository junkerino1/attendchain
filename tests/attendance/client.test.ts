/** M2 REST contract tests use isolated responses and never contact a shared backend. */
import { describe, expect, it, vi } from 'vitest';
import { createAttendanceApi, query } from '../../src/services/attendance';
const page = { records: [], pagination: { total: 0, current_page: 1, last_page: 1 } };
function client(data: unknown, role?: string) {
  const transport = vi.fn(async () => new Response(JSON.stringify({ success: true, data, meta: { timestamp: new Date().toISOString() } }), { status: 200 }));
  return { api: createAttendanceApi(transport, () => role), transport };
}
describe('M2 transport contract', () => {
  it('sends only QR and paired location fields', async () => {
    const { api, transport } = client({ id: 4 });
    await api.checkIn(7, 'qr', 'signed.token.value', { latitude: 3, longitude: 101, location_accuracy_meters: 12, is_flagged: 1 } as never);
    expect(transport.mock.calls[0]).toEqual(['/attendance/sessions/7/check-ins', expect.objectContaining({ method: 'POST', body: JSON.stringify({ method: 'qr', credential: 'signed.token.value', latitude: 3, longitude: 101, location_accuracy_meters: 12 }), cache: 'no-store' })]);
    expect(() => api.checkIn(7, 'pin' as never, '001234')).toThrow();
    expect(() => api.checkIn(7, 'qr', 'token', { latitude: 3 } as never)).toThrow();
  });
  it('removes flagged from student reads but preserves staff filters', async () => {
    const student = client(page, 'student');
    await student.api.mine({ flagged: 1 }); await student.api.records({ flagged: 0 });
    expect(student.transport.mock.calls.map(([path]) => path)).toEqual(['/attendance/my-records', '/attendance/records']);
    const staff = client(page, 'tutor'); await staff.api.records({ flagged: 1, search: 'A&B' });
    expect(staff.transport.mock.calls[0][0]).toBe('/attendance/records?flagged=1&search=A%26B');
  });
  it('sends cancellation and open payloads with only permitted fields', async () => {
    const { api, transport } = client({ id: 4 });
    await api.cancel(4, 'Reviewed evidence.', 3, false);
    await api.open(7, { latitude: 3, longitude: 101, geofence_radius_meters: 50, extra: true } as never);
    expect(transport.mock.calls[0][1]?.body).toBe(JSON.stringify({ reason: 'Reviewed evidence.', version: 3, mark_absent: false }));
    expect(transport.mock.calls[1][1]?.body).toBe(JSON.stringify({ latitude: 3, longitude: 101, geofence_radius_meters: 50 }));
    expect(() => api.open(7, { latitude: 3 })).toThrow();
  });
  it('rejects malformed successful responses and incomplete QR metadata', async () => {
    await expect(client({ sessions: null }).api.sessions()).rejects.toThrow('response is invalid');
    await expect(client({}).api.records()).rejects.toThrow('response is invalid');
    await expect(client({ qr: { token: 'abc', expires_at: '2099-01-01T00:00:00Z' } }).api.credentials(1)).rejects.toThrow('credentials are unavailable');
  });
  it('preserves structured errors and retry metadata', async () => {
    const response = { success: false, message: 'Expired', data: { code: 'EXPIRED_CREDENTIAL', retry_after_seconds: 12, errors: { credential: ['Expired'] } } };
    const transport = vi.fn(async () => new Response(JSON.stringify(response), { status: 422 }));
    await expect(createAttendanceApi(transport).centralCheckIn('qr', 'a.b.c')).rejects.toMatchObject({ status: 422, code: 'EXPIRED_CREDENTIAL', retryAfterSeconds: 12, fieldErrors: { credential: ['Expired'] } });
  });
  it('query encodes values and skips absent fields', () => expect(query({ academic_term_id: 2, search: '', page: undefined })).toBe('?academic_term_id=2'));
});

describe('QR credentials and response shapes', () => {
  const validCredentials = {
    server_time: '2026-12-09T03:00:00Z', self_service_mode: 'qr_jwt_only',
    qr: { token: 'a.b.c', credential: 'a.b.c', token_type: 'JWT', algorithm: 'HS256', issued_at: '2026-12-09T03:00:00Z', expires_at: '2026-12-09T03:00:30Z', ttl_seconds: 30, rotation_seconds: 30 },
  };
  it('requires the projected token and valid server time', async () => {
    await expect(client(validCredentials).api.credentials(7)).resolves.toEqual(validCredentials);
    await expect(client({ ...validCredentials, qr: { ...validCredentials.qr, token: undefined } }).api.credentials(7)).rejects.toThrow('credentials are unavailable');
    await expect(client({ ...validCredentials, server_time: 'invalid' }).api.credentials(7)).rejects.toThrow('credentials are unavailable');
  });
  it('preserves distinct central and session response shapes and trims the submitted token', async () => {
    const central = client({ record: { id: 4 }, session: { session_id: 7 } });
    await expect(central.api.centralCheckIn('qr', ' a.b.c ')).resolves.toEqual({ record: { id: 4 }, session: { session_id: 7 } });
    expect(JSON.parse(central.transport.mock.calls[0][1]?.body as string)).toEqual({ method: 'qr', credential: 'a.b.c' });
    const session = client({ id: 4, class_session_id: 7 });
    await expect(session.api.checkIn(7, 'qr', 'a.b.c')).resolves.toEqual({ id: 4, class_session_id: 7 });
  });
  it.each([403, 409, 422, 429, 503])('preserves HTTP %i and business code', async status => {
    const transport = vi.fn(async () => new Response(JSON.stringify({ success: false, message: 'Failed', data: { code: 'EXPIRED_CREDENTIAL' } }), { status }));
    await expect(createAttendanceApi(transport).centralCheckIn('qr', 'a.b.c')).rejects.toMatchObject({ status, code: 'EXPIRED_CREDENTIAL' });
  });
});
