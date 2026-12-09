export interface FacultyCourse {
  id: number;
  code: string;
  name: string;
  total_students: number | null;
  lecturer: string | null;
  faculty: { id: number; code: string; name: string };
}

const invalid = (): never => { throw new Error('The courses response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();
const integer = (value: unknown): number =>
  typeof value === 'number' && Number.isInteger(value) && value >= 0 ? value : invalid();

export function parseFacultyCourses(value: unknown): FacultyCourse[] {
  const response = object(value);
  if (response.success !== true) {
    throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve courses.');
  }
  const courses = object(response.data).courses;
  if (!Array.isArray(courses)) return invalid();
  return courses.map((value) => {
    const course = object(value);
    const faculty = object(course.faculty);
    return {
      id: integer(course.id), code: text(course.code), name: text(course.name),
      total_students: course.total_students == null ? null : integer(course.total_students),
      lecturer: course.lecturer == null ? null : text(course.lecturer),
      faculty: { id: integer(faculty.id), code: text(faculty.code), name: text(faculty.name) },
    };
  });
}
