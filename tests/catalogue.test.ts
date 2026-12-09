// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../src/services/api';
import { clearSession, readSession, TOKEN_KEY } from '../src/services/session';
import { CATALOGUE_CHANGED, generationIssues, parseCatalogueProgramme, parseTermSetup, prepareCourseDefaults } from '../src/services/catalogue';
import { HttpError, responseError } from '../src/services/httpError';
import { executeAction, loadActions } from '../src/services/portalOperations';

vi.mock('../src/services/session', async (original) => ({ ...await original<typeof import('../src/services/session')>(), readSession: vi.fn(), clearSession: vi.fn() }));
const faculty = { id: 1, code: 'FOCS', name: 'Computing' };
const course = { id: 51, code: 'BMDS1003', name: 'INTRODUCTION TO DATA SCIENCE', faculty, lecture_hours: 2, tutorial_hours: 1, practical_hours: 2, total_students: null, lecturer: null };
const programme = { code: 'RSD', name: 'Software System Development', faculty: 'FOCS', academic_levels: Array.from({ length: 6 }, (_, index) => ({ academic_level: `LEVEL-${index + 1}`, year: Math.floor(index / 3) + 1, semester: index % 3 + 1 })) };
const offering = { offering_code: 'OPAQUE/offer-61', course_code: course.code, term: '202902', academic_level: ['LEVEL-6'], staff_assigned: false, classes: [
  { class_id: 101, class_code: 'Opaque lecture code', class_type: 'lecture', hours: 2, sessions_per_week: 1, tutor_number: null, tutor_name: null, academic_group_ids: [11] },
  { class_id: 102, class_code: 'Opaque tutorial code', class_type: 'tutorial', hours: 1, sessions_per_week: 1, tutor_number: null, tutor_name: null, academic_group_ids: [11] },
  { class_id: 103, class_code: 'Opaque practical code', class_type: 'practical', hours: 2, sessions_per_week: 1, tutor_number: null, tutor_name: null, academic_group_ids: [11] },
] };
const setup = { term: '202902', academic_groups: [{ id: 11, academic_group: 'Same display label', academic_level: 'LEVEL-6', intake_code: '202801', total_students: 2 }, { id: 12, academic_group: 'Same display label', academic_level: 'LEVEL-6', intake_code: '202802', total_students: 2 }], offerings: [offering] };
const fetchMock = vi.fn();
const ok = (data: unknown, status = 200) => new Response(JSON.stringify({ status, success: true, message: 'Done', data, meta: { timestamp: '2026-12-09T00:00:00Z' } }), { status });
const body = (index = 0) => JSON.parse(fetchMock.mock.calls[index][1].body);
beforeEach(() => {
  vi.mocked(readSession).mockReturnValue({ role: 'admin', name: 'Admin', email: 'admin@example.test', faculty: 'FOCS', avatar: '', provider: 'demo' });
  localStorage.setItem(TOKEN_KEY, 'catalogue-admin-token');
  fetchMock.mockReset(); vi.stubGlobal('fetch', fetchMock);
});
afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers(); localStorage.clear(); });

