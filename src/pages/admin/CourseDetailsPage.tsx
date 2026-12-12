import React, { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Avatar, Button, Card, Progress, Table, Tag, Tooltip, Typography } from 'antd';
import type { TableColumnsType } from 'antd';
import { ReloadOutlined, TeamOutlined, UserOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { CourseStaffModal } from '../../components/common/CourseStaffModal';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import type { AttendanceRecordStaff } from '../../services/attendance';
import type { CourseStaff, CourseTutorAssignments, CourseOfferingAssignments, CourseClass } from '../../services/courseAssignments';
import {
  fetchAllAttendanceRecords,
  summarizeClassAttendance,
  type ClassAttendanceSummary,
} from '../../services/courseAttendance';

const courseTitle = (name: string) =>
  name === name.toUpperCase()
    ? name.toLowerCase().replace(/\b\w/g, (letter) => letter.toUpperCase())
    : name;

const StaffList: React.FC<{ people: CourseStaff[]; emptyLabel: string }> = ({ people, emptyLabel }) =>
  people.length ? (
    <ul className="space-y-4">
      {people.map((person) => (
        <li key={person.tutor_number} className="flex items-center gap-3 min-w-0">
          <Avatar
            size={40}
            icon={<UserOutlined />}
            style={{ background: 'var(--brand-tint)', color: 'var(--brand)', flexShrink: 0 }}
          />
          <div className="min-w-0">
            <Typography.Text className="block !text-[14px] !font-medium break-words">{person.name}</Typography.Text>
            <Typography.Text type="secondary" className="block !text-[12px] mt-0.5 font-mono">
              {person.tutor_number}
            </Typography.Text>
          </div>
        </li>
      ))}
    </ul>
  ) : (
    <Typography.Text type="secondary" aria-label={emptyLabel}>
      —
    </Typography.Text>
  );

type ClassRow = CourseClass & { key: string; offering_code: string; attendanceStats: ClassAttendanceSummary };
const groupTags = (groups: string[]) =>
  groups.length ? (
    <div className="flex flex-wrap gap-1.5">
      {groups.map((group) => (
        <Tag key={group} style={{ margin: 0 }}>
          {group}
        </Tag>
      ))}
    </div>
  ) : (
    <Typography.Text type="secondary">—</Typography.Text>
  );

const attendance = (stats: ClassAttendanceSummary) => {
  if (stats.rate === null) {
    return <Typography.Text type="secondary">—</Typography.Text>;
  }
  const rounded = Number(stats.rate.toFixed(1));
  const detailParts = [
    `${stats.present} present`,
    `${stats.late} late`,
    `${stats.excused} excused`,
    `${stats.absent} absent`,
  ];
  if (stats.pending > 0) {
    detailParts.push(`${stats.pending} pending verification`);
  }
  return (
    <Tooltip title={detailParts.join(' · ')}>
      <div className="min-w-28 max-w-40">
        <div className="flex items-baseline justify-between gap-2">
          <Typography.Text className="!font-semibold !text-[14px] font-mono tabular-nums">
            {stats.rate.toFixed(1)}%
          </Typography.Text>
          <Typography.Text type="secondary" className="!text-[12px] font-mono tabular-nums">
            {stats.attended}/{stats.total}
          </Typography.Text>
        </div>
        <Progress
          percent={rounded}
          showInfo={false}
          size="small"
          strokeColor={stats.rate < 80 ? 'var(--attention)' : 'var(--present)'}
        />
      </div>
    </Tooltip>
  );
};

const columns: TableColumnsType<ClassRow> = [
  {
    title: 'Class',
    dataIndex: 'class_code',
    width: '28%',
    render: (code, row) => (
      <div>
        <Typography.Text className="block !font-medium break-words">{code}</Typography.Text>
        <Tag className="!mt-1.5 capitalize" color="blue">
          {row.class_type}
        </Tag>
      </div>
    ),
  },
  { title: 'Academic groups', dataIndex: 'academic_groups', width: '25%', render: groupTags },
  {
    title: 'Tutor',
    dataIndex: 'tutor_name',
    width: '27%',
    render: (name) => name ?? <Typography.Text type="secondary">—</Typography.Text>,
  },
  { title: 'Attendance', dataIndex: 'attendanceStats', width: '20%', render: attendance },
];

export const CourseDetailsPage: React.FC = () => {
  const { courseCode = '' } = useParams<{ courseCode: string }>();
  const { user } = useAuth();
  const { showToast } = useToast();
  const [data, setData] = useState<CourseTutorAssignments | null>(null);
  const [records, setRecords] = useState<AttendanceRecordStaff[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [attendanceError, setAttendanceError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);
  const [editing, setEditing] = useState<CourseOfferingAssignments | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    setAttendanceError(null);
    setData(null);
    setRecords([]);
    setEditing(null);

    Promise.allSettled([
      api.getCourseTutorAssignments(courseCode, controller.signal),
      fetchAllAttendanceRecords((filters, signal) => api.attendance.records(filters, signal), controller.signal),
    ])
      .then(([assignmentsResult, recordsResult]) => {
        if (controller.signal.aborted) return;

        if (assignmentsResult.status === 'fulfilled') {
          setData(assignmentsResult.value);
        } else {
          const err = assignmentsResult.reason;
          setError(err instanceof Error ? err.message : 'Could not load course assignments.');
        }

        if (recordsResult.status === 'fulfilled') {
          setRecords(recordsResult.value);
        } else {
          const err = recordsResult.reason;
          setAttendanceError(err instanceof Error ? err.message : 'Could not load class attendance records.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    return () => controller.abort();
  }, [courseCode, user?.email, refresh]);

  const resolvedCourseCode = data?.course.code ?? courseCode;
  const offerings = data?.offerings ?? [];
  const classes: ClassRow[] = offerings.flatMap((offering) =>
    offering.classes.map((item) => ({
      ...item,
      key: `${offering.offering_code}-${item.class_id}`,
      offering_code: offering.offering_code,
      attendanceStats: summarizeClassAttendance(records, resolvedCourseCode, item),
    })),
  );
  const totalAttendanceRecords = classes.reduce((sum, item) => sum + item.attendanceStats.total, 0);

  const pageTitle = data
    ? `${data.course.code} ${courseTitle(data.course.name)}${data.term ? ` (Term ${data.term})` : ''}`
    : courseCode;

  return (
    <AppLayout
      heading="Courses"
      breadcrumbs={[
        { label: 'Courses', to: '/admin/courses' },
        { label: data?.course.code ?? courseCode },
      ]}
    >
      <AcademicSurface>
        <Page
          title={pageTitle}
          back={{ to: '/admin/courses', label: 'Courses' }}
          width="wide"
          actions={
            <Button icon={<ReloadOutlined />} loading={loading} onClick={() => setRefresh((value) => value + 1)}>
              Refresh
            </Button>
          }
        >
          <div aria-live="polite" aria-busy={loading}>
            {loading ? (
              <LoadingIndicator label="Loading course assignments" />
            ) : (
              <div className="space-y-5">
                {error && (
                  <Alert
                    type="error"
                    showIcon
                    title="Could not load course"
                    description={error}
                    action={<Button loading={loading} onClick={() => setRefresh((value) => value + 1)}>Retry</Button>}
                  />
                )}

                {offerings.length > 0 ? (
                  offerings.map((offering) => (
                    <Card
                      key={offering.offering_code}
                      className="course-directory-card academic-staff-card"
                      title={
                        <div className="flex items-center gap-2">
                          <TeamOutlined className="text-brand" />
                          <span>Teaching staff</span>
                        </div>
                      }
                      extra={
                        <Tooltip
                          title={
                            !offering.classes.length
                              ? 'Create classes for this offering before assigning staff.'
                              : undefined
                          }
                        >
                          <span>
                            <Button
                              type="primary"
                              onClick={() => setEditing(offering)}
                              disabled={!offering.classes.length}
                            >
                              Assign staff
                            </Button>
                          </span>
                        </Tooltip>
                      }
                    >
                      {offerings.length > 1 && (
                        <Typography.Text type="secondary" className="block mb-5 font-mono">
                          {offering.offering_code}
                        </Typography.Text>
                      )}
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <section>
                          <Typography.Text type="secondary" className="block !text-[13px] mb-3">
                            Lecturer
                          </Typography.Text>
                          <StaffList people={offering.lecturers} emptyLabel="No lecturer assigned" />
                        </section>
                        <section className="border-t md:border-t-0 md:border-l border-line pt-5 md:pt-0 md:pl-6">
                          <Typography.Text type="secondary" className="block !text-[13px] mb-3">
                            Tutors
                          </Typography.Text>
                          <StaffList people={offering.tutors} emptyLabel="No tutors assigned" />
                        </section>
                      </div>
                    </Card>
                  ))
                ) : (
                  <Card
                    className="course-directory-card academic-staff-card"
                    title={
                      <div className="flex items-center gap-2">
                        <TeamOutlined className="text-brand" />
                        <span>Teaching staff</span>
                      </div>
                    }
                    extra={
                      <Tooltip title="No course offering is prepared for this term yet.">
                        <span>
                          <Button type="primary" disabled>
                            Assign staff
                          </Button>
                        </span>
                      </Tooltip>
                    }
                  >
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                      <section>
                        <Typography.Text type="secondary" className="block !text-[13px] mb-3">
                          Lecturer
                        </Typography.Text>
                        <StaffList people={[]} emptyLabel="No lecturer assigned" />
                      </section>
                      <section className="border-t md:border-t-0 md:border-l border-line pt-5 md:pt-0 md:pl-6">
                        <Typography.Text type="secondary" className="block !text-[13px] mb-3">
                          Tutors
                        </Typography.Text>
                        <StaffList people={[]} emptyLabel="No tutors assigned" />
                      </section>
                    </div>
                  </Card>
                )}

                <Card
                  className="course-directory-card"
                  title="Class attendance"
                  extra={
                    totalAttendanceRecords > 0 ? (
                      <Typography.Text type="secondary" className="!text-[13px] font-mono tabular-nums">
                        {totalAttendanceRecords} {totalAttendanceRecords === 1 ? 'record' : 'records'}
                      </Typography.Text>
                    ) : undefined
                  }
                  styles={{ body: { padding: 0 } }}
                >
                  {attendanceError && (
                    <div className="p-4 border-b border-line">
                      <Alert
                        type="warning"
                        showIcon
                        title="Could not load class attendance"
                        description={attendanceError}
                      />
                    </div>
                  )}
                  <div className="hidden md:block">
                    <Table<ClassRow>
                      columns={columns}
                      dataSource={classes}
                      tableLayout="fixed"
                      locale={{ emptyText: <Typography.Text type="secondary">—</Typography.Text> }}
                      pagination={classes.length > 10 ? { pageSize: 10, showSizeChanger: false, hideOnSinglePage: true } : false}
                    />
                  </div>
                  <div className="md:hidden divide-y divide-line">
                    {classes.length ? (
                      classes.map((item) => (
                        <div key={item.key} className="p-5 space-y-3">
                          <div className="flex justify-between gap-3">
                            <div className="min-w-0">
                              <Typography.Text className="block !font-medium break-words">
                                {item.class_code}
                              </Typography.Text>
                              <Tag color="blue" className="capitalize !mt-1">
                                {item.class_type}
                              </Tag>
                            </div>
                            {attendance(item.attendanceStats)}
                          </div>
                          {groupTags(item.academic_groups)}
                          <Typography.Text type="secondary" className="block">
                            Tutor: {item.tutor_name ?? '—'}
                          </Typography.Text>
                        </div>
                      ))
                    ) : (
                      <div className="p-5">
                        <Typography.Text type="secondary">—</Typography.Text>
                      </div>
                    )}
                  </div>
                </Card>
              </div>
            )}
          </div>
        </Page>
        {editing && (
          <CourseStaffModal
            key={`${courseCode}-${editing.offering_code}`}
            code={courseCode}
            offering={editing}
            onClose={() => setEditing(null)}
            onSaved={() => {
              setEditing(null);
              showToast('Staff assignments saved.', 'success');
              setRefresh((value) => value + 1);
            }}
          />
        )}
      </AcademicSurface>
    </AppLayout>
  );
};
