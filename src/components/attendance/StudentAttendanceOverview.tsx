/** Semester-wide official attendance grouped by subject. */
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { Badge } from '../common/Badge';
import { AttendancePercentage } from './AttendancePercentage';
import { Notice } from './AttendanceCommon';
import { formatTermCode } from '../../config/academic';
import type { AttendanceMetrics, StudentOverview } from '../../services/attendance';

const standing = (metrics: AttendanceMetrics) => metrics.meets_requirement === null ? 'No applicable data' : metrics.meets_requirement ? 'Meets requirement' : 'Below requirement';
export function Breakdown({ metrics }: { metrics: AttendanceMetrics }) {
  return <dl className="flex flex-wrap gap-x-5 gap-y-2 text-sm">{(['present', 'late', 'absent', 'excused'] as const).map(key => <div key={key} className="flex gap-2"><dt className="capitalize text-ink-2">{key}</dt><dd className="font-mono tabular-nums">{metrics[key]}</dd></div>)}</dl>;
}

export function StudentAttendanceOverview({ data, onSubject }: { data: StudentOverview; onSubject: (id: number) => void }) {
  const semester = data.terms.find(term => term.id === data.selected_term_id);
  return <section id="attendance-subjects" aria-labelledby="subjects-heading" className="space-y-4">
    <div className="space-y-1">
      <h2 id="subjects-heading" className="t-title">Attendance by Subject</h2>
      <p className="text-sm text-ink-2">Overall attendance for {semester ? `semester ${formatTermCode(semester.code)}` : 'the selected semester'}.</p>
    </div>
    <div className="grid md:grid-cols-2 gap-4">{data.subjects.map(subject => <Card key={subject.course_id}>
      <div className="flex gap-4 items-center">
        <AttendancePercentage small value={subject.attendance_percentage} meets={subject.meets_requirement} />
        <div className="min-w-0 space-y-1">
          <h3 className="font-mono font-medium">{subject.course_code}</h3>
          <p>{subject.course_name}</p>
          <Badge variant={subject.meets_requirement === null ? 'neutral' : subject.meets_requirement ? 'success' : 'danger'}>{standing(subject)}</Badge>
          <p className="text-sm text-ink-2">Requirement {subject.threshold}% - {subject.total_sessions} applicable {subject.total_sessions === 1 ? 'session' : 'sessions'} this semester</p>
        </div>
      </div>
      <div className="mt-3 space-y-3">
        <Breakdown metrics={subject} />
        <Button variant="secondary" onClick={() => onSubject(subject.course_id)}>View Details <span className="sr-only">for {subject.course_code}</span></Button>
      </div>
    </Card>)}</div>
    {!data.subjects.length && <Notice>No subjects are available for this semester.</Notice>}
    <p className="text-sm text-ink-2">Semester totals use finalised, fully verified eligible sessions. {data.pending_sessions > 0 ? `${data.pending_sessions} recorded sessions are not yet reportable.` : 'Pending and unrecorded sessions do not lower the official percentage.'}</p>
  </section>;
}
