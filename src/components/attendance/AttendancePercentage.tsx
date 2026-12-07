/** Author: LIM SHEREEN (2509846) | Accessible lightweight attendance circle; backend percentages only. */
export function AttendancePercentage({ value, meets, small = false }: { value: number | null; meets: boolean | null; small?: boolean }) {
  const colour = meets === null ? 'text-ink-3' : meets ? 'text-present' : 'text-attention';
  const safe = value === null ? 0 : Math.max(0, Math.min(100, value));
  return <div className={`relative shrink-0 ${small ? 'w-24 h-24' : 'w-36 h-36'} ${colour}`} role="img" aria-label={value === null ? 'Attendance: no applicable data' : `Attendance: ${value}%`}>
    <svg viewBox="0 0 100 100" aria-hidden className="w-full h-full"><circle cx="50" cy="50" r="43" fill="none" className="stroke-line" strokeWidth="7" /><circle cx="50" cy="50" r="43" fill="none" stroke="currentColor" strokeWidth="7" strokeDasharray={`${safe * 2.70177} 270.177`} transform="rotate(-90 50 50)" /></svg>
    <span className={`absolute inset-0 flex items-center justify-center font-mono tabular-nums ${small ? 'text-lg' : 'text-2xl'}`}>{value === null ? '—' : `${value}%`}</span>
  </div>;
}
