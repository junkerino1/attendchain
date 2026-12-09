import { readSession } from './session';
import { HttpError } from './httpError';
import { parseGroupRoster, parseDistribution, prepareDistribution, type DistributionInput } from './studentEnrolment';

export const CATALOGUE_CHANGED = 'catalogue-changed';
export interface FacultyOption { id: number; code: string; name: string }
export interface CatalogueCourse { id: number; code: string; name: string; faculty: { code: string; name: string }; lecture_hours: number | null; tutorial_hours: number | null; practical_hours: number | null }
export interface CurriculumCourse { code: string; name: string; requirement_type?: string }
export interface CatalogueLevel { academic_level: string; year: number; semester: number; courses: CurriculumCourse[] }
export interface CatalogueProgramme { code: string; name: string; faculty: string; academic_levels: CatalogueLevel[] }
export interface CatalogueTutor { id: number; user_id: number | null; staff_number: string; name: string; faculty: { code: string; name: string } }
export interface EligibleTutor { tutor_number: string; name: string }
export interface SetupGroup { id: number; academic_group: string; academic_level: string; intake_code: string; total_students: number }
export interface SetupClass { class_id: number; class_code: string; class_type: string; hours: number; sessions_per_week: number; tutor_number: string | null; tutor_name: string | null; academic_group_ids: number[] }
export interface SetupOffering { offering_code: string; term: string; course_code: string; academic_level: string[]; staff_assigned: boolean; classes: SetupClass[] }
export interface TermSetup { term: string; academic_groups: SetupGroup[]; offerings: SetupOffering[] }
export interface CourseDefaultsInput { code: string; name: string; faculty_code: string; lecture_hours: number; tutorial_hours: number; practical_hours: number }

