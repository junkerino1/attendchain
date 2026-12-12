import { formatTermCode } from '../../config/academic';
import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Code, EmptyState } from '../../components/common/Primitives';
import { rateTone } from '../../lib/register';
import { api } from '../../services/api';
import { Course } from '../../types';
import { useMonitoredStudent } from './ParentDashboard';

export const ParentAttendancePage: React.FC = () => {
  const { current, overview, loading, error } = useMonitoredStudent();
  const [courses, setCourses] = useState<Course[]>([]);

  useEffect(() => {
    if (!overview && !api.isExternalBackendEnabled()) {
      api.getCourses().then(setCourses);
    }
  }, [overview]);

  if (!current) return <AppLayout heading="Attendance"><Page title="Attendance">
    <Card><p role="status">{loading ? 'Loading attendance…' : error || 'Link a student to view attendance.'}</p></Card>
  </Page></AppLayout>;

  const liveCourses = overview?.course_attendance ?? [];
  const recentSessions = overview?.recent_sessions ?? [];

  return (
    <AppLayout heading={`${current.name} · Attendance`}>
      <Page
        title="Attendance"
        description={`Course attendance breakdown and recent session records for ${current.name} (${current.id}).`}

      >
        <Card padding="p-0">
          {overview ? (
            liveCourses.length === 0 ? (
              <EmptyState
                title={overview.attendance_status === 'unavailable' ? 'Attendance unavailable' : 'No attendance data'}
                message="Course attendance rows will appear once records are available."
              />
            ) : (
              <>
                <div className="md:hidden divide-y divide-line">
                  {liveCourses.map((course) => (
                    <div key={course.course_offering_id} className="p-4 space-y-2.5">
                      <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                          <Code className="font-medium text-ink">{course.course_code}</Code>
                          <div className="t-callout text-ink-2">{course.course_name}</div>
                        </div>
                        <Badge variant={course.attendance_percentage === null ? 'neutral' : rateTone(course.attendance_percentage)} className="font-mono shrink-0">
                          {course.attendance_percentage === null ? 'No applicable data' : `${course.attendance_percentage}%`}
                        </Badge>
                      </div>

                      <div className="flex flex-wrap items-center justify-between gap-2 t-caption text-ink-2 font-mono tabular-nums">
                        <span>Term {formatTermCode(course.academic_term_code)}</span>
                        <span>
                          P:{course.present_count} L:{course.late_count} A:{course.absent_count} E:{course.excused_count} ({course.total_sessions})
                        </span>
                      </div>
                    </div>
                  ))}
                </div>

                <div className="hidden md:block overflow-x-auto">
                  <table className="data-table">
                    <thead>
                      <tr>
                        <th>Module</th>
                        <th>Term</th>
                        <th>Sessions (P / L / A / E)</th>

                        <th className="text-right">Standing</th>
                      </tr>
                    </thead>
                    <tbody>
                      {liveCourses.map((course) => (
                        <tr key={course.course_offering_id}>
                          <td>
                            <Code className="font-medium text-ink">{course.course_code}</Code>
                            <div className="t-callout text-ink-2">{course.course_name}</div>
                          </td>
                          <td>
                            <Code className="text-ink-2 tabular-nums">{formatTermCode(course.academic_term_code)}</Code>
                          </td>
                          <td className="font-mono text-[13px] tabular-nums text-ink-2">
                            {course.present_count} / {course.late_count} / {course.absent_count} /{' '}
                            {course.excused_count} ({course.total_sessions} total)
                          </td>

                          <td className="text-right">
                            <Badge variant={course.attendance_percentage === null ? 'neutral' : rateTone(course.attendance_percentage)} className="font-mono">
                              {course.attendance_percentage === null ? 'No applicable data' : `${course.attendance_percentage}%`}
                            </Badge>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </>
            )
          ) : (
            <>
              <div className="md:hidden divide-y divide-line">
                {courses.map((course, idx) => {
                  const rate =
                    current.attendance_rate < 80
                      ? Math.max(72, Math.round(current.attendance_rate + (idx % 2 === 0 ? -1.5 : 2)))
                      : course.turn_up_rate;
                  return (
                    <div key={course.code} className="p-4 space-y-2.5">
                      <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                          <Code className="font-medium text-ink">{course.code}</Code>
                          <div className="t-callout text-ink-2">{course.name}</div>
                        </div>
                        <Badge variant={rateTone(rate)}>{rate}%</Badge>
                      </div>

                      <div className="t-caption text-ink-2">
                        {course.tutor} · {course.credit_hours} credits
                      </div>
                    </div>
                  );
                })}
              </div>

              <div className="hidden md:block overflow-x-auto">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Module</th>
                      <th>Lecturer</th>
                      <th>Credits</th>

                      <th className="text-right">Standing</th>
                    </tr>
                  </thead>
                  <tbody>
                    {courses.map((course, idx) => {
                      const rate =
                        current.attendance_rate < 80
                          ? Math.max(72, Math.round(current.attendance_rate + (idx % 2 === 0 ? -1.5 : 2)))
                          : course.turn_up_rate;
                      return (
                        <tr key={course.code}>
                          <td>
                            <Code className="font-medium text-ink">{course.code}</Code>
                            <div className="t-callout text-ink-2">{course.name}</div>
                          </td>
                          <td className="text-ink-2">{course.tutor}</td>
                          <td className="tabular-nums text-ink-2">{course.credit_hours}</td>

                          <td className="text-right">
                            <Badge variant={rateTone(rate)}>{rate}%</Badge>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </Card>

        {recentSessions.length > 0 && (
          <Card title="Recent class sessions" subtitle="Verified attendance logs across scheduled classes" padding="p-0">
            <div className="md:hidden divide-y divide-line">
              {recentSessions.map((sess) => {
                const statusVariant =
                  sess.attendance_status === 'present'
                    ? 'success'
                    : sess.attendance_status === 'late' || sess.attendance_status === 'excused'
                    ? 'warning'
                    : 'danger';
                return (
                  <div key={sess.session_id} className="p-4 space-y-1.5">
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <Code className="text-ink">{sess.course_code}</Code>
                        <div className="t-caption text-ink-2">{sess.course_name}</div>
                      </div>
                      <Badge variant={statusVariant} size="sm">
                        {sess.attendance_status}
                      </Badge>
                    </div>
                    <div className="flex flex-wrap gap-x-3 gap-y-1 t-caption text-ink-2">
                      <span className="font-mono tabular-nums">{sess.session_date}</span>
                      <span>
                        <Code className="text-[12px]">{sess.class_code}</Code> ({sess.class_type})
                      </span>
                      <Code className="text-[12px]">{sess.venue_code}</Code>
                    </div>
                  </div>
                );
              })}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Module</th>
                    <th>Class</th>
                    <th>Venue</th>
                    <th className="text-right">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {recentSessions.map((sess) => {
                    const statusVariant =
                      sess.attendance_status === 'present'
                        ? 'success'
                        : sess.attendance_status === 'late' || sess.attendance_status === 'excused'
                        ? 'warning'
                        : 'danger';
                    return (
                      <tr key={sess.session_id}>
                        <td className="font-mono text-[13px] tabular-nums text-ink-2">{sess.session_date}</td>
                        <td>
                          <Code className="text-ink">{sess.course_code}</Code>
                          <div className="t-caption text-ink-2">{sess.course_name}</div>
                        </td>
                        <td className="text-ink-2">
                          <Code className="text-ink-2">{sess.class_code}</Code> ({sess.class_type})
                        </td>
                        <td>
                          <Code className="text-ink-2">{sess.venue_code}</Code>
                        </td>
                        <td className="text-right">
                          <Badge variant={statusVariant} size="sm">
                            {sess.attendance_status}
                          </Badge>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </Card>
        )}
      </Page>
    </AppLayout>
  );
};
