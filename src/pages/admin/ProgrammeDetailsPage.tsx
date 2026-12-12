import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Alert, Button, Card, Empty, Popover, Tag, Typography } from 'antd';
import { ArrowRightOutlined, BookOutlined, DownOutlined, ReloadOutlined, TeamOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { api } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import type { Programme, ProgrammeLevel } from '../../services/programmes';

const courseTitle = (value: string) =>
  value === value.toUpperCase()
    ? value.toLowerCase().replace(/\b[a-z]/g, (letter) => letter.toUpperCase())
    : value;

const levelStudentsCount = (level: ProgrammeLevel) =>
  level.academic_groups.reduce((sum, group) => sum + group.total_students, 0);

export const ProgrammeDetailsPage: React.FC = () => {
  const { programmeCode = '' } = useParams();
  const { user } = useAuth();
  const navigate = useNavigate();
  const [programme, setProgramme] = useState<Programme | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  const [openLevelId, setOpenLevelId] = useState<number | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');
    setProgramme(null);
    setOpenLevelId(null);
    api.getProgramme(programmeCode, controller.signal)
      .then((selected) => {
        if (controller.signal.aborted) return;
        setProgramme(selected);
      })
      .catch((value) => {
        if (!controller.signal.aborted) {
          setError(value instanceof Error ? value.message : 'Could not load this programme.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [programmeCode, user?.email, user?.faculty, retry]);

  const sortedLevels = programme
    ? [...programme.academic_levels].sort((a, b) => a.year - b.year || a.semester - b.semester)
    : [];

  return (
    <AppLayout
      heading="Programme"
      breadcrumbs={[
        { label: 'Programme', to: '/admin/programmes' },
        { label: programme?.code ?? programmeCode },
      ]}
    >
      <AcademicSurface>
        <Page
          title={programme?.name ?? programmeCode}
          titleExtra={programme && <Tag color="blue" className="font-mono">{programme.code}</Tag>}
          width="wide"
          back={{ to: '/admin/programmes', label: 'Programmes' }}
          actions={
            <Button icon={<ReloadOutlined />} loading={loading} onClick={() => setRetry((value) => value + 1)}>
              Refresh
            </Button>
          }
        >
          <div aria-live="polite" aria-busy={loading}>
            {loading ? (
              <LoadingIndicator label="Loading academic levels" />
            ) : error ? (
              <Alert
                type="error"
                showIcon
                role="alert"
                title="Could not load programme"
                description={error}
                action={<Button loading={loading} onClick={() => setRetry((value) => value + 1)}>Retry</Button>}
                className="!rounded-xl"
              />
            ) : programme && (
              sortedLevels.length ? (
                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-stretch" aria-label="Academic levels">
                  {sortedLevels.map((level) => {
                    const isOpen = openLevelId === level.id;
                    const students = levelStudentsCount(level);
                    const groups = level.academic_groups.length;
                    const courses = level.courses;
                    const panelId = `level-courses-${level.id}`;

                    const coursesOverlay = (
                      <div
                        id={panelId}
                        role="region"
                        aria-label={`Included courses for ${level.academic_level}`}
                        className="w-80 sm:w-96 max-w-[calc(100vw-24px)]"
                      >
                        <div className="px-3.5 py-2.5 border-b border-line bg-surface-2 flex items-center justify-between gap-2">
                          <Typography.Text strong className="!text-[13px] font-mono">
                            {level.academic_level} · Courses
                          </Typography.Text>
                          <Tag style={{ margin: 0 }} className="tabular-nums">
                            {courses.length}
                          </Tag>
                        </div>
                        <div className="max-h-72 overflow-y-auto">
                          {courses.length ? (
                            <ul className="divide-y divide-line m-0 p-0 list-none">
                              {courses.map((course) => (
                                <li key={course.code}>
                                  <Link
                                    to={`/admin/courses/${encodeURIComponent(course.code)}`}
                                    onClick={() => setOpenLevelId(null)}
                                    className="flex items-start justify-between gap-2.5 px-3.5 py-2.5 hover:bg-fill transition-colors no-underline"
                                  >
                                    <div className="min-w-0 flex-1">
                                      <div className="flex flex-wrap items-center gap-1.5">
                                        <Tag color="blue" className="font-mono" style={{ margin: 0 }}>
                                          {course.code}
                                        </Tag>
                                        {course.requirement_type && (
                                          <Tag className="capitalize" style={{ margin: 0 }}>
                                            {course.requirement_type}
                                          </Tag>
                                        )}
                                      </div>
                                      <Typography.Text className="block !text-[13px] !font-medium text-ink mt-1 leading-snug">
                                        {courseTitle(course.name)}
                                      </Typography.Text>
                                    </div>
                                  </Link>
                                </li>
                              ))}
                            </ul>
                          ) : (
                            <p className="px-3.5 py-3 text-[13px] text-ink-3 m-0">
                              No courses assigned to this academic level.
                            </p>
                          )}
                        </div>
                      </div>
                    );

                    return (
                      <Card
                        key={level.id}
                        className="course-directory-card h-full"
                        styles={{ body: { padding: 0, height: '100%' } }}
                      >
                        <article className="flex flex-col h-full" aria-label={level.academic_level}>
                          <div className="p-5 sm:p-6 space-y-4 flex-1">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <Typography.Title level={4} className="!m-0 !text-[18px] !font-semibold font-mono">
                                {level.academic_level}
                              </Typography.Title>
                              <div className="flex items-center gap-1.5">
                                <Tag style={{ margin: 0 }}>Year {level.year}</Tag>
                                <Tag style={{ margin: 0 }}>Semester {level.semester}</Tag>
                              </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-ink-2 tabular-nums">
                              <span className="inline-flex items-center gap-1.5">
                                <BookOutlined className="text-ink-3" aria-hidden />
                                {courses.length} {courses.length === 1 ? 'course' : 'courses'}
                              </span>
                              <span className="inline-flex items-center gap-1.5">
                                <TeamOutlined className="text-ink-3" aria-hidden />
                                {students.toLocaleString()} {students === 1 ? 'student' : 'students'}
                              </span>
                            </div>

                            <Popover
                              trigger="click"
                              placement="bottomLeft"
                              arrow={false}
                              open={isOpen}
                              onOpenChange={(next) => setOpenLevelId(next ? level.id : null)}
                              content={coursesOverlay}
                              styles={{ container: { padding: 0, overflow: 'hidden' } }}
                            >
                              <button
                                type="button"
                                aria-expanded={isOpen}
                                aria-controls={panelId}
                                className={`w-full flex items-center justify-between gap-2 rounded-lg border px-3.5 py-2.5 text-left text-[13px] font-medium text-ink transition-colors cursor-pointer ${
                                  isOpen
                                    ? 'border-brand bg-brand-tint/40'
                                    : 'border-line-strong bg-surface-2 hover:border-brand'
                                }`}
                              >
                                <span className="inline-flex items-center gap-2 min-w-0">
                                  <BookOutlined className="text-brand shrink-0" aria-hidden />
                                  <span className="truncate">
                                    Included courses ({courses.length})
                                  </span>
                                </span>
                                <DownOutlined
                                  className={`text-[12px] text-ink-3 shrink-0 transition-transform duration-200 ${isOpen ? 'rotate-180' : ''}`}
                                  aria-hidden
                                />
                              </button>
                            </Popover>
                          </div>

                          <div className="course-directory-card-footer flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                            <Typography.Text type="secondary" className="!text-[13px] tabular-nums">
                              {groups} {groups === 1 ? 'group' : 'groups'}
                            </Typography.Text>
                            <Button
                              type="primary"
                              icon={<ArrowRightOutlined />}
                              iconPlacement="end"
                              aria-label={`View groups for ${level.academic_level}`}
                              onClick={() =>
                                navigate(
                                  `/admin/programmes/${encodeURIComponent(programme.code)}/levels/${encodeURIComponent(level.academic_level)}`,
                                )
                              }
                            >
                              View
                            </Button>
                          </div>
                        </article>
                      </Card>
                    );
                  })}
                </div>
              ) : (
                <div className="course-directory-empty">
                  <Empty description="No academic levels are available for this programme." />
                </div>
              )
            )}
          </div>
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};