const invalid = (): never => { throw new Error('The catalogue service returned an invalid response.'); };
export const catalogueObject = (value: unknown): Record<string, unknown> => value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const arr = (value: unknown): unknown[] => Array.isArray(value) ? value : invalid();
const str = (value: unknown): string => typeof value === 'string' ? value : invalid();
const num = (value: unknown): number => typeof value === 'number' && Number.isFinite(value) ? value : invalid();
const id = (value: unknown): number => Number.isSafeInteger(value) && Number(value) > 0 ? Number(value) : invalid();
const strings = (value: unknown): string[] => arr(value).map(str);
const faculty = (value: unknown) => typeof value === 'string' ? { code: value, name: value } : (() => { const item = catalogueObject(value); return { code: str(item.code), name: str(item.name) }; })();
const curriculum = (value: unknown): CurriculumCourse[] => arr(value).map((value) => { const item = catalogueObject(value); return { code: str(item.code), name: str(item.name), requirement_type: typeof item.requirement_type === 'string' ? item.requirement_type : undefined }; });
export const parseCatalogueCourse = (value: unknown): CatalogueCourse => {
  const item = catalogueObject(value);
  return { id: id(item.id), code: str(item.code), name: str(item.name), faculty: faculty(item.faculty),
    lecture_hours: item.lecture_hours == null ? null : num(item.lecture_hours), tutorial_hours: item.tutorial_hours == null ? null : num(item.tutorial_hours), practical_hours: item.practical_hours == null ? null : num(item.practical_hours) };
};
export const parseCatalogueProgramme = (value: unknown): CatalogueProgramme => {
  const item = catalogueObject(value);
  return { code: str(item.code), name: str(item.name), faculty: faculty(item.faculty).code,
    academic_levels: arr(item.academic_levels ?? []).map((value) => { const level = catalogueObject(value); return {
      academic_level: str(level.academic_level), year: num(level.year), semester: num(level.semester), courses: curriculum(level.courses ?? []),
    }; }) };
};
const parseTutor = (value: unknown): CatalogueTutor => {
  const item = catalogueObject(value);
  return { id: id(item.id), user_id: item.user_id == null ? null : id(item.user_id), staff_number: str(item.staff_number), name: str(item.name), faculty: faculty(item.faculty) };
};
const eligibleTutors = (value: unknown): EligibleTutor[] => arr(value).map((value) => { const item = catalogueObject(value); return { tutor_number: str(item.tutor_number), name: str(item.name) }; });
const parseOffering = (value: unknown, courseCode?: string): SetupOffering => {
  const item = catalogueObject(value);
  if (typeof item.staff_assigned !== 'boolean') return invalid();
  return { offering_code: str(item.offering_code), term: str(item.term), course_code: str(item.course_code ?? courseCode), academic_level: strings(item.academic_level), staff_assigned: item.staff_assigned,
    classes: arr(item.classes).map((value) => { const entry = catalogueObject(value); return {
      class_id: id(entry.class_id), class_code: str(entry.class_code), class_type: str(entry.class_type), hours: num(entry.hours), sessions_per_week: num(entry.sessions_per_week),
      tutor_number: entry.tutor_number == null ? null : str(entry.tutor_number), tutor_name: entry.tutor_name == null ? null : str(entry.tutor_name), academic_group_ids: arr(entry.academic_group_ids).map(id),
    }; }) };
};
export function parseTermSetup(value: unknown): TermSetup {
  const data = catalogueObject(value);
  return { term: str(data.term), academic_groups: arr(data.academic_groups).map((value) => { const item = catalogueObject(value); return {
    id: id(item.id), academic_group: str(item.academic_group), academic_level: str(item.academic_level), intake_code: str(item.intake_code), total_students: num(item.total_students),
  }; }), offerings: arr(data.offerings).map((value) => parseOffering(value)) };
}
export function prepareCourseDefaults(input: CourseDefaultsInput): CourseDefaultsInput {
  const hours = [input.lecture_hours, input.tutorial_hours, input.practical_hours];
  if (hours.some((value) => typeof value !== 'number' || !Number.isFinite(value) || value < 0 || value > 4 || !Number.isInteger(value * 2)) || !hours.some((value) => value > 0)) {
    throw new Error('Hours must be 0–4 in half-hour steps, with at least one positive duration.');
  }
  if (!input.code.trim() || !input.name.trim() || !input.faculty_code.trim()) throw new Error('Enter the course code, name and faculty.');
  return { code: input.code.trim(), name: input.name.trim(), faculty_code: input.faculty_code, lecture_hours: input.lecture_hours, tutorial_hours: input.tutorial_hours, practical_hours: input.practical_hours };
}
export function generationIssues(setup: TermSetup, levels: CatalogueLevel[]): string[] {
  const codes = new Set(levels.map((level) => level.academic_level));
  const groups = setup.academic_groups.filter((group) => codes.has(group.academic_level));
  const active = new Set(groups.map((group) => group.academic_level));
  const offerings = setup.offerings.filter((offering) => offering.academic_level.some((level) => active.has(level)));
  const issues: string[] = [];
  if (!groups.length) issues.push('Prepare academic groups for this selection.');
  if (groups.some((group) => group.total_students < 1)) issues.push('Enrol students in each prepared group before generation.');
  if (!offerings.length || offerings.some((offering) => !offering.staff_assigned || !offering.classes.length || offering.classes.some((entry) => !entry.tutor_number))) issues.push('Prepare offerings and confirm all teaching assignments.');
  // Readiness is based on prepared term snapshots, not today's editable default curriculum.
  return issues;
}

