import React from 'react';
import { Avatar, Tag } from 'antd';
import { SlidersOutlined, UserOutlined } from '@ant-design/icons';
import { Card } from './Card';
import { Button } from './Button';
import { Badge } from './Badge';
import type { TutorEligibility } from '../../services/tutorEligibility';

interface TutorCardProps {
  tutor: TutorEligibility;
  onEdit: () => void;
}

export const TutorCard: React.FC<TutorCardProps> = ({ tutor, onEdit }) => {
  const initials = tutor.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word[0])
    .join('');
  const courses = tutor.eligible_courses;

  return (
    <Card
      className="h-full flex flex-col transition-[border-color,box-shadow] duration-150 hover:border-[var(--brand,#1677ff)]/45 hover:shadow-[0_4px_12px_rgba(0,0,0,0.06)]"
      padding="flex-1 p-5"
      footer={
        <Button
          variant="outline"
          size="sm"
          className="w-full"
          onClick={onEdit}
          aria-label={`Edit eligibility for ${tutor.name}`}
        >
          <SlidersOutlined className="text-[13px]" aria-hidden />
          Edit eligibility
        </Button>
      }
    >
      <div className="flex items-start gap-3 min-h-20">
        <Avatar
          size={44}
          shape="square"
          icon={
            !initials ? (
              <UserOutlined />
            ) : typeof ResizeObserver === 'undefined' ? (
              <span>{initials}</span>
            ) : undefined
          }
          style={{
            borderRadius: 10,
            backgroundColor: 'var(--brand-tint, #e6f4ff)',
            color: 'var(--brand, #1677ff)',
            border: '1px solid rgba(22, 119, 255, 0.2)',
            fontSize: 15,
            fontWeight: 600,
            flexShrink: 0,
          }}
        >
          {typeof ResizeObserver !== 'undefined' && initials ? initials : undefined}
        </Avatar>
        <div className="min-w-0 pt-0.5">
          <h2 className="text-[16px] font-semibold leading-snug text-ink mb-0 break-words">
            {tutor.name}
          </h2>
          <p className="font-mono text-[12px] text-ink-3 mt-1.5 mb-0 break-words">
            {tutor.tutor_number}
          </p>
        </div>
      </div>

      <div className="border-t border-line pt-4 mt-3">
        <div className="flex items-center justify-between gap-2 mb-3">
          <h3 className="t-caption font-medium text-ink-2 m-0">Eligible courses</h3>
          <Tag
            variant="filled"
            color="blue"
            className="font-mono tabular-nums font-medium"
            style={{ marginInlineEnd: 0, fontSize: 12 }}
          >
            {courses.length}
          </Tag>
        </div>
        {courses.length ? (
          <div className="flex flex-wrap gap-1.5 min-h-6">
            {courses.slice(0, 3).map((course) => (
              <Badge
                key={course.code}
                size="md"
                variant="brand"
                className="font-mono"
                title={course.name}
              >
                {course.code}
              </Badge>
            ))}
            {courses.length > 3 && (
              <Badge
                size="md"
                variant="neutral"
                title={courses
                  .slice(3)
                  .map((course) => `${course.code}: ${course.name}`)
                  .join('; ')}
              >
                +{courses.length - 3} more
              </Badge>
            )}
          </div>
        ) : (
          <p className="t-callout text-ink-3 min-h-6 m-0">No courses assigned yet</p>
        )}
      </div>
    </Card>
  );
};
