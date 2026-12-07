export interface CourseStaff {
  tutor_number: string;
  name: string;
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
