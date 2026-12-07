/** Stable sample attendance rates, used until the class attendance API is integrated. */
export function demoClassAttendanceRate(term: string, classCode: string): number {
  let hash = 0;
  for (const character of `${term}:${classCode}`) hash = (hash * 31 + character.charCodeAt(0)) >>> 0;
  return 70 + (hash % 281) / 10;
}