let retryAt = 0;
const throttleListeners = new Set<() => void>();
export const getCatalogueRetryAt = () => retryAt;
export const subscribeCatalogueThrottle = (listener: () => void) => { throttleListeners.add(listener); return () => { throttleListeners.delete(listener); }; };
type Transport = (path: string, options?: RequestInit) => Promise<Response>;
export function createCatalogueApi(request: Transport) {
  const scope = () => { const user = readSession(); if (user?.role !== 'admin' || !user.faculty) throw new Error('An admin account with an assigned faculty is required.'); return user.faculty; };
  const read = async (path: string, signal?: AbortSignal) => {
    const response = await request(path, { signal }); const result = catalogueObject(await response.json());
    if (result.success !== true) throw new Error(typeof result.message === 'string' ? result.message : 'The request could not be completed.');
    return catalogueObject(result.data);
  };
  const pending = new Set<string>();
  const write = async (path: string, method: string, body: object) => {
    scope();
    if (retryAt > Date.now()) throw new HttpError('Please wait before making another change.', 429, {}, retryAt);
    const key = JSON.stringify([path, method, body]);
    if (pending.has(key)) throw new Error('This change is already being saved.');
    pending.add(key);
    try {
      const response = await request(path, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      if (response.status === 204) {
        window.dispatchEvent(new Event(CATALOGUE_CHANGED));
        return {};
      }
      const textBody = await response.text();
      if (!textBody.trim()) {
        window.dispatchEvent(new Event(CATALOGUE_CHANGED));
        return {};
      }
      const result = catalogueObject(JSON.parse(textBody));
      if (result.success !== true) throw new Error(typeof result.message === 'string' ? result.message : 'Could not save the change.');
      window.dispatchEvent(new Event(CATALOGUE_CHANGED));
      return result.data == null ? {} : catalogueObject(result.data);
    } catch (error) {
      if (error instanceof HttpError && error.status === 429) { retryAt = error.retryAt; throttleListeners.forEach((listener) => listener()); }
      throw error;
    } finally { pending.delete(key); }
  };
  return {
    async groupStudents(groupId: number, signal?: AbortSignal) {
      scope(); if (!Number.isSafeInteger(groupId) || groupId < 1) throw new Error('Choose a returned academic group ID.');
      const result = parseGroupRoster(await read(`/academic-groups/${groupId}/students`, signal));
      if (result.academic_group_id !== groupId) throw new Error('The student list does not match the selected group. Refresh and try again.');
      return result;
    },
    async distributeStudents(input: DistributionInput, expectedTerm?: string) {
      const body = prepareDistribution(input);
      if (expectedTerm && str((await read('/term-setup/current')).current_term) !== expectedTerm) throw new Error('The current term changed. Refresh this page before enrolling students.');
      const result = parseDistribution(await write('/academic-groups/distribute', 'POST', body));
      if (result.academic_level !== body.academic_level) throw new Error('The allocation response does not match this academic level. Refresh the groups.');
      return result;
    },
    async faculties(signal?: AbortSignal): Promise<FacultyOption[]> { return arr((await read('/faculty', signal)).faculties).map((value) => { const item = catalogueObject(value); return { id: id(item.id), ...faculty(item) }; }); },
    async programmes(signal?: AbortSignal): Promise<CatalogueProgramme[]> { return arr((await read(`/programme?${new URLSearchParams({ faculty: scope() })}`, signal)).programmes).map(parseCatalogueProgramme); },
    async courses(signal?: AbortSignal): Promise<CatalogueCourse[]> { return arr((await read(`/course?${new URLSearchParams({ faculty: scope() })}`, signal)).courses).map(parseCatalogueCourse); },
    async tutors(signal?: AbortSignal): Promise<CatalogueTutor[]> { return arr((await read(`/tutor/${encodeURIComponent(scope())}`, signal)).tutors).map(parseTutor); },
    async createProgramme(input: { code: string; name: string; years: number; semesters_per_year: number }) { return parseCatalogueProgramme((await write('/programme', 'POST', { code: input.code.trim(), name: input.name.trim(), faculty_code: scope(), years: input.years, semesters_per_year: input.semesters_per_year })).programme); },
    async createCourse(input: CourseDefaultsInput) {
      const data = await write('/course', 'POST', prepareCourseDefaults({ ...input, faculty_code: scope() }));
      return data.course != null ? parseCatalogueCourse(data.course) : null;
    },
    async updateCourse(input: CourseDefaultsInput) { const { code, ...body } = prepareCourseDefaults({ ...input, faculty_code: scope() }); return parseCatalogueCourse((await write(`/course/${encodeURIComponent(code)}`, 'PUT', body)).course); },
    async createTutor(input: { staff_number: string; name?: string; user_id?: number }) { const body = { staff_number: input.staff_number.trim(), faculty_code: scope(), ...(input.user_id != null ? { user_id: input.user_id } : { name: input.name?.trim() }) }; return (await write('/tutor', 'POST', body)).tutor; },
    async curriculum(level: string, signal?: AbortSignal) { return curriculum((await read(`/academic-level/${encodeURIComponent(level)}/courses`, signal)).courses); },
    async saveCurriculum(level: string, codes: string[]) { return strings((await write(`/academic-level/${encodeURIComponent(level)}/courses`, 'PUT', { course_codes: [...new Set(codes)] })).course_codes); },
    async courseEligibility(code: string, signal?: AbortSignal) { const data = await read(`/course/eligibility?${new URLSearchParams({ course: code })}`, signal); const course = arr(data.courses).map(catalogueObject).find((item) => item.code === code); return course ? eligibleTutors(course.eligible_tutors) : []; },
    async saveCourseEligibility(code: string, numbers: string[]) { return eligibleTutors((await write(`/course/${encodeURIComponent(code)}/eligibility`, 'PUT', { tutor_numbers: [...new Set(numbers)] })).eligible_tutors); },
    async tutorEligibility(number: string, signal?: AbortSignal) { const data = await read(`/tutor/eligibility?${new URLSearchParams({ tutor: number })}`, signal); const tutor = arr(data.tutors).map(catalogueObject).find((item) => item.tutor_number === number); return tutor ? curriculum(tutor.eligible_courses) : []; },
    async saveTutorEligibility(number: string, codes: string[]) { return (await write('/tutor/eligibility', 'PUT', { tutor_number: number, eligible_courses: [...new Set(codes)] })).tutor; },
    async currentTerm(signal?: AbortSignal) { return str((await read('/term-setup/current', signal)).current_term); },
    async setup(term: string, programme?: string, signal?: AbortSignal): Promise<TermSetup> { if (!term) throw new Error('Select a term.'); const query = new URLSearchParams({ term }); if (programme) query.set('programme', programme); return parseTermSetup(await read(`/term-setup?${query}`, signal)); },
    async createGroups(input: { academic_level: string; term: string; intake_code: string; group_count: number }) { return write('/term-setup/groups', 'POST', { academic_level: input.academic_level, term: input.term, intake_code: input.intake_code, group_count: input.group_count }); },
    async enrol(groupId: number, numbers: string[]) { if (!Number.isSafeInteger(groupId) || groupId < 1) throw new Error('Select a returned academic group.'); return write('/academic-groups/students', 'POST', { academic_group_id: groupId, student_numbers: [...new Set(numbers)] }); },
    async prepareOffering(input: { code: string; term: string; academic_level: string[]; offering_code?: string }) { const body = { code: input.code, term: input.term, academic_level: input.academic_level, ...(input.offering_code ? { offering_code: input.offering_code } : {}) }; const result = await write('/course/offering', 'POST', body); return parseOffering(result.offering, str(catalogueObject(result.course).code)); },
    async staffing(code: string, term: string, signal?: AbortSignal) { return read(`/course/tutor?${new URLSearchParams({ code, term })}`, signal); },
    async assignStaff(input: { offering_code: string; lecturer: string | null; tutors: string[] }) {
      if (input.lecturer !== null && (typeof input.lecturer !== 'string' || !input.lecturer.trim()) || !Array.isArray(input.tutors) || input.tutors.some((value) => typeof value !== 'string' || !value.trim())) throw new Error('Choose staff-number strings from the eligible list.');
      return write('/course/assign', 'POST', { offering_code: input.offering_code, lecturer: input.lecturer, tutors: [...new Set(input.tutors)] });
    },
    async assignClass(classId: number, tutorNumber: string) { if (!Number.isSafeInteger(classId) || classId < 1 || typeof tutorNumber !== 'string' || !tutorNumber.trim()) throw new Error('Choose a returned class ID and staff number.'); return write('/class/assign', 'POST', { class_id: classId, tutor_number: tutorNumber }); },
  };
}
