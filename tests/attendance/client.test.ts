/** Author: LIM SHEREEN (2509846) | M2 REST and QR payload tests; no shared database requests. */
import { describe, expect, it, vi } from 'vitest';
import { createAttendanceApi, decodeAttendanceQr, encodeAttendanceQr, query } from '../../src/services/attendance';
const page = { records: [], pagination: { total: 0, current_page: 1, last_page: 1 } };
function client(data: unknown) {
  const transport = vi.fn(async () => new Response(JSON.stringify({ success: true, data, meta: { timestamp: new Date().toISOString() } }), { status: 200 }));
  return { api: createAttendanceApi(transport), transport };
}
describe('M2 transport contract', () => {
  it('uses the injected existing authenticated transport and keeps leading-zero PIN strings', async () => {
    const { api, transport } = client({ id: 4, verification_status: 'pending' });
    await api.checkIn(7, 'pin', '001234');
    expect(transport.mock.calls[0]).toEqual(['/attendance/sessions/7/check-ins', expect.objectContaining({ method: 'POST', body: JSON.stringify({ method: 'pin', credential: '001234' }), cache: 'no-store' })]);
    expect(localStorage.length).toBe(0);
  });
  it('preserves abort signal, safe query encoding and pagination', async () => {
    const { api, transport } = client(page); const controller = new AbortController();
    await api.records({ search: 'A&B', page: 2 }, controller.signal);
    expect(transport.mock.calls[0][0]).toBe('/attendance/records?search=A%26B&page=2');
    expect(transport.mock.calls[0][1]).toHaveProperty('signal', controller.signal);
  });
  it('sends version and reason for corrections without supplying actor identity', async () => {
    const { api, transport } = client({ id: 4 }); await api.correct(4, 'absent', 'Reviewed evidence.', 3);
    expect(transport.mock.calls[0]).toEqual(['/attendance/records/4', expect.objectContaining({ method: 'PATCH', body: JSON.stringify({ outcome: 'absent', reason: 'Reviewed evidence.', version: 3 }) })]);
  });
  it('connects every user-facing mutation to the actual backend operation', async () => {
    const { api, transport } = client({ id: 4, records: [], pin: '001234', pin_expires_at: '2099-01-01T00:00:00Z', qr: { credential: 'signed', expires_at: '2099-01-01T00:00:00Z' } });
    await api.open(7); await api.close(7, 'Close evidence.'); await api.finalize(7, 'Final evidence.'); await api.review(7, 'Review evidence.');
    await api.manual(7, 8, 'late', 'Manual evidence.'); await api.verify(4); await api.verifyAll(7); await api.regenerate(7);
    expect(transport.mock.calls.map(([path]) => path)).toEqual(['/attendance/sessions/7/open', '/attendance/sessions/7/close', '/attendance/sessions/7/finalize', '/attendance/sessions/7/review', '/attendance/sessions/7/manual-records', '/attendance/records/4/verify', '/attendance/sessions/7/verify', '/attendance/sessions/7/pin/regenerate']);
  });
  it('rejects malformed successful responses instead of rendering undefined arrays', async () => {
    await expect(client({ sessions: null }).api.sessions()).rejects.toThrow('response is invalid');
    await expect(client({}).api.records()).rejects.toThrow('response is invalid');
    await expect(client({}).api.summary()).rejects.toThrow('response is invalid');
    await expect(client({}).api.credentials(1)).rejects.toThrow('credentials are unavailable');
  });
  it('propagates permission, conflict and rate-limit failures without a mock fallback', async () => {
    const transport = vi.fn().mockRejectedValue(new Error('PIN attempt limit reached.'));
    await expect(createAttendanceApi(transport).checkIn(1, 'pin', '001234')).rejects.toThrow('PIN attempt limit');
  });
});
describe('M2 QR envelope', () => {
  it('round-trips the actual signed credential and session ID only', () => expect(decodeAttendanceQr(encodeAttendanceQr(22, 'signed.payload'))).toEqual({ session_id: 22, credential: 'signed.payload' }));
  it.each(['https://untrusted.test', '{}', JSON.stringify({ type: 'attendchain.attendance.v1', session_id: -1, credential: 'x' }), JSON.stringify({ type: 'attendchain.attendance.v1', session_id: 1, credential: 'x'.repeat(513) })])('rejects non-attendance or malformed payload %s', value => expect(() => decodeAttendanceQr(value)).toThrow());
  it('query skips absent fields but never reinterprets scope', () => expect(query({ academic_term_id: 2, search: '', page: undefined })).toBe('?academic_term_id=2'));
});