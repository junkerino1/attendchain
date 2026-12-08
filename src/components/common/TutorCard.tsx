import React from 'react';
import { Avatar, Button, Card, Tag, Tooltip, Typography } from 'antd';
import { SlidersOutlined } from '@ant-design/icons';
import type { TutorEligibility } from '../../services/tutorEligibility';

export const TutorCard: React.FC<{ tutor: TutorEligibility; onEdit: () => void }> = ({ tutor, onEdit }) => {
  const initials = tutor.name.trim().split(/\s+/).slice(0, 2).map((word) => word[0]).join('');
  const courses = tutor.eligible_courses;
  return (
    <Card hoverable className="course-directory-card h-full" styles={{ body: { padding: 0, height: '100%' } }}>
      <article className="flex flex-col h-full">
        <div className="p-5 sm:p-6 flex-1">
          <div className="flex items-start gap-3 mb-5">
            <Avatar size={44} style={{ background: 'var(--brand-tint)', color: 'var(--brand)', flexShrink: 0, fontWeight: 600 }}>{initials}</Avatar>
            <div className="min-w-0"><Typography.Title level={5} className="!mt-0 !mb-1 !text-[16px] !leading-snug break-words">{tutor.name}</Typography.Title>
              <Typography.Text type="secondary" className="!text-[13px] break-words">{tutor.tutor_number}</Typography.Text></div>
          </div>
          <Typography.Text type="secondary" className="block !text-[13px] mb-3">Eligible courses</Typography.Text>
          <div className="flex flex-wrap gap-2 min-h-7">
            {courses.slice(0, 3).map((course) => <Tooltip key={course.code} title={course.name}><Tag color="blue" style={{ margin: 0 }}>{course.code}</Tag></Tooltip>)}
            {courses.length > 3 && <Tooltip title={courses.slice(3).map((course) => course.code).join(', ')}><Tag style={{ margin: 0 }}>+{courses.length - 3} more</Tag></Tooltip>}
            {!courses.length && <Typography.Text type="secondary">No courses assigned yet</Typography.Text>}
          </div>
        </div>
        <div className="course-directory-card-footer flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6">
          <Typography.Text type="secondary" className="!text-[13px]">{courses.length} {courses.length === 1 ? 'course' : 'courses'}</Typography.Text>
          <Button type="primary" icon={<SlidersOutlined />} onClick={onEdit} aria-label={`Edit eligibility for ${tutor.name}`}>Edit eligibility</Button>
        </div>
      </article>
    </Card>
  );
};
