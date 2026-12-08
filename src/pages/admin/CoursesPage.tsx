import React, { useState, useEffect } from 'react';
import { Alert, Button, ConfigProvider, Empty, Input, Tag } from 'antd';
import { useNavigate } from 'react-router-dom';
import { PlusOutlined, ReloadOutlined, SearchOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { CourseCard } from '../../components/common/CourseCard';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { useAuth } from '../../context/AuthContext';
import { CURRENT_TERM } from '../../config/academic';
import { api } from '../../services/api';
import type { FacultyCourse } from '../../services/courses';

export const CoursesPage: React.FC = () => {
  const navigate = useNavigate();
  const { user } = useAuth();
  const [query, setQuery] = useState('');
  const [courses, setCourses] = useState<FacultyCourse[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);
  const [sort, setSort] = useState('code');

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
    [course.code, course.name, course.lecturer ?? ''].some((value) => value.toLowerCase().includes(query.trim().toLowerCase())))
    .sort((a, b) => sort === 'students' ? b.total_students - a.total_students || a.code.localeCompare(b.code)
      : sort === 'name' ? a.name.localeCompare(b.name) : a.code.localeCompare(b.code));


  return (
    <AppLayout heading="Courses">
      <ConfigProvider theme={{ token: { fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif' } }}>
      <div className="course-directory">
      <Page title="Courses" width="wide"
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button icon={<ReloadOutlined />} loading={loading} onClick={() => setRefresh((value) => value + 1)}>Refresh</Button>
            <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/admin/courses/new')}>Add course</Button>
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
                <Button onClick={() => setRefresh((value) => value + 1)}>
                  Retry
                </Button>
              }
              className="!rounded-xl"
            />
          ) : courses.length === 0 ? (
            <div className="course-directory-empty"><Empty description={`No courses found for term ${CURRENT_TERM}.`}>
              <Button type="primary" onClick={() => navigate('/admin/courses/new')}>Add course</Button>
            </Empty></div>
          ) : (
            <div className="space-y-6">
              <div className="course-directory-toolbar flex flex-wrap items-center gap-3 p-4">
                <Input size="large" allowClear aria-label="Search courses" placeholder="Search by course, code or lecturer"
                  value={query} onChange={(event) => setQuery(event.target.value)} prefix={<SearchOutlined className="text-ink-3" />}
                  className="!w-full sm:!w-auto sm:flex-1 sm:min-w-[220px]" />
                <PopUpSelect ariaLabel="Sort courses" value={sort} onChange={setSort} className="w-full sm:w-48"
                  options={[{ value: 'code', label: 'Sort by course code' }, { value: 'name', label: 'Sort by name' }, { value: 'students', label: 'Most students' }]} />
                <Tag variant="filled" style={{ margin: 0, padding: '5px 10px', borderRadius: 6, fontSize: 13 }}>Term {CURRENT_TERM}</Tag>
              </div>

              {matchingCourses.length === 0 ? (
                <div className="course-directory-empty"><Empty description="No matching courses. Try another name, code or lecturer.">
                  <Button onClick={() => setQuery('')}>Clear search</Button>
                </Empty></div>
              ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-stretch">
                  {matchingCourses.map((course) => <CourseCard key={course.id} course={course} />)}
                </div>
              )}
            </div>
          )}
        </div>
      </Page>
      </div>
      </ConfigProvider>
    </AppLayout>
  );
};
