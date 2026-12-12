import { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { SelectField, TextField } from '../../components/common/Field';
import { api } from '../../services/api';
import type { AnalyticsSummary } from '../../types';

export function TutorAtRiskPage() {
  const [analytics, setAnalytics] = useState<AnalyticsSummary>();
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [course, setCourse] = useState('');
  const [reason, setReason] = useState('');
  useEffect(() => {
    let active = true;
    setLoading(true);
    api
      .getAnalytics()
      .then((data) => {
        if (active) setAnalytics(data);
      })
      .catch(() => {
        if (active) setAnalytics(undefined);
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, []);

  const students = analytics?.critical_low_attendance_students ?? [];
  const courses = [...new Set(students.map((student) => student.course))].sort();
  const visibleStudents = students.filter((student) => {
    const late = student.risk_level === 'late_warning';
    return (!course || student.course === course)
      && (!reason || (reason === 'late') === late)
      && `${student.name} ${student.id}`.toLowerCase().includes(search.trim().toLowerCase());
  });
  const source = analytics?.source;
  const threshold = analytics?.active_policy?.min_attendance_percentage;

  return (
    <AppLayout heading="Students at Risk">
      <Page title="Analytics" description="Follow up on low attendance and repeated late arrivals in your teaching groups.">
        <Card title="Students at risk" subtitle={threshold ? `Effective attendance threshold ${threshold}%` : undefined}>
          {source === 'demo' && <p className="t-callout text-ink-2">Sample attendance data.</p>}
          {students.length > 0 && <div className="grid gap-3 sm:grid-cols-3 mb-4">
            <TextField label="Find student" value={search} onChange={(event) => setSearch(event.target.value)} />
            <SelectField label="Course" value={course} onChange={(event) => setCourse(event.target.value)}>
              <option value="">All courses</option>
              {courses.map((value) => <option key={value} value={value}>{value}</option>)}
            </SelectField>
            <SelectField label="Risk reason" value={reason} onChange={(event) => setReason(event.target.value)}>
              <option value="">All reasons</option><option value="low">Below threshold</option><option value="late">Repeated lateness</option>
            </SelectField>
          </div>}
          {loading && !analytics ? <LoadingIndicator compact label="Loading student risk…" />
            : !analytics || source === 'unavailable' ? <EmptyState title="Analytics unavailable" message="Check the connection and try again." />
            : source === 'empty' ? <EmptyState title="No verified attendance" message="Attendance records are needed to assess risk." />
            : visibleStudents.length === 0 ? <EmptyState title={students.length ? 'No matching students' : 'No students at risk'} />
            : <div className="overflow-x-auto">
              <table className="data-table">
                <thead><tr><th>Student</th><th>Course</th><th>Risk reason</th><th>Verified sessions</th><th>Missed</th><th>Late</th><th>Turn-up</th></tr></thead>
                <tbody>{visibleStudents.map((student) => {
                  const late = student.risk_level === 'late_warning';
                  return <tr key={`${student.id}-${student.course_offering_id ?? student.course}-${student.academic_term_id ?? ''}`}>
                    <th scope="row"><span className="block">{student.name}</span><Code>{student.id}</Code></th>
                    <td><Code>{student.course}</Code></td>
                    <td><Badge variant={late ? 'warning' : 'danger'}>{student.status}</Badge></td>
                    <td className="font-mono tabular-nums">{student.total_sessions ?? '—'}</td>
                    <td className="font-mono tabular-nums">{student.absent_count}</td>
                    <td className="font-mono tabular-nums">{student.late_count ?? '—'}</td>
                    <td className="font-mono tabular-nums">{student.attendance}%</td>
                  </tr>;
                })}</tbody>
              </table>
            </div>}
        </Card>
      </Page>
    </AppLayout>
  );
}
