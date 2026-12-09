// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../src/services/api';
import { readSession, TOKEN_KEY } from '../src/services/session';
import { parseDistribution, parseGroupRoster, prepareDistribution, studentNumbers } from '../src/services/studentEnrolment';
vi.mock('../src/services/session', async (original) => ({ ...await original<typeof import('../src/services/session')>(), readSession: vi.fn(), clearSession: vi.fn() }));
const fetchMock = vi.fn();
const roster = { academic_group_id: 11, academic_group: 'Opaque group / A', term: '202701', intake_code: '202605', students: [{ student_number: '0001', name: null }], total_students: 1 };
const distribution = { academic_level: 'RSD2S3', term: '202701', intake_code: '202605', max_students_per_group: 15, duplicates_skipped: 1, total_students: 20, students_added: 20, student_profiles_created: 20, already_enrolled_skipped: 0, groups_created: 2, groups_reused: 0, groups: [
  { id: 11, academic_group: 'RSD2S3G1', student_count: 10, student_numbers: ['S001'] }, { id: 12, academic_group: 'RSD2S3G2', student_count: 10, student_numbers: ['S002'] },
], moved_students: [{ student_number: '0001', from_group_id: 11, to_group_id: 12 }] };
const ok = (data: unknown) => new Response(JSON.stringify({ status: 200, success: true, message: 'Done', data }));
beforeEach(() => {
  vi.mocked(readSession).mockReturnValue({ role: 'admin', name: 'Admin', email: 'admin@example.test', faculty: 'FOCS', avatar: '', provider: 'demo' });
  localStorage.setItem(TOKEN_KEY, 'admin-test-token'); fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => { vi.unstubAllGlobals(); localStorage.clear(); });
describe('programme enrolment API', () => {
  it('gets the selected numeric group ID with bearer/Accept headers and no body', async () => {
    fetchMock.mockResolvedValue(ok(roster)); const controller = new AbortController();
    expect(await api.catalogue.groupStudents(11, controller.signal)).toEqual(roster);
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe('/api/academic-groups/11/students'); expect(options.signal).toBe(controller.signal);
    expect(options.headers.get('Authorization')).toBe('Bearer admin-test-token'); expect(options.headers.get('Accept')).toBe('application/json'); expect(options.body).toBeUndefined();
    expect((await Promise.resolve(parseGroupRoster(roster))).students[0].name).toBeNull();
  });
  it('uses exactly the three distribution fields and leaves duplicate handling to the server', async () => {
    fetchMock.mockResolvedValue(ok(distribution));
    const result = await api.catalogue.distributeStudents({ academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001', 'S001', '0001'], term: 'WRONG', intake_code: 'WRONG' } as never);
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe('/api/academic-groups/distribute'); expect(options.method).toBe('POST');
    expect(JSON.parse(options.body)).toEqual({ academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001', 'S001', '0001'] });
    expect(options.headers.get('Content-Type')).toBe('application/json'); expect(options.headers.get('Authorization')).toBe('Bearer admin-test-token');
    expect(result.groups.map((group) => group.student_count)).toEqual([10, 10]); expect(result.moved_students[0].student_number).toBe('0001'); expect(result.duplicates_skipped).toBe(1);
  });
  it('checks the configured current term and does not post if it changed', async () => {
    fetchMock.mockResolvedValue(ok({ current_term: '202702' }));
    await expect(api.catalogue.distributeStudents({ academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001'] }, '202701')).rejects.toThrow('current term changed');
    expect(fetchMock).toHaveBeenCalledTimes(1); expect(new URL(fetchMock.mock.calls[0][0]).pathname).toBe('/api/term-setup/current');
  });
  it('rejects invalid local input without contacting the backend and preserves opaque student numbers', async () => {
    expect(studentNumbers('0001, S002;S002\nS003')).toEqual(['0001', 'S002', 'S002', 'S003']);
    const input = { academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001'] };
    for (const value of [0, 501, 1.5]) expect(() => prepareDistribution({ ...input, max_students_per_group: value })).toThrow('whole number');
    expect(() => prepareDistribution({ ...input, student_numbers: [] })).toThrow('student numbers');
    expect(() => prepareDistribution({ ...input, student_numbers: ['X'.repeat(31)] })).toThrow('student numbers');
    await expect(api.catalogue.groupStudents(0)).rejects.toThrow('group ID'); expect(fetchMock).not.toHaveBeenCalled();
  });
  it('rejects stale group/level identities and malformed responses', async () => {
    fetchMock.mockResolvedValueOnce(ok({ ...roster, academic_group_id: 12 })).mockResolvedValueOnce(ok({ ...distribution, academic_level: 'OTHER' }));
    await expect(api.catalogue.groupStudents(11)).rejects.toThrow('does not match');
    await expect(api.catalogue.distributeStudents({ academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001'] })).rejects.toThrow('does not match');
    expect(() => parseGroupRoster({ ...roster, students: null })).toThrow('invalid');
    expect(() => parseDistribution({ ...distribution, groups: [{ ...distribution.groups[0], id: '11' }] })).toThrow('invalid');
  });
  it('does not retry conflicts or send duplicate in-flight writes', async () => {
    let resolve!: (value: Response) => void; fetchMock.mockImplementationOnce(() => new Promise((done) => { resolve = done; }));
    const input = { academic_level: 'RSD2S3', max_students_per_group: 15, student_numbers: ['S001'] };
    const first = api.catalogue.distributeStudents(input); await expect(api.catalogue.distributeStudents(input)).rejects.toThrow('already being saved');
    expect(fetchMock).toHaveBeenCalledTimes(1); resolve(ok(distribution)); await first;
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ success: false, message: 'This term has a published timetable.' }), { status: 409 }));
    await expect(api.catalogue.distributeStudents(input)).rejects.toMatchObject({ status: 409, message: 'This term has a published timetable.' }); expect(fetchMock).toHaveBeenCalledTimes(2);
  });
});
