import React, { useState, useEffect } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { Code, EmptyState, LinkRow } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { ParentLinkedStudent, ParentStudentOverview, Student } from '../../types';

export const PARENT_STUDENT_KEY = 'tarumt_parent_student_id';

const mapOverviewToStudent = (ov: ParentStudentOverview): Student => ({
  id: ov.student.student_number,
  name: ov.student.name,
  programme: ov.student.programme_name || ov.student.programme_code || 'FOCS Programme',
  year_sem: ov.student.intake_code || '2026',
  email: ov.student.email || '',
  attendance_rate: Number(ov.overall_attendance_percentage ?? 0),
  status: ov.is_below_threshold ? 'Below Threshold' : 'Active',
  parent_linked: true,
  parent_name: null,
  parent_email: null,
  leave_balance: Number(ov.leave_overview?.quota?.remaining ?? 0),
});

export const useMonitoredStudent = () => {
  const live = api.isExternalBackendEnabled();
  const [students, setStudents] = useState<Array<{ id: string; name: string }>>([]);
  const [linked, setLinked] = useState<ParentLinkedStudent[]>([]);
  const [demoStudents, setDemoStudents] = useState<Student[]>([]);
  const [selected, setSelected] = useState('');
  const [overview, setOverview] = useState<ParentStudentOverview | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    const load = async () => {
      const saved = localStorage.getItem(PARENT_STUDENT_KEY);
      if (live) {
        const list = await api.getParentStudents();
        if (!active) return;
        setLinked(list);
        setStudents(list.map(st => ({ id: st.student_number, name: st.name })));
        setSelected((list.find(st => st.student_number === saved) ?? list[0])?.student_number ?? '');
        if (!list.length) setLoading(false);
      } else {
        const list = await api.getStudents();
        if (!active) return;
        setDemoStudents(list);
        setStudents(list);
        setSelected((list.find(st => st.id === saved) ?? list[0])?.id ?? '');
        setLoading(false);
      }
    };
    load().catch(() => {
      if (active) { setError('Unable to load linked students.'); setLoading(false); }
    });
    return () => { active = false; };
  }, [live]);

  const child = linked.find(st => st.student_number === selected);
  useEffect(() => {
    if (!child) return;
    let active = true;
    setLoading(true);
    setError('');
    api.getParentStudentOverview(child.id).then(result => {
      if (active) setOverview(result);
    }).catch(() => { if (active) setError('Unable to load attendance for ' + child.name + '.'); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [child]);

  const selectStudent = (id: string) => {
    if (id === selected) return;
    localStorage.setItem(PARENT_STUDENT_KEY, id);
    setOverview(null);
    setLoading(live);
    setError('');
    setSelected(id);
  };

  const current = live
    ? (overview?.student.student_number === selected ? mapOverviewToStudent(overview) : null)
    : demoStudents.find(st => st.id === selected) ?? null;
  return { students, current, overview, selectStudent, selected, loading, error };
};

export const ParentDashboard: React.FC = () => {
  const { students, current, overview, selectStudent, selected, loading, error } = useMonitoredStudent();

  const selector = students.length > 1 ? (
    <PopUpSelect
      ariaLabel="Select linked child"
      value={selected}
      onChange={selectStudent}
      size="sm"
      align="right"
      className="w-full sm:w-60"
      options={students.map((st) => ({
        value: st.id,
        label: st.name,
      }))}
    />
  ) : undefined;

  if (!current) return (
    <AppLayout heading="Parent overview"><Page title="Overview" actions={selector}><Card title={loading ? 'Loading linked students…' : error ? 'Unable to load students' : 'No linked students'}>
      {error && <p role="alert" className="mb-3">{error}</p>}
      {!loading && !students.length && <Button href="/parent/link">Link a student</Button>}
    </Card></Page></AppLayout>
  );

  const threshold = Number(overview?.policy?.min_attendance_percentage ?? 80);
  const belowThreshold = overview ? overview.is_below_threshold : current.attendance_rate < threshold;
  const attendanceUnavailable = overview && (overview.attendance_status === 'empty' || overview.attendance_status === 'unavailable' || overview.overall_attendance_percentage === null);

  return (
    <AppLayout heading={`Monitoring ${current.name}`}>
      <Page
        title="Overview"
        description={`${current.name} (${current.id}) · ${current.programme}`}
        actions={selector}
      >
        {overview?.attendance_status === 'demo' && <Card title="Demo attendance" subtitle="These attendance figures are sample data." children={null} />}
        {attendanceUnavailable && <Card title="Attendance unavailable" subtitle="Attendance records have not been provided yet." children={null} />}
        {!attendanceUnavailable && belowThreshold && (
          <Card
            title={`Below the ${threshold}% examination threshold`}
            actions={
              <Button variant="danger" size="sm" href="/parent/contact">
                Contact tutor
              </Button>
            }
          >
            <p className="t-body text-ink-2">Attendance is {current.attendance_rate}%. Contact the tutor to review exam eligibility.</p>
          </Card>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          {!attendanceUnavailable && <StatCard
            label="Cumulative attendance"
            value={`${current.attendance_rate}%`}
            change={belowThreshold ? `Below ${threshold}%` : 'Good standing'}
            trend={belowThreshold ? 'down' : 'up'}
            hint={`${threshold}% required for final exams`}
            to="/parent/attendance"
           />}

          <StatCard
            label="Leave balance"
            value={overview && !overview.leave_overview?.quota ? '—' : current.leave_balance + ' days'}
            hint="Remaining leave quota"
          />

          {!attendanceUnavailable && <StatCard
            label="Exam eligibility"
            value={belowThreshold ? 'At risk' : 'Cleared'}
            hint={belowThreshold ? 'Requires lecturer consultation' : 'Meets Senate Rule 4.2'}
            to="/parent/attendance"
          />}
        </div>
        <Card title="Pages" padding="p-0">
          <LinkRow
            to="/parent/attendance"
            title="Subject-by-subject attendance register"
            detail={`Inspect ${current.name}'s attendance across each enrolled course`}
            trailing={
              !attendanceUnavailable ? <Badge variant={belowThreshold ? 'danger' : 'success'} className="font-mono">{current.attendance_rate}%</Badge> : undefined
            }
          />
          <LinkRow
            to="/parent/alerts"
            title="Official academic alerts & notices"
            detail="Threshold warnings and leave notifications sent to your account"
            trailing={
              overview && overview.recent_alerts.length > 0 ? (
                <Badge variant="neutral" className="font-mono">{overview.recent_alerts.length}</Badge>
              ) : undefined
            }
          />
          <LinkRow
            to="/parent/contact"
            title="Message a course tutor"
            detail="Send an inquiry directly to your child's module lecturer"
          />
        </Card>

        {overview && (
          <>
            <Card
              title="Weekly class timetable"
              subtitle={`Published schedule for ${current.name}`}
              padding="p-0"
            >
              {overview.weekly_timetable.length === 0 ? (
                <EmptyState
                  title="No timetable slots"
                  message="No published weekly classes are assigned to this student yet."
                />
              ) : (
                <>
                  <div className="md:hidden divide-y divide-line">
                    {overview.weekly_timetable.map((slot) => {
                      const dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                      return (
                        <div key={slot.slot_id} className="p-4 space-y-1.5">
                          <div className="flex items-center justify-between gap-2">
                            <span className="font-medium text-ink">{dayNames[slot.day_of_week] ?? `Day ${slot.day_of_week}`}</span>
                            <Code className="text-[12px] text-ink-2 tabular-nums">
                              {slot.start_time.slice(0, 5)} – {slot.end_time.slice(0, 5)}
                            </Code>
                          </div>
                          <div>
                            <Code className="font-medium text-ink">{slot.course_code}</Code>{' '}
                            <span className="t-callout text-ink-2">{slot.course_name}</span>
                          </div>
                          <div className="flex flex-wrap gap-x-3 gap-y-1 t-caption text-ink-2">
                            <span>
                              <Code className="text-[12px]">{slot.class_code}</Code> ({slot.class_type})
                            </span>
                            <span>
                              Venue: <Code className="text-[12px] text-ink">{slot.venue_code}</Code>
                            </span>
                            <span>{slot.teacher_name || 'TBA'}</span>
                          </div>
                        </div>
                      );
                    })}
                  </div>

                  <div className="hidden md:block overflow-x-auto">
                    <table className="data-table">
                      <thead>
                        <tr>
                          <th>Day & time</th>
                          <th>Module</th>
                          <th>Class</th>
                          <th>Venue</th>
                          <th className="text-right">Tutor</th>
                        </tr>
                      </thead>
                      <tbody>
                        {overview.weekly_timetable.map((slot) => {
                          const dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                          return (
                            <tr key={slot.slot_id}>
                              <td>
                                <div className="font-medium text-ink">{dayNames[slot.day_of_week] ?? `Day ${slot.day_of_week}`}</div>
                                <Code className="text-ink-2 tabular-nums">
                                  {slot.start_time.slice(0, 5)} – {slot.end_time.slice(0, 5)}
                                </Code>
                              </td>
                              <td>
                                <Code className="font-medium text-ink">{slot.course_code}</Code>
                                <div className="t-caption text-ink-2">{slot.course_name}</div>
                              </td>
                              <td className="text-ink-2">
                                <Code className="text-ink-2">{slot.class_code}</Code> ({slot.class_type})
                              </td>
                              <td>
                                <Code className="text-ink">{slot.venue_code}</Code>
                              </td>
                              <td className="text-right text-ink-2">{slot.teacher_name || 'TBA'}</td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </>
              )}
            </Card>

            <Card
              title="Leave applications & quota"
              subtitle={
                overview.leave_overview?.quota
                  ? `${overview.leave_overview.quota.used} of ${overview.leave_overview.quota.annual_limit} days used (${overview.leave_overview.quota.remaining} remaining)`
                  : 'Submitted leave history and quota status'
              }
              padding="p-0"
            >
              {overview.leave_overview?.source === 'unavailable' ? (
                <EmptyState
                  title="Leave overview unavailable"
                  message="Leave records are not available right now."
                />
              ) : (overview.leave_overview?.requests ?? []).length === 0 ? (
                <EmptyState
                  title="No leave applications"
                  message="No leave requests have been submitted for this term."
                />
              ) : (
                <>
                  <div className="md:hidden divide-y divide-line">
                    {overview.leave_overview.requests.map((req, idx) => (
                      <div key={`${req.leave_type}-${req.start_date}-${idx}`} className="p-4 space-y-1.5">
                        <div className="flex items-start justify-between gap-2">
                          <span className="font-medium text-ink">{req.leave_type}</span>
                          <Badge
                            variant={
                              req.status === 'approved'
                                ? 'success'
                                : req.status === 'pending'
                                ? 'warning'
                                : 'danger'
                            }
                            size="sm"
                          >
                            {req.status}
                          </Badge>
                        </div>
                        <div className="font-mono text-[12px] tabular-nums text-ink-2">
                          {req.start_date} – {req.end_date}
                        </div>
                        <p className="t-callout text-ink-2">{req.reason}</p>
                      </div>
                    ))}
                  </div>

                  <div className="hidden md:block overflow-x-auto">
                    <table className="data-table">
                      <thead>
                        <tr>
                          <th>Leave type</th>
                          <th>Dates</th>
                          <th>Reason</th>
                          <th className="text-right">Status</th>
                        </tr>
                      </thead>
                      <tbody>
                        {overview.leave_overview.requests.map((req, idx) => (
                          <tr key={`${req.leave_type}-${req.start_date}-${idx}`}>
                            <td className="font-medium text-ink">{req.leave_type}</td>
                            <td className="font-mono text-[13px] tabular-nums text-ink-2">
                              {req.start_date} – {req.end_date}
                            </td>
                            <td className="t-callout text-ink-2">{req.reason}</td>
                            <td className="text-right">
                              <Badge
                                variant={
                                  req.status === 'approved'
                                    ? 'success'
                                    : req.status === 'pending'
                                    ? 'warning'
                                    : 'danger'
                                }
                                size="sm"
                              >
                                {req.status}
                              </Badge>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </>
              )}
            </Card>
          </>
        )}
      </Page>
    </AppLayout>
  );
};
