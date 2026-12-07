import React, { useState, useEffect } from 'react';
import { Alert } from 'antd';
import { PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Card } from '../../components/common/Card';
import { EmptyState } from '../../components/common/Primitives';
import { CourseCard } from '../../components/common/CourseCard';
import { TextField } from '../../components/common/Field';
import { useAuth } from '../../context/AuthContext';
import { CURRENT_TERM } from '../../config/academic';
import { api } from '../../services/api';
import type { FacultyCourse } from '../../services/courses';

export const CoursesPage: React.FC = () => {
  const { user } = useAuth();
  const [query, setQuery] = useState('');
  const [courses, setCourses] = useState<FacultyCourse[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setCourses([]);
    api.getFacultyCourses(controller.signal)
      .then((result) => { if (!controller.signal.aborted) setCourses(result); })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err instanceof TypeError ? 'Could not connect to the course service. Please try again.' :
          err instanceof Error ? err.message : 'Could not load courses. Please try again.');
      })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => { controller.abort(); };
  }, [user?.email, user?.faculty, refresh]);

  const matchingCourses = courses.filter((course) =>
    [course.code, course.name, course.lecturer ?? ''].some((value) => value.toLowerCase().includes(query.trim().toLowerCase())));
  const enrolments = courses.reduce((total, course) => total + course.total_students, 0);
  const assignedCourses = courses.filter((course) => course.lecturer !== null).length;


  return (
    <AppLayout heading="Courses">
      <Page title="Courses" width="wide"
        description={`Your course directory for term ${CURRENT_TERM}.`}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" disabled={loading} onClick={() => setRefresh((value) => value + 1)}>
              <ReloadOutlined spin={loading} aria-hidden />
              <span>Refresh</span>
            </Button>
            <Button href="/admin/courses/new" size="sm">
              <PlusOutlined aria-hidden />
              <span>Add course</span>
            </Button>
          </div>
        }>
        <div aria-live="polite" aria-busy={loading}>
          {loading ? (
            <LoadingIndicator label="Loading courses" />
          ) : error ? (
            <Alert
              type="error"
              showIcon
              role="alert"
              title="Could not load courses"
              description={error}
              action={
                <Button variant="outline" size="sm" onClick={() => setRefresh((value) => value + 1)}>
                  Retry
                </Button>
              }
              className="!rounded-xl"
            />
          ) : courses.length === 0 ? (
            <Card padding="p-0">
              <EmptyState
                title="No courses found"
                message={`No courses found for your faculty in term ${CURRENT_TERM}.`}
                action={<Button href="/admin/courses/new" size="sm">Add course</Button>}
              />
            </Card>
          ) : (
            <div className="space-y-6">
              <Card padding="p-0">
                <dl className="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-line">
                  {[
                    { label: 'Courses this term', value: courses.length },
                    { label: 'Course enrolments', value: enrolments },
                    { label: 'Courses with lecturer', value: `${assignedCourses} / ${courses.length}` },
                  ].map((item) => (
                    <div key={item.label} className="px-5 py-4 sm:px-6 sm:py-5">
                      <dt className="t-caption text-ink-3">{item.label}</dt>
                      <dd className="font-mono text-[26px] leading-tight tabular-nums tracking-tight text-ink mt-1.5">{item.value}</dd>
                    </div>
                  ))}
                </dl>
              </Card>

              <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div className="w-full sm:flex-1">
                  <TextField label="Search courses" placeholder="Code, course name or lecturer" value={query}
                    onChange={(event) => setQuery(event.target.value)} type="search"
                    leadingIcon={<SearchOutlined />} />
                </div>
                <p className="t-caption text-ink-3 pb-2 shrink-0" role="status">
                  {query.trim() ? `${matchingCourses.length} of ${courses.length} courses` : `${courses.length} courses`}
                </p>
              </div>

              {matchingCourses.length === 0 ? (
                <Card padding="p-0">
                  <EmptyState
                    title="No matching courses"
                    message="Try another course code, name or lecturer."
                    action={<Button variant="ghost" size="sm" onClick={() => setQuery('')}>Clear search</Button>}
                  />
                </Card>
              ) : (
                <div className="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-5 items-stretch">
                  {matchingCourses.map((course) => <CourseCard key={course.id} course={course} />)}
                </div>
              )}
            </div>
          )}
        </div>
      </Page>
    </AppLayout>
  );
};
