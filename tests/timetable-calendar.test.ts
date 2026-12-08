// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../src/services/api';
import { readSession, TOKEN_KEY } from '../src/services/session';
import { createTimetableApi } from '../src/services/timetableApi';
import { parsePersonalTimetables, parseTimetableDetail, parseTimetableVersions } from '../src/services/timetable';
import { calendarDayLabels } from '../src/components/common/TimetableCalendarSummary';

vi.mock('../src/services/session', async (original) => ({
  ...await original<typeof import('../src/services/session')>(), readSession: vi.fn(), clearSession: vi.fn(),
}));
const row = { session_id: 201, slot_id: 101, class_id: 10, date: '2027-01-25', week: 2, starts_at: '2027-01-25T00:00:00Z', ends_at: '2027-01-25T02:00:00Z', status: 'cancelled', cancellation_reason: 'Recorded public holiday', replacement_for_session_id: null, day_of_week: 1, start_time: '08:00', end_time: '10:00', class_code: 'BMCS2053-L', class_type: 'lecture', course_code: 'BMCS2053', course_name: 'Example', tutor_number: '8787', tutor_name: 'Tutor', venue_code: 'A201', academic_groups: [] };
const version = { id: 5, term: '202701', version: 3, state: 'draft', created_at: '2026-12-08T09:00:00Z' };
const weekly = { ...version, view: 'weekly', slots: [{ ...row, is_locked: true }] };
const calendar = { ...version, view: 'calendar', is_preview: true, week: 2, total_weeks: 14, week_start: '2027-01-25', week_end: '2027-01-31', holidays: [{ id: 1, date: '2027-01-25', reason: 'Recorded public holiday' }], sessions: [{ ...row, session_id: null }] };
const envelope = (timetable: unknown) => ({ success: true, data: { timetable } });
const response = (value: unknown) => new Response(JSON.stringify(value), { headers: { 'Content-Type': 'application/json' } });
const fetchMock = vi.fn();
beforeEach(() => {
  vi.mocked(readSession).mockReturnValue({ role: 'admin', name: 'Admin', email: 'admin@example.test', avatar: '', provider: 'demo' });
  localStorage.setItem(TOKEN_KEY, 'admin-test-token');
  fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => { vi.unstubAllGlobals(); localStorage.clear(); });

describe('weekly and calendar timetable contract', () => {
  it('keeps the list metadata-only and template locks separate from preview IDs', () => {
    expect(parseTimetableVersions({ success: true, data: { timetables: [version] } })).toEqual([version]);
    const template = parseTimetableDetail(envelope(weekly));
    expect(template.slots[0]).toMatchObject({ slot_id: 101, is_locked: true });
    const preview = parseTimetableDetail(envelope({ ...calendar, sessions: [calendar.sessions[0], { ...calendar.sessions[0] }] }));
    expect(preview).toMatchObject({ view: 'calendar', is_preview: true, week: 2, total_weeks: 14 });
    expect(preview.slots[0].session_id).toBeUndefined();
    expect(preview.slots[0].slot_id).toBeUndefined();
    expect(preview.slots[0].is_locked).toBeUndefined();
    expect(new Set(preview.slots.map((slot) => slot.id)).size).toBe(2);
    expect(template.slots[0].is_locked).toBe(true);
  });
  it('preserves actual replacement venue/time, completed status and cancellation reasons', () => {
    const result = parseTimetableDetail(envelope({ ...calendar, state: 'active', is_preview: false, sessions: [row, {
      ...row, session_id: 202, date: '2027-01-27', day_of_week: 3, start_time: '14:00', end_time: '16:00', starts_at: '2027-01-27T06:00:00Z', ends_at: '2027-01-27T08:00:00Z', venue_code: 'D201', status: 'replacement', replacement_for_session_id: 201, cancellation_reason: null,
    }, { ...row, session_id: 203, status: 'completed' }] }));
    expect(result.slots[0].cancellation_reason).toBe('Recorded public holiday');
    expect(result.slots.find((slot) => slot.session_id === 202)).toMatchObject({ start_time: '14:00', starts_at: '2027-01-27T06:00:00Z', venue: 'D201', replacement_for_session_id: 201 });
    expect(result.slots.some((slot) => slot.status === 'completed')).toBe(true);
  });
  it('preserves holidays on empty days and the clipped final teaching week without synthesizing sessions', () => {
    const result = parseTimetableDetail(envelope({ ...calendar, state: 'archived', is_preview: false, week: 14, week_start: '2027-04-19', week_end: '2027-04-25', holidays: [{ id: 2, date: '2027-04-20', reason: 'Holiday on empty day' }], sessions: [], slots: weekly.slots }));
    expect(result.slots).toEqual([]);
    expect(calendarDayLabels(result).Tuesday).toContain('Holiday on empty day');
    expect(calendarDayLabels(result).Monday).toBe('19 Apr');
    expect(calendarDayLabels(result).Sunday).toBe('25 Apr');
    expect(() => parseTimetableDetail(envelope({ ...calendar, week: 15 }))).toThrow('invalid');
    expect(() => parseTimetableDetail(envelope({ ...calendar, sessions: [{ ...calendar.sessions[0], week: 3 }] }))).toThrow('invalid');
    expect(() => parsePersonalTimetables(envelope(calendar))).toThrow('invalid');
  });
  it('requests admin views without redundant term or week on the weekly template', async () => {
    fetchMock.mockResolvedValueOnce(response(envelope(weekly))).mockResolvedValueOnce(response(envelope(calendar)));
    await api.getTimetableVersion(5, { view: 'weekly' });
    await api.getTimetableVersion(5, { view: 'calendar', week: 2 });
    expect(new URL(fetchMock.mock.calls[0][0]).search).toBe('?view=weekly');
    expect(new URL(fetchMock.mock.calls[1][0]).search).toBe('?view=calendar&week=2');
    for (const [, options] of fetchMock.mock.calls) {
      expect(options.body).toBeUndefined();
      expect(options.headers.get('Accept')).toBe('application/json');
      expect(options.headers.get('Authorization')).toBe('Bearer admin-test-token');
    }
  });
  it.each(['student', 'tutor'] as const)('requires term and week with the current %s token and no identity overrides', async (role) => {
    vi.mocked(readSession).mockReturnValue({ role, name: 'User', email: 'user@example.test', avatar: '', provider: 'demo' });
    localStorage.setItem(TOKEN_KEY, `${role}-token`);
    fetchMock.mockResolvedValue(response({ success: true, data: { timetables: [{ ...calendar, state: 'active', is_preview: false, sessions: [row] }] } }));
    if (role === 'student') await api.getStudentTimetables('202701', 2); else await api.getTutorTimetables('202701', 2);
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe(`/api/${role}/timetable`);
    expect(new URL(url).search).toBe('?term=202701&week=2');
    expect(options.headers.get('Authorization')).toBe(`Bearer ${role}-token`);
    expect(options.headers.get('Accept')).toBe('application/json');
    expect(options.body).toBeUndefined();
  });
  it('rejects missing/invalid weeks locally and surfaces backend 422 errors without fallback requests', async () => {
    const request = vi.fn();
    const client = createTimetableApi(request);
    await expect(client.getPersonalTimetables('student', '202701', 0)).rejects.toThrow('week');
    await expect(client.getTimetableVersion(5, { view: 'calendar', week: -1 })).rejects.toThrow('week');
    await expect(client.getTimetableVersion(5, { view: 'weekly', week: 2 } as never)).rejects.toThrow('Weeks');
    expect(request).not.toHaveBeenCalled();
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ success: false, message: 'Week is outside the term.' }), { status: 422 }));
    await expect(api.getTimetableVersion(5, { view: 'calendar', week: 15 })).rejects.toThrow('Week is outside the term.');
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});
