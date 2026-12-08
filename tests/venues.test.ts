// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../src/services/api';
import { readSession, TOKEN_KEY } from '../src/services/session';
import { parseVenueList } from '../src/services/venues';

vi.mock('../src/services/session', async (original) => ({
  ...await original<typeof import('../src/services/session')>(), readSession: vi.fn(), clearSession: vi.fn(),
}));
const venue = {
  id: 1, code: 'A201', venue_type: 'classroom', capacity: 30, access_type: 'all', availability_status: 'unavailable',
  unavailabilities: [{ id: 1, start_at: '2026-12-08T09:00:00.000000Z', end_at: '2026-12-08T11:00:00.000000Z', reason: 'Maintenance', status: 'active' }],
};
const envelope = (venues: unknown) => ({ success: true, data: { as_of: '2026-12-08T10:00:00.000000Z', venues } });
const fetchMock = vi.fn();
beforeEach(() => {
  vi.mocked(readSession).mockReturnValue({ role: 'admin', name: 'Admin', email: 'admin@example.test', avatar: '', provider: 'demo' });
  localStorage.setItem(TOKEN_KEY, 'venue-admin-token');
  fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => { vi.unstubAllGlobals(); localStorage.clear(); });

describe('venue list', () => {
  it('loads the bodyless GET with the signed-in admin bearer token and JSON Accept header', async () => {
    fetchMock.mockResolvedValue(new Response(JSON.stringify(envelope([venue]))));
    const controller = new AbortController();
    expect(await api.getVenueList(controller.signal)).toEqual([venue]);
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe('/api/venue');
    expect(options.method ?? 'GET').toBe('GET');
    expect(options.body).toBeUndefined();
    expect(options.headers.get('Authorization')).toBe('Bearer venue-admin-token');
    expect(options.headers.get('Accept')).toBe('application/json');
    expect(options.signal).toBe(controller.signal);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
  it('does not send an admin-only request as a student', async () => {
    vi.mocked(readSession).mockReturnValue({ role: 'student', name: 'Student', email: 'student@example.test', avatar: '', provider: 'demo' });
    await expect(api.getVenueList()).rejects.toThrow('admin');
    expect(fetchMock).not.toHaveBeenCalled();
  });
  it('accepts empty lists, empty closures, and Unix timestamps', () => {
    expect(parseVenueList(envelope([]))).toEqual([]);
    expect(parseVenueList(envelope([{ ...venue, unavailabilities: [] }]))[0].unavailabilities).toEqual([]);
    expect(parseVenueList(envelope([{ ...venue, unavailabilities: [{ ...venue.unavailabilities[0], start_at: 1796720400, end_at: 1796727600 }] }]))[0].unavailabilities[0].start_at).toBe(1796720400);
  });
  it('reports backend failures and malformed records instead of crashing during rendering', () => {
    expect(() => parseVenueList({ success: false, message: 'Not allowed.' })).toThrow('Not allowed.');
    for (const values of [null, [{}], [{ ...venue, unavailabilities: null }], [{ ...venue, capacity: -1 }]]) {
      expect(() => parseVenueList(envelope(values))).toThrow('invalid');
    }
  });
});
