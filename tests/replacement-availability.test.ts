// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../src/services/api';
import { readSession, TOKEN_KEY } from '../src/services/session';
import { isReplacementDate, isAfterOriginalClass, earliestReplacementDate, parseReplacementAvailability, placementKey, replacementTime } from '../src/services/replacementAvailability';

vi.mock('../src/services/session', async (original) => ({
  ...await original<typeof import('../src/services/session')>(), readSession: vi.fn(), clearSession: vi.fn(),
}));
const data = { class_session_id: 449, course_code: 'BMCS2053', class_type: 'tutorial', tutor_number: 'DEMO-BMCS2053', date: '2027-02-19', duration_minutes: 60, interval_minutes: 30, academic_groups: ['RSD2S3G5'], options: [{ start_time: '11:00', end_time: '12:00', venues: [{ id: 2, code: 'A202', venue_type: 'classroom', capacity: 40 }] }], reason: null };
const response = (value: unknown) => new Response(JSON.stringify(value));
const fetchMock = vi.fn();
beforeEach(() => {
  vi.mocked(readSession).mockReturnValue({ role: 'tutor', name: 'Tutor', email: 'tutor@example.test', avatar: '', provider: 'demo' });
  localStorage.setItem(TOKEN_KEY, 'tutor-test-token');
  fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => { vi.unstubAllGlobals(); localStorage.clear(); });

describe('replacement availability', () => {
  it('requires a strictly later application date and handles month/year and leap-day boundaries', () => {
    expect(isAfterOriginalClass('2027-02-12', '2027-02-12')).toBe(false);
    expect(isAfterOriginalClass('2027-02-11', '2027-02-12')).toBe(false);
    expect(isAfterOriginalClass('2027-02-13', '2027-02-12T15:00:00')).toBe(true);
    expect(isAfterOriginalClass('2027-02-31', '2027-02-12')).toBe(false);
    expect(earliestReplacementDate('2027-12-31')).toBe('2028-01-01');
    expect(earliestReplacementDate('2028-02-28')).toBe('2028-02-29');
    expect(earliestReplacementDate('2027-02-28')).toBe('2027-03-01');
    expect(earliestReplacementDate('invalid')).toBeUndefined();
  });
  it('sends a bodyless authenticated GET for the selected class and date', async () => {
    fetchMock.mockResolvedValue(response({ success: true, data }));
    const controller = new AbortController();
    expect(await api.getReplacementAvailability(449, '2027-02-19', controller.signal)).toEqual(data);
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe('/api/venues/available');
    expect(new URL(url).search).toBe('?class_session_id=449&date=2027-02-19');
    expect(options.headers.get('Accept')).toBe('application/json');
    expect(options.headers.get('Authorization')).toBe('Bearer tutor-test-token');
    expect(options.body).toBeUndefined();
    expect(options.method ?? 'GET').toBe('GET');
    expect(options.signal).toBe(controller.signal);
  });
  it('preserves an empty result and its backend reason', () => {
    const result = parseReplacementAvailability({ success: true, data: { ...data, options: [], reason: 'No replacement placement satisfies the scheduling constraints on this date.' } });
    expect(result.options).toEqual([]);
    expect(result.reason).toContain('scheduling constraints');
  });
  it('rejects invalid dates and identifiers before making requests', async () => {
    expect(isReplacementDate('2027-02-31')).toBe(false);
    expect(isReplacementDate('2028-02-29')).toBe(true);
    await expect(api.getReplacementAvailability(0, '2027-02-19')).rejects.toThrow('Select');
    await expect(api.getReplacementAvailability(449, '2027-02-31')).rejects.toThrow('valid');
    expect(fetchMock).not.toHaveBeenCalled();
  });
  it('rejects a response belonging to a different date or class', async () => {
    fetchMock.mockResolvedValueOnce(response({ success: true, data: { ...data, date: '2027-02-16' } }))
      .mockResolvedValueOnce(response({ success: true, data: { ...data, class_session_id: 450 } }));
    await expect(api.getReplacementAvailability(449, '2027-02-19')).rejects.toThrow('does not match');
    await expect(api.getReplacementAvailability(449, '2027-02-19')).rejects.toThrow('does not match');
  });
  it('reports malformed placements and backend validation failures', async () => {
    expect(() => parseReplacementAvailability({ success: true, data: { ...data, options: [{ ...data.options[0], venues: null }] } })).toThrow('invalid');
    expect(() => parseReplacementAvailability({ success: true, data: { ...data, options: [{ ...data.options[0], end_time: '10:00' }] } })).toThrow('invalid');
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ success: false, message: 'The selected session cannot be replaced.' }), { status: 422 }));
    await expect(api.getReplacementAvailability(449, '2027-02-19')).rejects.toThrow('cannot be replaced');
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
  it('uses a full time range as the selection key and displays 12-hour times', () => {
    expect(placementKey(data.options[0])).toBe('11:00-12:00');
    expect(replacementTime('00:00')).toBe('12:00 AM');
    expect(replacementTime('12:00')).toBe('12:00 PM');
    expect(replacementTime('15:30')).toBe('3:30 PM');
  });
});
