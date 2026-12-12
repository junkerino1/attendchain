import { Card } from '../common/Card';
import { Notice } from './AttendanceCommon';
import { malaysiaDay } from '../../services/attendanceSessionDate';
import type { StudentOverview } from '../../services/attendance';

/** A week with no verified sessions is missing data, never a zero-attendance week. */
export function weeklyAttendanceSeries(data: StudentOverview) {
  const today = malaysiaDay(Date.parse(data.server_time));
  return [...data.weekly].sort((a, b) => a.week - b.week).map(week => {
    const upcoming = week.from > today;
    const percentage = !upcoming && week.total_sessions > 0 && week.attendance_percentage !== null && Number.isFinite(week.attendance_percentage)
      ? Math.max(0, Math.min(100, week.attendance_percentage)) : null;
    return { ...week, percentage, status: upcoming ? 'Upcoming' : percentage === null ? 'No verified data' : 'Reportable' };
  });
}

export function WeeklyAttendanceChart({ data }: { data: StudentOverview }) {
  const weeks = weeklyAttendanceSeries(data);
  const threshold = Math.max(0, Math.min(100, data.overall.threshold));
  const semester = data.terms.find(term => term.id === data.selected_term_id);
  const today = malaysiaDay(Date.parse(data.server_time));
  const currentWeek = semester && today >= semester.start_date && today <= semester.end_date ? semester.current_week : undefined;

  return <section id="attendance-weekly" aria-label="Weekly attendance trend">
    <Card title="Weekly Attendance" subtitle="Attendance across all subjects, week by week within the selected semester.">
      <p className="text-sm text-ink-2 mb-4">Only finalised, fully verified sessions count. Missing or future data is not counted as 0% attendance.</p>
      {weeks.length === 0 ? <Notice>No academic weeks are available for this semester.</Notice> : <>
        <div className="overflow-x-auto pt-6 pb-2" tabIndex={0} role="region" aria-label="Scrollable weekly attendance chart">
          <div className="flex gap-3" style={{ minWidth: Math.max(360, weeks.length * 44) }}>
            <div className="flex flex-col justify-between text-xs text-ink-3 h-40 shrink-0" aria-hidden="true"><span>100%</span><span>50%</span><span>0%</span></div>
            <div className="flex-1 min-w-0">
              <div role="img" aria-label={`Weekly attendance from Week ${weeks[0].week} to Week ${weeks[weeks.length - 1].week}. Requirement ${threshold}%. Exact values are available below.`} className="relative h-40 border-b border-line flex items-end gap-2">
                <div className="absolute left-0 right-0 border-t border-dashed border-ink-3 pointer-events-none z-10" style={{ bottom: `${threshold}%` }} aria-hidden="true" />
                {weeks.map(week => <div key={week.week} className="relative flex-1 h-full flex items-end justify-center" title={`Week ${week.week}: ${week.percentage === null ? week.status : `${week.percentage}% - ${week.total_sessions} applicable sessions`}. ${week.from} to ${week.to}`}>
                  {week.percentage === null ? <span className="text-xs text-ink-3 pb-1" aria-hidden="true">--</span> : <div className={`relative w-full max-w-9 rounded-t-sm ${week.percentage >= threshold ? 'bg-present' : 'bg-attention'}`} style={{ height: `${week.percentage}%`, minHeight: 2 }}>
                    <span className="absolute -top-5 left-1/2 -translate-x-1/2 text-xs font-mono text-ink whitespace-nowrap">{week.percentage}%</span>
                  </div>}
                </div>)}
              </div>
              <div className="flex gap-2 mt-2 text-xs font-mono text-ink-2">{weeks.map(week => <span key={week.week} className={`flex-1 text-center ${week.week === currentWeek ? 'font-semibold text-ink' : ''}`}>W{week.week}{week.week === currentWeek && <span className="block font-sans font-normal">Now</span>}</span>)}</div>
            </div>
          </div>
        </div>
        <p className="text-xs text-ink-2 mt-3">Dashed line: {threshold}% requirement. --: no verified data or upcoming week.</p>
        <details className="text-sm mt-4"><summary>View weekly values</summary><div className="overflow-x-auto mt-3">
          <table className="w-full text-left text-sm"><caption className="sr-only">Weekly attendance values for the selected semester</caption>
            <thead><tr className="border-b border-line"><th className="p-2" scope="col">Week</th><th className="p-2" scope="col">Dates</th><th className="p-2" scope="col">Attendance</th><th className="p-2" scope="col">Applicable sessions</th></tr></thead>
            <tbody>{weeks.map(week => <tr key={week.week} className="border-b border-line"><th className="p-2 font-normal" scope="row">Week {week.week}{week.week === currentWeek ? ' (current)' : ''}</th><td className="p-2 whitespace-nowrap">{week.from} to {week.to}</td><td className="p-2">{week.percentage === null ? week.status : `${week.percentage}%`}</td><td className="p-2 font-mono">{week.percentage === null ? '--' : week.total_sessions}</td></tr>)}</tbody>
          </table>
        </div></details>
      </>}
    </Card>
  </section>;
}
