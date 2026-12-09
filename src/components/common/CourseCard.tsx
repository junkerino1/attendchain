import React from 'react';
import { Avatar, Button, Card, Tag, Typography } from 'antd';
import { ArrowRightOutlined, BookOutlined, TeamOutlined, UserOutlined } from '@ant-design/icons';
import { useNavigate } from 'react-router-dom';
import type { FacultyCourse } from '../../services/courses';

const courseTitle = (name: string) => name === name.toUpperCase()
  ? name.toLowerCase().replace(/\b\w/g, (letter) => letter.toUpperCase()) : name;

export const CourseCard: React.FC<{ course: FacultyCourse }> = ({ course }) => {
  const navigate = useNavigate();
  const initials = course.lecturer?.trim().split(/\s+/).slice(0, 2).map((word) => word[0]).join('');
  return (
    <Card hoverable className="course-directory-card h-full" styles={{ body: { padding: 0, height: '100%' } }}>
      <article className="flex flex-col h-full" aria-label={course.code}>
        <div className="p-5 sm:p-6 flex-1">
          <div className="flex items-center gap-3 mb-5 min-w-0">
            <span className="flex items-center justify-center h-10 w-10 rounded-xl bg-brand-tint text-brand shrink-0">
              <BookOutlined style={{ fontSize: 20 }} aria-hidden />
            </span>
            <Tag color="blue" style={{ margin: 0, fontSize: 13, fontWeight: 600, padding: '3px 9px', borderRadius: 6 }}>{course.code}</Tag>
          </div>
          <Typography.Title level={4} className="!mt-0 !mb-4 !text-[19px] !leading-snug !font-semibold min-h-[3.3rem] break-words">
            {courseTitle(course.name)}
          </Typography.Title>
          <Typography.Text type="secondary" className="inline-flex items-center gap-2 !text-[14px]">
            <TeamOutlined aria-hidden />{course.total_students == null ? '—' : `${course.total_students.toLocaleString()} ${course.total_students === 1 ? 'student enrolled' : 'students enrolled'}`}
          </Typography.Text>
        </div>
        <div className="course-directory-card-footer flex flex-wrap items-center justify-between gap-4 px-5 py-4 sm:px-6">
          <div className="flex items-center gap-2.5 min-w-0 flex-1">
            <Avatar size={36} icon={!initials ? <UserOutlined /> : undefined}
              style={{ background: 'var(--surface)', color: 'var(--ink-2)', border: '1px solid var(--line-strong)', flexShrink: 0, fontSize: 12 }}>{initials}</Avatar>
            <div className="min-w-0">
              <Typography.Text type="secondary" className="block !text-[12px] !leading-5">Lecturer</Typography.Text>
              <Typography.Text title={course.lecturer ?? undefined} className="block truncate !text-[13px] !font-medium">{course.lecturer ?? 'Not assigned'}</Typography.Text>
            </div>
          </div>
          <Button type="primary" icon={<ArrowRightOutlined />} iconPlacement="end" aria-label={`View ${course.code}`}
            onClick={() => navigate(`/admin/courses/${encodeURIComponent(course.code)}`)}>View</Button>
        </div>
      </article>
    </Card>
  );
};
