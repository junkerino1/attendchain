import React, { useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { SelectField } from '../../components/common/Field';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { Notice, time } from '../../components/attendance/AttendanceCommon';
import { formatTermCode } from '../../config/academic';
import type { ParentStudentOverview } from '../../types';
import { useMonitoredStudent } from './ParentDashboard';

const outcomes = [
  { value: 'present', code: 'P', name: 'Present' },
  { value: 'late', code: 'L', name: 'Late' },
  { value: 'absent', code: 'A', name: 'Absent' },
  { value: 'excused', code: 'E', name: 'Excused' },
] as const;
type Counts = { present_count: number; late_count: number; absent_count: number; excused_count: number };
function OutcomeCounts({ counts }: { counts: Counts }) {
  return <dl className="grid grid-cols-4 gap-3">{outcomes.map(outcome => <div key={outcome.value} className="space-y-1">
    <dt className="text-xs text-ink-2">{outcome.code} <span>{outcome.name}</span></dt>
    <dd className={`font-mono text-lg tabular-nums ${outcome.value === 'absent' && counts.absent_count > 0 ? 'text-attention' : 'text-ink'}`}>{counts[`${outcome.value}_count`]}</dd>
  </div>)}</dl>;
}
export function ParentAttendanceOutcome({ value }: { value: string }) {
  const outcome = outcomes.find(item => item.value === value);
  return <Badge variant={value === 'present' ? 'success' : value === 'late' || value === 'pending' ? 'warning' : value === 'absent' ? 'danger' : 'neutral'}>
    {outcome ? `${outcome.code} · ${outcome.name}` : value === 'pending' || value === 'unresolved' ? 'Pending' : 'Not recorded'}
  </Badge>;
}
function AttendanceRate({ percentage, threshold }: { percentage: number | null; threshold: number }) {
  return <Badge variant={percentage === null ? 'neutral' : percentage < threshold ? 'danger' : 'success'} className="font-mono tabular-nums">
    {percentage === null ? 'No applicable data' : `${percentage}%`}
  </Badge>;
}

/** Official course counts and visible excused records use the parent-scoped backend response. */
export function ParentAttendanceDetails({ overview }: { overview: ParentStudentOverview }) {
  const [subject, setSubject] = useState('');
  const [outcome, setOutcome] = useState('');
  const allCourses = Array.isArray(overview.course_attendance) ? overview.course_attendance : [];
  const allSessions = Array.isArray(overview.recent_sessions) ? overview.recent_sessions : [];
  const courses = allCourses.filter(course => !subject || course.course_code === subject);
  const sessions = allSessions.filter(session => (!subject || session.course_code === subject) && (!outcome || session.attendance_status === outcome))
    .sort((a, b) => b.session_date.localeCompare(a.session_date) || (b.starts_at ?? '').localeCompare(a.starts_at ?? '') || b.session_id - a.session_id);
  const subjects = [...new Map(allCourses.map(course => [course.course_code, course])).values()].sort((a, b) => a.course_code.localeCompare(b.course_code));
  const counts = courses.reduce<Counts>((total, course) => ({ present_count: total.present_count + course.present_count,
    late_count: total.late_count + course.late_count, absent_count: total.absent_count + course.absent_count, excused_count: total.excused_count + course.excused_count }),
    { present_count: 0, late_count: 0, absent_count: 0, excused_count: 0 });
  const applicable = counts.present_count + counts.late_count + counts.absent_count;
  const percentage = subject ? applicable > 0 ? Math.round((counts.present_count + counts.late_count) / applicable * 10000) / 100 : null : overview.overall_attendance_percentage;
  const threshold = overview.policy?.min_attendance_percentage ?? 80;
  const unavailable = overview.attendance_status === 'unavailable';

  return <div className="space-y-4">
    {overview.attendance_status === 'demo' && <Notice>Demonstration attendance data.</Notice>}
    <Card title="Attendance summary" actions={<div className="w-full sm:w-72"><SelectField label="Subject" value={subject} onChange={e => setSubject(e.target.value)}>
      <option value="">All subjects</option>{subjects.map(course => <option key={course.course_code} value={course.course_code}>{course.course_code} · {course.course_name}</option>)}
    </SelectField></div>}>
      {unavailable ? <EmptyState title="Attendance unavailable" message="Attendance records could not be loaded. Please try again later." /> : <>
        <div className="flex flex-wrap items-center justify-between gap-3 mb-5"><div><p className="text-sm text-ink-2">{subject ? 'Subject attendance' : 'Overall attendance'}</p><p className="text-xs text-ink-2 mt-1">Requirement {threshold}% · {applicable} applicable {applicable === 1 ? 'session' : 'sessions'}</p></div><AttendanceRate percentage={percentage} threshold={threshold} /></div>
        <OutcomeCounts counts={counts} />
        <p className="text-sm text-ink-2 mt-4">E = Excused. Approved leave is excluded from the attendance rate.</p>
      </>}
    </Card>

    {!unavailable && <Card title="Attendance by subject" padding="p-0">
      {courses.length === 0 ? <EmptyState title="No attendance records" message="Subject attendance will appear once records are available." /> : <>
        <div className="md:hidden divide-y divide-line">{courses.map(course => <article key={course.course_offering_id} className="p-4 space-y-3">
          <div className="flex items-start justify-between gap-3"><div><Code>{course.course_code}</Code><p className="text-sm mt-1">{course.course_name}</p><p className="text-xs text-ink-2">Term {formatTermCode(course.academic_term_code)}</p></div><AttendanceRate percentage={course.attendance_percentage} threshold={threshold} /></div>
          <OutcomeCounts counts={course} />
        </article>)}</div>
        <div className="hidden md:block overflow-x-auto"><table className="data-table"><caption className="sr-only">Attendance by subject, including excused leave</caption>
          <thead><tr><th scope="col">Subject</th><th scope="col">Term</th>{outcomes.map(item => <th key={item.value} scope="col" className="text-center" aria-label={item.name}><abbr title={item.name} className="no-underline">{item.code}</abbr></th>)}<th scope="col" className="text-right">Attendance</th></tr></thead>
          <tbody>{courses.map(course => <tr key={course.course_offering_id}><td><Code>{course.course_code}</Code><p className="text-sm text-ink-2 mt-1">{course.course_name}</p></td><td className="font-mono">{formatTermCode(course.academic_term_code)}</td>
            {outcomes.map(item => <td key={item.value} className="text-center font-mono tabular-nums" aria-label={`${item.name}: ${course[`${item.value}_count`]}`}>{course[`${item.value}_count`]}</td>)}
            <td className="text-right"><AttendanceRate percentage={course.attendance_percentage} threshold={threshold} /></td>
          </tr>)}</tbody>
        </table></div>
      </>}
    </Card>}

    {!unavailable && <Card title="Recent attendance" subtitle="Latest verified attendance records" actions={<div className="w-full sm:w-56"><SelectField label="Attendance outcome" value={outcome} onChange={e => setOutcome(e.target.value)}>
      <option value="">All outcomes</option>{outcomes.map(item => <option key={item.value} value={item.value}>{item.code} · {item.name}</option>)}
    </SelectField></div>} padding="p-0">
      {sessions.length === 0 ? <EmptyState title={outcome ? 'No matching attendance records' : 'No recent attendance records'} message={outcome === 'excused' ? 'No excused attendance appears in the recent records for this selection.' : 'Attendance records will appear here once available.'} /> : <>
        <div className="md:hidden divide-y divide-line">{sessions.map(session => <article key={session.session_id} className="p-4 space-y-2">
          <div className="flex items-start justify-between gap-3"><div><Code>{session.course_code}</Code><p className="text-sm mt-1">{session.course_name}</p></div><ParentAttendanceOutcome value={session.attendance_status} /></div>
          <p className="text-sm font-mono">{session.starts_at ? time(session.starts_at) : session.session_date}</p><p className="text-xs text-ink-2">{session.class_code} · {session.venue_code || 'Venue unavailable'}</p>
        </article>)}</div>
        <div className="hidden md:block overflow-x-auto"><table className="data-table"><caption className="sr-only">Recent student attendance records</caption>
          <thead><tr><th scope="col">Date (Malaysia)</th><th scope="col">Subject</th><th scope="col">Class / Venue</th><th scope="col" className="text-right">Attendance</th></tr></thead>
          <tbody>{sessions.map(session => <tr key={session.session_id}><td className="whitespace-nowrap font-mono">{session.starts_at ? time(session.starts_at) : session.session_date}</td><td><Code>{session.course_code}</Code><p className="text-sm text-ink-2 mt-1">{session.course_name}</p></td><td><span className="font-mono">{session.class_code}</span><p className="text-xs text-ink-2">{session.venue_code || 'Venue unavailable'}</p></td><td className="text-right"><ParentAttendanceOutcome value={session.attendance_status} /></td></tr>)}</tbody>
        </table></div>
      </>}
    </Card>}
  </div>;
}

export const ParentAttendancePage: React.FC = () => {
  const { current, overview, loading, error, students, selected, selectStudent } = useMonitoredStudent();
  const selector = students.length > 1 ? <div className="w-full sm:w-64"><SelectField label="Linked student" value={selected} onChange={e => selectStudent(e.target.value)}>
    {students.map(student => <option key={student.id} value={student.id}>{student.name}</option>)}
  </SelectField></div> : undefined;
  return <AppLayout heading="Attendance"><Page title="Attendance" description={current ? `${current.name} (${current.id})` : 'Attendance for your linked student'} actions={selector}>
    {error && <Notice error>{error}</Notice>}
    {loading && !current && <Card><LoadingIndicator compact label="Loading attendance…" /></Card>}
    {current && overview ? (
      <LoadingOverlay spinning={loading} label="Loading attendance…">
        <ParentAttendanceDetails key={overview.student.id} overview={overview} />
      </LoadingOverlay>
    ) : !loading && !error && <Card><EmptyState title={current ? 'No attendance records' : 'No linked student'} message={current ? 'Attendance records will appear here once available.' : 'Link a student to view attendance.'} /></Card>}
  </Page></AppLayout>;
};
