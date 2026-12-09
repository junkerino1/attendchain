export interface GroupRoster {
  academic_group_id: number; academic_group: string; term: string; intake_code: string;
  students: { student_number: string; name: string | null }[]; total_students: number;
}
export interface DistributionInput { academic_level: string; max_students_per_group: number; student_numbers: string[] }
export interface DistributionResult {
  academic_level: string; term: string; intake_code: string; max_students_per_group: number;
  duplicates_skipped: number; total_students: number; students_added: number; student_profiles_created: number;
  already_enrolled_skipped: number; groups_created: number; groups_reused: number;
  groups: { id: number; academic_group: string; student_count: number; student_numbers: string[] }[];
  moved_students: { student_number: string; from_group_id: number; to_group_id: number }[];
}
const invalid = (): never => { throw new Error('The student enrolment service returned an invalid response.'); };
const object = (value: unknown): Record<string, unknown> => value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : invalid();
const text = (value: unknown): string => typeof value === 'string' ? value : invalid();
const integer = (value: unknown, minimum = 0): number => typeof value === 'number' && Number.isSafeInteger(value) && value >= minimum ? value : invalid();
const array = (value: unknown): unknown[] => Array.isArray(value) ? value : invalid();
export const studentNumbers = (value: string) => value.split(/[\s,;]+/).map((number) => number.trim()).filter(Boolean);
export function prepareDistribution(input: DistributionInput): DistributionInput {
  if (!input.academic_level.trim()) throw new Error('Select an academic level.');
  if (!Number.isSafeInteger(input.max_students_per_group) || input.max_students_per_group < 1 || input.max_students_per_group > 500) throw new Error('Maximum students per group must be a whole number from 1 to 500.');
  if (!Array.isArray(input.student_numbers) || !input.student_numbers.length || input.student_numbers.length > 5000
    || input.student_numbers.some((number) => typeof number !== 'string' || !number.trim() || number.trim().length > 30)) throw new Error('Enter 1–5,000 student numbers, each no longer than 30 characters.');
  return { academic_level: input.academic_level.trim(), max_students_per_group: input.max_students_per_group,
    student_numbers: input.student_numbers.map((number) => number.trim()) };
}
export function parseGroupRoster(value: unknown): GroupRoster {
  const item = object(value);
  return { academic_group_id: integer(item.academic_group_id, 1), academic_group: text(item.academic_group), term: text(item.term), intake_code: text(item.intake_code), total_students: integer(item.total_students),
    students: array(item.students).map((value) => { const student = object(value); return { student_number: text(student.student_number), name: student.name == null ? null : text(student.name) }; }) };
}
export function parseDistribution(value: unknown): DistributionResult {
  const item = object(value);
  return { academic_level: text(item.academic_level), term: text(item.term), intake_code: text(item.intake_code), max_students_per_group: integer(item.max_students_per_group, 1),
    duplicates_skipped: integer(item.duplicates_skipped), total_students: integer(item.total_students), students_added: integer(item.students_added), student_profiles_created: integer(item.student_profiles_created),
    already_enrolled_skipped: integer(item.already_enrolled_skipped), groups_created: integer(item.groups_created), groups_reused: integer(item.groups_reused),
    groups: array(item.groups).map((value) => { const group = object(value); return { id: integer(group.id, 1), academic_group: text(group.academic_group), student_count: integer(group.student_count), student_numbers: array(group.student_numbers).map(text) }; }),
    moved_students: array(item.moved_students).map((value) => { const moved = object(value); return { student_number: text(moved.student_number), from_group_id: integer(moved.from_group_id, 1), to_group_id: integer(moved.to_group_id, 1) }; }),
  };
}
