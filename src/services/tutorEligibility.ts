export interface TutorEligibility {
  tutor_number: string;
  name: string;
  eligible_courses: { code: string; name: string }[];
}

const invalid = (): never => { throw new Error('The tutor eligibility response is invalid. Please try again.'); };
const object = (value: unknown): Record<string, unknown> =>
  value && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' && value.trim() ? value : invalid();

export function parseTutorEligibility(value: unknown): TutorEligibility[] {
  const response = object(value);
  if (response.success !== true) {
    throw new Error(typeof response.message === 'string' ? response.message : 'Could not retrieve tutor eligibility.');
  }
  const data = object(response.data);
  if (data.status !== 'success' || !Array.isArray(data.tutors)) return invalid();
  return data.tutors.map((value) => {
    const tutor = object(value);
    if (!Array.isArray(tutor.eligible_courses)) return invalid();
    return {
      tutor_number: text(tutor.tutor_number), name: text(tutor.name),
      eligible_courses: tutor.eligible_courses.map((value) => {
        const course = object(value);
        return { code: text(course.code), name: text(course.name) };
      }),
    };
  });
}

/** Keep existing assignments selectable, even if absent from the current-term catalogue. */
export function eligibilityCourseOptions(
  courses: { code: string; name: string }[],
  existing: { code: string; name: string }[],
): { code: string; name: string }[] {
  return [...new Map([...existing, ...courses].map((course) => [course.code, { code: course.code, name: course.name }])).values()]
    .sort((a, b) => a.code.localeCompare(b.code));
}
