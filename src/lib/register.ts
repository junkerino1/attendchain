/**
 * Helpers for the register motif: a run of class sessions, each marked
 * present, late, absent, or still to come.
 */

export type Mark = 'present' | 'late' | 'absent' | 'upcoming';

/** Deterministic pseudo-random generator so mock strips don't reshuffle on re-render. */
const seeded = (seed: string) => {
  let h = 2166136261;
  for (let i = 0; i < seed.length; i++) {
    h ^= seed.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return () => {
    h ^= h << 13;
    h ^= h >>> 17;
    h ^= h << 5;
    return ((h >>> 0) % 10000) / 10000;
  };
};

/**
 * Builds a believable register of `total` sessions for a given attendance rate.
 * Used while the backend doesn't yet return per-session marks.
 * `held` sessions have happened; the rest are `upcoming`.
 */
export const marksFromRate = (rate: number, seed: string, total = 14, held = total): Mark[] => {
  const rand = seeded(seed);
  const attended = Math.round((rate / 100) * held);
  const missed = held - attended;
  const late = Math.min(attended, Math.round(attended * 0.12 * rand() + (rate < 85 ? 1 : 0)));

  const marks: Mark[] = [
    ...Array<Mark>(attended - late).fill('present'),
    ...Array<Mark>(late).fill('late'),
    ...Array<Mark>(missed).fill('absent'),
  ];
  // Fisher–Yates with the seeded generator.
  for (let i = marks.length - 1; i > 0; i--) {
    const j = Math.floor(rand() * (i + 1));
    [marks[i], marks[j]] = [marks[j], marks[i]];
  }
  return [...marks, ...Array<Mark>(Math.max(0, total - held)).fill('upcoming')];
};

export const summarise = (marks: Mark[]) => ({
  present: marks.filter((m) => m === 'present').length,
  late: marks.filter((m) => m === 'late').length,
  absent: marks.filter((m) => m === 'absent').length,
  upcoming: marks.filter((m) => m === 'upcoming').length,
});

/** The faculty rule: below 80% means the student may be barred from the final exam. */
export const BAR_THRESHOLD = 80;

export const rateTone = (rate: number): 'success' | 'warning' | 'danger' =>
  rate >= 90 ? 'success' : rate >= BAR_THRESHOLD ? 'warning' : 'danger';
