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
  total_students: number;
  total_groups: number;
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

function parseProgrammeRecord(value: unknown): Programme {
  const item = object(value);
  const faculty = object(item.faculty);
  const cohorts = item.cohorts == null ? [] : array(item.cohorts).map((value) => {
    const cohort = object(value);
    return { id: integer(cohort.id), intake_code: text(cohort.intake_code), total_students: integer(cohort.total_students) };
  });
  const academic_levels = item.academic_levels == null ? [] : array(item.academic_levels).map((value) => {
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
  });
  const derivedStudents = cohorts.length > 0
    ? cohorts.reduce((sum, cohort) => sum + cohort.total_students, 0)
    : academic_levels.reduce((sum, level) => sum + level.academic_groups.reduce((gSum, group) => gSum + group.total_students, 0), 0);
  const derivedGroups = academic_levels.reduce((sum, level) => sum + level.academic_groups.length, 0);
  return {
    id: integer(item.id), code: text(item.code), name: text(item.name),
    faculty: { code: text(faculty.code), name: text(faculty.name) },
    total_students: item.total_students == null ? derivedStudents : integer(item.total_students),
    total_groups: item.total_groups == null ? derivedGroups : integer(item.total_groups),
    cohorts,
    academic_levels,
  };
}

export function parseProgrammes(value: unknown): Programme[] {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve programmes.');
  return array(object(response.data).programmes).map(parseProgrammeRecord);
}

export function parseProgramme(value: unknown): Programme {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve programme.');
  return parseProgrammeRecord(object(response.data).programme);
}

export interface CreateProgrammeLevelInput {
  year: number;
  semester: number;
  course_codes: string[];
}

export interface CreateProgrammeInput {
  code: string;
  name: string;
  faculty_code: string;
  academic_levels: CreateProgrammeLevelInput[];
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
  if (!Array.isArray(input.academic_levels) || input.academic_levels.length === 0) {
    throw new Error('Add at least one academic year and semester.');
  }

  const seenLevels = new Set<string>();
  const seenCourses = new Set<string>();
  const academic_levels = input.academic_levels.map((level) => {
    if (!Number.isSafeInteger(level.year) || level.year < 1 || !Number.isSafeInteger(level.semester) || level.semester < 1) {
      throw new Error('Year and semester must be positive whole numbers.');
    }
    const levelKey = `${level.year}-${level.semester}`;
    if (seenLevels.has(levelKey)) {
      throw new Error(`Duplicate Year ${level.year} Semester ${level.semester} entry.`);
    }
    seenLevels.add(levelKey);

    if (!Array.isArray(level.course_codes) || level.course_codes.some((value) => typeof value !== 'string' || !/^[A-Z0-9-]+$/i.test(value.trim()))) {
      throw new Error('Select valid course codes.');
    }
    const uniqueCodes = [...new Set(level.course_codes.map((value) => value.trim().toUpperCase()))];
    for (const courseCode of uniqueCodes) {
      if (seenCourses.has(courseCode)) {
        throw new Error(`Course ${courseCode} can only be assigned to one semester.`);
      }
      seenCourses.add(courseCode);
    }
    return {
      year: level.year,
      semester: level.semester,
      course_codes: uniqueCodes,
    };
  });

  return { code, name, faculty_code: facultyCode, academic_levels };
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
