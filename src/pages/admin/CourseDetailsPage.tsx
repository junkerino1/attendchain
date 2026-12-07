import React, { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { RefreshCw } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { Badge } from '../../components/common/Badge';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { useAuth } from '../../context/AuthContext';
import { CURRENT_TERM } from '../../config/academic';
import { api } from '../../services/api';
import type { CourseStaff, CourseTutorAssignments } from '../../services/courseAssignments';
import { demoClassAttendanceRate } from '../../data/demoCourseAttendance';
import { rateTone } from '../../lib/register';

const uniqueStaff = (people: CourseStaff[]) => [...new Map(people.map((person) => [person.tutor_number, person])).values()];

const StaffList: React.FC<{ people: CourseStaff[]; empty: string }> = ({ people, empty }) => people.length ? (
  <ul className="space-y-3">
    {people.map((person) => (
      <li key={person.tutor_number}>
        <div className="t-body font-medium text-ink">{person.name}</div>
        <div className="font-mono text-[12px] text-ink-3 mt-1">{person.tutor_number}</div>
      </li>
    ))}
  </ul>
) : <p className="t-callout text-ink-3">{empty}</p>;

export const CourseDetailsPage: React.FC = () => {
  const { courseCode = '' } = useParams<{ courseCode: string }>();
  const { user } = useAuth();
  const [data, setData] = useState<CourseTutorAssignments | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setData(null);
    api.getCourseTutorAssignments(courseCode, controller.signal)
      .then((result) => { if (!controller.signal.aborted) setData(result); })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err instanceof TypeError ? 'Could not connect to the course service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load course assignments. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [courseCode, user?.email, refresh]);

  const lecturers = uniqueStaff(data?.offerings.flatMap((offering) => offering.lecturers) ?? []);
  const tutors = uniqueStaff(data?.offerings.flatMap((offering) => offering.tutors) ?? []);
  const classes = data?.offerings.flatMap((offering) => offering.classes.map((item) => ({
    ...item, offering_code: offering.offering_code,
    rate: demoClassAttendanceRate(data.term, item.class_code),
  }))) ?? [];

  return (
    <AppLayout heading="Course attendance">
      <Page title={data?.course.code ?? courseCode} description={`${data?.course.name ?? 'Course attendance'} · Term ${data?.term ?? CURRENT_TERM}`}
        back={{ to: '/admin/courses', label: 'Courses' }} width="wide"
        actions={<Button variant="outline" size="sm" disabled={loading} onClick={() => setRefresh((value) => value + 1)}>
          <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} aria-hidden />Refresh
        </Button>}>
        <div aria-live="polite" aria-busy={loading}>
          {loading ? <LoadingIndicator label="Loading course assignments" /> : error ? (
            <Card><p role="alert" className="t-body text-ink-2">{error}</p></Card>
          ) : data && (
            <div className="space-y-6">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Card title="Lecturer"><StaffList people={lecturers} empty="No lecturer assigned." /></Card>
                <Card title="Tutor"><StaffList people={tutors} empty="No tutor assigned." /></Card>
              </div>

              <Card title="Class attendance" subtitle={`Classes offered in term ${data.term}. Attendance figures are demo data.`}
                actions={<Badge>Demo attendance</Badge>} padding="p-0">
                {classes.length === 0 ? (
                  <p className="p-5 t-body text-ink-2">No classes found for this course in this term.</p>
                ) : (
                  <>
                    <div className="md:hidden divide-y divide-line">
                      {classes.map((item) => (
                        <div key={`${item.offering_code}-${item.class_id}`} className="p-4 space-y-2.5">
                          <div className="flex items-start justify-between gap-3">
                            <div>
                              <div className="font-mono text-[13px] font-medium text-ink">{item.class_code}</div>
                              <div className="t-caption text-ink-3 capitalize">{item.class_type}</div>
                            </div>
                            <Badge variant={rateTone(item.rate)}>{item.rate.toFixed(1)}%</Badge>
                          </div>

                          <div className="t-caption text-ink-2">Tutor: {item.tutor_name ?? 'Not assigned'}</div>
                          {item.academic_groups.length > 0 && (
                            <div className="flex flex-wrap gap-1.5">
                              {item.academic_groups.map((group) => <Badge key={group} size="sm" className="font-mono">{group}</Badge>)}
                            </div>
                          )}
                        </div>
                      ))}
                    </div>

                    <div className="hidden md:block overflow-x-auto">
                    <table className="data-table min-w-[800px]">
                      <thead><tr><th>Class</th><th>Academic groups</th><th>Tutor</th><th>Attendance rate</th></tr></thead>
                      <tbody>
                        {classes.map((item) => (
                          <tr key={`${item.offering_code}-${item.class_id}`}>
                            <td>
                              <div className="font-mono text-[13px] font-medium text-ink">{item.class_code}</div>
                              <div className="t-caption text-ink-3 mt-1 capitalize">{item.class_type}</div>
                            </td>
                            <td><div className="flex flex-wrap gap-1.5 max-w-56">
                              {item.academic_groups.length ? item.academic_groups.map((group) => <Badge key={group} size="sm" className="font-mono">{group}</Badge>) : <span className="text-ink-3">No groups assigned</span>}
                            </div></td>
                            <td className="text-ink-2">{item.tutor_name ?? 'Not assigned'}</td>
                            <td>
                              <Badge variant={rateTone(item.rate)}>{item.rate.toFixed(1)}%</Badge>

                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  </>
                )}
              </Card>
            </div>
          )}
        </div>
      </Page>
    </AppLayout>
  );
};
