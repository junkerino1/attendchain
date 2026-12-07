export interface ProgrammeLevel {
  id: number;
  academic_level: string;
  year: number;
  semester: number;
  courses: { code: string; name: string; requirement_type: string }[];
  academic_groups: {
    id: number; academic_group: string; cohort_id: number; intake_code: string;
    group_number: number; term: string; start_date: string | null; end_date: string | null; total_students: number;
  }[];
  course_offerings: { offering_code: string; course_code: string; course_name: string; term: string }[];
}

export interface Programme {
  id: number;
  code: string;
  name: string;
  faculty: { code: string; name: string };
  cohorts: { id: number; intake_code: string; total_students: number }[];
  academic_levels: ProgrammeLevel[];
}

const invalid = (): never => { throw new Error('The programme response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();
const integer = (value: unknown): number =>
  typeof value === 'number' && Number.isInteger(value) && value >= 0 ? value : invalid();
const array = (value: unknown): unknown[] => Array.isArray(value) ? value : invalid();
const date = (value: unknown): string | null => value == null ? null :
  typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(`${value}T00:00:00Z`)) ? value : invalid();

export function parseProgrammes(value: unknown): Programme[] {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve programmes.');
  return array(object(response.data).programmes).map((value) => {
    const item = object(value);
    const faculty = object(item.faculty);
    return {
      id: integer(item.id), code: text(item.code), name: text(item.name),
      faculty: { code: text(faculty.code), name: text(faculty.name) },
      cohorts: array(item.cohorts).map((value) => {
        const cohort = object(value);
        return { id: integer(cohort.id), intake_code: text(cohort.intake_code), total_students: integer(cohort.total_students) };
      }),
      academic_levels: array(item.academic_levels).map((value) => {
        const level = object(value);
        return {
          id: integer(level.id), academic_level: text(level.academic_level), year: integer(level.year), semester: integer(level.semester),
          courses: array(level.courses).map((value) => {
            const course = object(value);
            return { code: text(course.code), name: text(course.name), requirement_type: text(course.requirement_type) };
          }),
          academic_groups: array(level.academic_groups).map((value) => {
            const group = object(value);
            return {
              id: integer(group.id), academic_group: text(group.academic_group), cohort_id: integer(group.cohort_id),
              intake_code: text(group.intake_code), group_number: integer(group.group_number), term: text(group.term),
              start_date: date(group.start_date), end_date: date(group.end_date), total_students: integer(group.total_students),
            };
          }),
          course_offerings: array(level.course_offerings).map((value) => {
            const offering = object(value);
            return { offering_code: text(offering.offering_code), course_code: text(offering.course_code), course_name: text(offering.course_name), term: text(offering.term) };
          }),
        };
      }),
    };
  });
}

export interface CreateProgrammeInput {
  code: string;
  name: string;
  faculty_code: string;
}

export interface CreateAcademicLevelInput {
  year: number;
  semester: number;
  term: string;
  intake_code: string;
  group_count: number;
  course_codes: string[];
}

export function prepareProgrammeInput(input: CreateProgrammeInput): CreateProgrammeInput {
  const code = input.code.trim().toUpperCase();
  const name = input.name.trim();
  const facultyCode = input.faculty_code.trim().toUpperCase();
  if (!/^[A-Z][A-Z0-9]*$/.test(code)) throw new Error('Enter a valid programme code, such as RSD.');
  if (!name || !facultyCode) throw new Error('Enter the programme name and faculty code.');
  return { code, name, faculty_code: facultyCode };
}

export function prepareAcademicLevelInput(input: CreateAcademicLevelInput): CreateAcademicLevelInput {
  const intake = input.intake_code.trim();
  const term = input.term.trim();
  if (!/^\d{6}$/.test(intake) || !/^\d{6}$/.test(term)) throw new Error('Intake and term codes must contain six digits.');
  if (![input.year, input.semester, input.group_count].every((value) => Number.isSafeInteger(value) && value > 0)) {
    throw new Error('Year, semester and group count must be positive whole numbers.');
  }
  if (!Array.isArray(input.course_codes) || input.course_codes.some((value) => typeof value !== 'string' || !/^[A-Z0-9-]+$/i.test(value.trim()))) {
    throw new Error('Select valid course codes.');
  }
  return {
    year: input.year, semester: input.semester, term, intake_code: intake, group_count: input.group_count,
    course_codes: [...new Set(input.course_codes.map((value) => value.trim().toUpperCase()))],
  };
}
