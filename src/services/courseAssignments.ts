export interface CourseStaff {
  tutor_number: string;
  name: string;
}

export interface EligibleCourseStaff extends CourseStaff {
  /** Primary key of the tutor profile, NOT users.id or the staff number. */
  id: number;
}

export type CourseOfferingAssignments = CourseTutorAssignments['offerings'][number];
export interface AssignCourseStaffInput {
  offering_code: string;
  lecturer: number | null;
  tutors: number[];
}

/** Eligibility controls who may be picked; staffing supplies legacy responses' profile IDs. */
export function parseCourseEligibleStaff(value: unknown, code: string, staffing?: unknown): EligibleCourseStaff[] {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not load eligible staff.');
  const course = array(object(response.data).courses).map(object).find((item) => item.code === code);
  if (!course) return invalid();
  const directory = staffing == null ? [] : array(object(object(staffing).data).tutors).map(object);
  const people = array(course.eligible_tutors).map((value) => {
    const person = object(value);
    const number = text(person.tutor_number);
    const profile = directory.find((item) => item.staff_number === number);
    const id = person.tutor_id ?? person.id ?? profile?.id;
    if (typeof id !== 'number' || !Number.isSafeInteger(id) || id <= 0) {
      throw new Error('Could not resolve the tutor profile IDs. Please refresh and try again.');
    }
    return { id, tutor_number: number, name: text(person.name) };
  });
  return [...new Map(people.map((person) => [person.tutor_number, person])).values()];
}

export function courseStaffInput(offering: CourseOfferingAssignments, people: EligibleCourseStaff[], lecturer: string, tutors: string[]): AssignCourseStaffInput {
  const resolve = (number: string) => {
    const person = people.find((item) => item.tutor_number === number);
    if (!person) throw new Error('Choose staff from the eligible list. Remove any staff who are no longer eligible.');
    return person.id;
  };
  const hasLectures = offering.classes.some((item) => item.class_type.toLowerCase() === 'lecture');
  const hasTutorClasses = offering.classes.some((item) => ['tutorial', 'practical'].includes(item.class_type.toLowerCase()));
  if (!offering.classes.length) throw new Error('Create classes for this offering before assigning staff.');
  if (hasLectures && !lecturer) throw new Error('Choose a lecturer for this offering.');
  if (!hasLectures && lecturer) throw new Error('This offering has no lectures. Clear the lecturer selection.');
  if (hasTutorClasses && !tutors.length) throw new Error('Choose at least one tutor for this offering.');
  return { offering_code: offering.offering_code, lecturer: lecturer ? resolve(lecturer) : null,
    tutors: [...new Set(tutors)].map(resolve) };
}

export interface CourseClass {
  class_id: number;
  class_code: string;
  class_type: string;
  tutor_number: string | null;
  tutor_name: string | null;
  academic_groups: string[];
}

export interface CourseTutorAssignments {
  course: { code: string; name: string };
  term: string;
  offerings: {
    offering_code: string;
    lecturers: CourseStaff[];
    tutors: CourseStaff[];
    classes: CourseClass[];
  }[];
}

const invalid = (): never => { throw new Error('The course assignment response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();
const array = (value: unknown): unknown[] => Array.isArray(value) ? value : invalid();
const staff = (value: unknown): CourseStaff[] => array(value).map((value) => {
  const person = object(value);
  return { tutor_number: text(person.tutor_number), name: text(person.name) };
});

export function parseCourseTutorAssignments(value: unknown): CourseTutorAssignments {
  const response = object(value);
  if (response.success !== true) throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve course assignments.');
  const data = object(response.data);
  if (data.status !== 'success') return invalid();
  const course = object(data.course);
  return {
    course: { code: text(course.code), name: text(course.name) }, term: text(data.term),
    offerings: array(data.offerings).map((value) => {
      const offering = object(value);
      return {
        offering_code: text(offering.offering_code),
        lecturers: staff(offering.lecturers), tutors: staff(offering.tutors),
        classes: array(offering.classes).map((value) => {
          const item = object(value);
          if (typeof item.class_id !== 'number' || !Number.isInteger(item.class_id) || item.class_id <= 0) return invalid();
          return {
            class_id: item.class_id, class_code: text(item.class_code), class_type: text(item.class_type),
            tutor_number: item.tutor_number == null ? null : text(item.tutor_number),
            tutor_name: item.tutor_name == null ? null : text(item.tutor_name),
            academic_groups: array(item.academic_groups).map(text),
          };
        }),
      };
    }),
  };
}