describe('catalogue contracts', () => {
  it('keeps the existing course form but replaces obsolete Swagger fields with the flat request', async () => {
    const spec = { components: { schemas: {} }, paths: { '/api/course': { post: { summary: 'Create course', tags: ['Catalogue'], 'x-portal-roles': ['admin'], requestBody: { content: { 'application/json': { schema: { type: 'object', properties: { term: { type: 'string' }, offering: { type: 'object', properties: { tutor_id: { type: 'integer' } } } } } } } } } } } };
    fetchMock.mockImplementation(async (url) => String(url).includes('/swagger/') ? new Response(JSON.stringify(spec)) : new Response(JSON.stringify({ success: true, data: { course } }), { headers: { 'Content-Type': 'application/json' } }));
    const action = (await loadActions()).find((item) => item.id === 'POST /course')!;
    expect(action.fields.map((field) => field.name)).toEqual(['code', 'name', 'faculty_code', 'lecture_hours', 'tutorial_hours', 'practical_hours']);
    await executeAction(action, { 'body:code': course.code, 'body:name': course.name, 'body:faculty_code': 'OTHER', 'body:lecture_hours': '2', 'body:tutorial_hours': '1', 'body:practical_hours': '2' }, new AbortController().signal);
    expect(body(1)).toEqual({ code: course.code, name: course.name, faculty_code: 'FOCS', lecture_hours: 2, tutorial_hours: 1, practical_hours: 2 });
  });
  it('reads catalogue courses without a term and accepts legacy null durations/counts', async () => {
    fetchMock.mockResolvedValue(ok({ courses: [{ ...course, lecture_hours: null }] }));
    expect((await api.catalogue.courses())[0].lecture_hours).toBeNull();
    const [url, options] = fetchMock.mock.calls[0];
    expect(new URL(url).pathname).toBe('/api/course');
    expect(new URL(url).search).toBe('?faculty=FOCS');
    expect(options.body).toBeUndefined();
    expect(options.headers.get('Authorization')).toBe('Bearer catalogue-admin-token');
    expect(options.headers.get('Accept')).toBe('application/json');
  });
  it('creates a programme once and uses exactly the levels returned, including manual structures', async () => {
    fetchMock.mockResolvedValue(ok({ programme }, 201));
    const result = await api.catalogue.createProgramme({ code: 'RSD', name: programme.name, years: 2, semesters_per_year: 3 });
    expect(result.academic_levels).toHaveLength(6);
    expect(body()).toEqual({ code: 'RSD', name: programme.name, faculty_code: 'FOCS', years: 2, semesters_per_year: 3 });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(parseCatalogueProgramme({ ...programme, academic_levels: [programme.academic_levels[3]] }).academic_levels).toHaveLength(1);
  });
  it('creates a flat course with scoped faculty and edits defaults without sending code in the body', async () => {
    fetchMock.mockResolvedValue(ok({ course }, 201));
    const input = { code: course.code, name: course.name, faculty_code: 'OTHER', lecture_hours: 2, tutorial_hours: 1, practical_hours: 2, term: 'DO-NOT-SEND', offering: { lecturer: 1 } };
    await api.catalogue.createCourse(input);
    expect(body()).toEqual({ code: course.code, name: course.name, faculty_code: 'FOCS', lecture_hours: 2, tutorial_hours: 1, practical_hours: 2 });
    expect(fetchMock.mock.calls[0][1].headers.get('Content-Type')).toBe('application/json');
    fetchMock.mockResolvedValue(ok({ course: { ...course, lecture_hours: 3 } }));
    await api.catalogue.updateCourse({ ...input, lecture_hours: 3 });
    expect(new URL(fetchMock.mock.calls[1][0]).pathname).toBe('/api/course/BMDS1003');
    expect(fetchMock.mock.calls[1][1].method).toBe('PUT');
    expect(body(1)).not.toHaveProperty('code');
    expect(body(1)).not.toHaveProperty('offering');
  });
  it('accepts 204 No Content when creating a course', async () => {
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }));
    const created = await api.catalogue.createCourse({ ...course, faculty_code: 'FOCS' });
    expect(created).toBeNull();
    expect(body()).toEqual({ code: course.code, name: course.name, faculty_code: 'FOCS', lecture_hours: 2, tutorial_hours: 1, practical_hours: 2 });
  });
  it('enforces half-hour defaults, range and a positive duration before writes', async () => {
    for (const hours of [-1, 0.25, 4.5, NaN]) expect(() => prepareCourseDefaults({ ...course, faculty_code: 'FOCS', lecture_hours: hours })).toThrow('Hours');
    await expect(api.catalogue.createCourse({ ...course, faculty_code: 'FOCS', lecture_hours: 0, tutorial_hours: 0, practical_hours: 0 })).rejects.toThrow('positive');
    expect(fetchMock).not.toHaveBeenCalled();
  });
  it('creates tutor profiles with a staff-number string and either name or an existing user ID', async () => {
    fetchMock.mockImplementation(async () => ok({ tutor: { id: 5 } }, 201));
    await api.catalogue.createTutor({ staff_number: '0007', name: 'Pending Tutor' });
    expect(body()).toEqual({ staff_number: '0007', name: 'Pending Tutor', faculty_code: 'FOCS' });
    await api.catalogue.createTutor({ staff_number: '9001', name: 'Not sent', user_id: 14 });
    expect(body(1)).toEqual({ staff_number: '9001', faculty_code: 'FOCS', user_id: 14 });
    expect(body(1)).not.toHaveProperty('term');
  });
  it('saves complete curriculum and eligibility selections with PUT, including empty lists', async () => {
    const changed = vi.fn(); window.addEventListener(CATALOGUE_CHANGED, changed);
    fetchMock.mockResolvedValueOnce(ok({ academic_level: 'LEVEL-6', course_codes: [] }))
      .mockResolvedValueOnce(ok({ course_code: course.code, eligible_tutors: [] }))
      .mockResolvedValueOnce(ok({ status: 'success', tutor: { tutor_number: '0007', eligible_courses: [] } }));
    expect(await api.catalogue.saveCurriculum('LEVEL-6', [])).toEqual([]);
    await api.catalogue.saveCourseEligibility(course.code, []);
    await api.catalogue.saveTutorEligibility('0007', []);
    expect(fetchMock.mock.calls.every(([, options]) => options.method === 'PUT')).toBe(true);
    expect(body()).toEqual({ course_codes: [] });
    expect(body(1)).toEqual({ tutor_numbers: [] });
    expect(body(2)).toEqual({ tutor_number: '0007', eligible_courses: [] });
    expect(changed).toHaveBeenCalledTimes(3); window.removeEventListener(CATALOGUE_CHANGED, changed);
  });
  it('uses the configured term and returned IDs without deriving them from display codes', async () => {
    fetchMock.mockResolvedValueOnce(ok({ current_term: '202902' })).mockResolvedValueOnce(ok(setup))
      .mockResolvedValueOnce(ok({ academic_group: 'Same display label', term: '202902', student_numbers: ['000123'], added_count: 1, total_students: 3 }));
    expect(await api.catalogue.currentTerm()).toBe('202902');
    const current = await api.catalogue.setup('202902', 'RSD');
    expect(current.academic_groups.map((group) => group.id)).toEqual([11, 12]);
    await api.catalogue.enrol(current.academic_groups[1].id, ['000123']);
    expect(new URL(fetchMock.mock.calls[2][0]).pathname).toBe('/api/academic-groups/students');
    expect(body(2)).toEqual({ academic_group_id: 12, student_numbers: ['000123'] });
    expect(new URL(fetchMock.mock.calls[1][0]).searchParams.get('term')).toBe('202902');
  });
  it('prepares groups separately from curriculum and offerings, including an explicit selected term', async () => {
    fetchMock.mockResolvedValueOnce(ok({ academic_level: 'LEVEL-6', term: '202902', cohort: { id: 4, intake_code: '202801' }, academic_groups: [{ id: 11, academic_group: 'Opaque group' }] }, 201))
      .mockResolvedValueOnce(ok({ course: { code: course.code, name: course.name }, offering }, 201));
    await api.catalogue.createGroups({ academic_level: 'LEVEL-6', term: '202902', intake_code: '202801', group_count: 1 });
    expect(body()).toEqual({ academic_level: 'LEVEL-6', term: '202902', intake_code: '202801', group_count: 1 });
    const created = await api.catalogue.prepareOffering({ code: course.code, term: '202902', academic_level: ['LEVEL-6', 'OTHER-LEVEL'], offering_code: 'Custom pool' });
    expect(body(1)).toEqual({ code: course.code, term: '202902', academic_level: ['LEVEL-6', 'OTHER-LEVEL'], offering_code: 'Custom pool' });
    expect(created.staff_assigned).toBe(false);
    expect(created.classes[0].hours).toBe(2);
    expect(body(1)).not.toHaveProperty('hours'); expect(body(1)).not.toHaveProperty('tutors');
  });
  it('uses staff-number strings in staffing and class overrides and retains an automatic empty pool', async () => {
    fetchMock.mockImplementation(async () => ok({ assignments: [], updated_class_ids: [102, 103] }));
    await api.catalogue.assignStaff({ offering_code: offering.offering_code, lecturer: '0007', tutors: [] });
    await api.catalogue.assignClass(102, '9001');
    expect(body()).toEqual({ offering_code: offering.offering_code, lecturer: '0007', tutors: [] });
    expect(body(1)).toEqual({ class_id: 102, tutor_number: '9001' });
    await expect(api.catalogue.assignStaff({ offering_code: 'X', lecturer: 7, tutors: [8] } as never)).rejects.toThrow('staff-number');
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });
  it('checks generation against saved term assignments, not edited catalogue defaults', () => {
    const levels = [{ academic_level: 'LEVEL-6', year: 2, semester: 3, courses: [{ code: 'NEW-DEFAULT', name: 'New curriculum' }] }];
    expect(generationIssues(parseTermSetup(setup), levels)).toContain('Prepare offerings and confirm all teaching assignments.');
    const prepared = parseTermSetup({ ...setup, offerings: [{ ...offering, staff_assigned: true, classes: offering.classes.map((entry) => ({ ...entry, tutor_number: '0007', tutor_name: 'Tutor' })) }] });
    expect(generationIssues(prepared, levels)).toEqual([]);
    expect(prepared.offerings[0].classes[0].hours).toBe(2);
    expect(generationIssues({ ...prepared, academic_groups: prepared.academic_groups.map((group) => ({ ...group, total_students: 0 })) }, levels)).toContain('Enrol students in each prepared group before generation.');
  });
  it('blocks duplicate pending writes and never retries conflicts automatically', async () => {
    let resolve!: (value: Response) => void; fetchMock.mockImplementationOnce(() => new Promise((done) => { resolve = done; }));
    const input = { ...course, faculty_code: 'FOCS' };
    const first = api.catalogue.createCourse(input);
    await expect(api.catalogue.createCourse(input)).rejects.toThrow('already being saved');
    expect(fetchMock).toHaveBeenCalledTimes(1); resolve(ok({ course }, 201)); await first;
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ success: false, message: 'A class still uses this eligibility.' }), { status: 409 }));
    await expect(api.catalogue.saveCourseEligibility(course.code, [])).rejects.toMatchObject({ status: 409, message: 'A class still uses this eligibility.' });
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });
  it('preserves field errors, reports access denied, and triggers the existing 401 flow', async () => {
    const validation = await responseError(new Response(JSON.stringify({ message: 'Validation failed', data: { errors: { lecture_hours: ['Use half-hour steps.'] } } }), { status: 422 }));
    expect(validation.fields).toEqual({ lecture_hours: ['Use half-hour steps.'] });
    fetchMock.mockResolvedValueOnce(new Response(JSON.stringify({ message: 'Forbidden.' }), { status: 403 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ message: 'Expired.' }), { status: 401 }));
    await expect(api.catalogue.courses()).rejects.toThrow('Access denied');
    await expect(api.catalogue.courses()).rejects.toThrow('session has expired');
    expect(clearSession).toHaveBeenCalled();
  });
  it('honours Retry-After and blocks additional writes until an explicit retry after the deadline', async () => {
    vi.useFakeTimers(); const now = Date.now(); vi.setSystemTime(now);
    fetchMock.mockResolvedValueOnce(new Response(JSON.stringify({ message: 'Slow down.' }), { status: 429, headers: { 'Retry-After': '30' } }))
      .mockResolvedValue(ok({ course_code: course.code, eligible_tutors: [] }));
    let error: unknown; try { await api.catalogue.saveCourseEligibility(course.code, []); } catch (value) { error = value; }
    expect(error).toBeInstanceOf(HttpError); expect((error as HttpError).retryAt).toBe(now + 30_000);
    await expect(api.catalogue.saveCourseEligibility(course.code, [])).rejects.toMatchObject({ status: 429 });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    vi.setSystemTime(now + 30_001); await api.catalogue.saveCourseEligibility(course.code, []);
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });
});
