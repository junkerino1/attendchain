import React from 'react';
import { Avatar, Tag } from 'antd';
import { ArrowRightOutlined, BookOutlined, UserOutlined } from '@ant-design/icons';
import { Card } from './Card';
import { Button } from './Button';
import type { FacultyCourse } from '../../services/courses';

export const CourseCard: React.FC<{ course: FacultyCourse }> = ({ course }) => {
  const initials = course.lecturer
    ?.trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word[0])
    .join('');

  return (
    <Card
      className="h-full flex flex-col transition-[border-color,box-shadow] duration-150 hover:border-[var(--brand,#1677ff)]/45 hover:shadow-[0_4px_12px_rgba(0,0,0,0.06)]"
      padding="flex-1 p-5 sm:p-6"
      footer={
        <div className="flex flex-wrap items-center justify-between gap-2.5">
          <span className="t-caption text-ink-3">Class attendance</span>
          <Button
            variant="outline"
            size="sm"
            href={`/admin/courses/${encodeURIComponent(course.code)}`}
            aria-label={`View ${course.code}`}
          >
            View
            <ArrowRightOutlined className="text-[12px]" aria-hidden />
          </Button>
        </div>
      }
    >
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-center gap-2.5 min-w-0">
          <span className="h-9 w-9 flex items-center justify-center rounded-[8px] border border-[#91caff]/60 dark:border-[#1677ff]/30 bg-[#e6f4ff] dark:bg-[#1677ff]/15 text-[var(--brand,#1677ff)] shrink-0">
            <BookOutlined className="text-[16px]" aria-hidden />
          </span>
          <Tag
            variant="filled"
            color="blue"
            className="font-mono text-[13px] font-medium tracking-wide truncate"
            style={{ marginInlineEnd: 0, fontSize: 13 }}
          >
            {course.code}
          </Tag>
        </div>
        <div className="text-right shrink-0">
          <div className="font-mono text-[24px] leading-none font-semibold tabular-nums tracking-tight text-ink">
            {course.total_students}
          </div>
          <div className="t-caption text-ink-3 mt-1">
            {course.total_students === 1 ? 'student' : 'students'}
          </div>
        </div>
      </div>

      <h2 className="text-[17px] sm:text-[18px] font-semibold leading-[1.35] tracking-tight text-ink mt-5 mb-0 min-h-[3.25rem] break-words">
        {course.name}
      </h2>

      <div className="mt-5 pt-4 border-t border-line">
        <div className="t-caption text-ink-3 mb-2">Lecturer</div>
        <div className="flex items-center gap-2.5 min-w-0">
          <Avatar
            size={32}
            icon={
              !initials ? (
                <UserOutlined />
              ) : typeof ResizeObserver === 'undefined' ? (
                <span>{initials}</span>
              ) : undefined
            }
            style={{
              backgroundColor: course.lecturer ? 'var(--brand-tint, #e6f4ff)' : 'var(--fill)',
              color: course.lecturer ? 'var(--brand, #1677ff)' : 'var(--ink-3)',
              fontSize: 12,
              fontWeight: 600,
              flexShrink: 0,
            }}
          >
            {typeof ResizeObserver !== 'undefined' && initials ? initials : undefined}
          </Avatar>
          <span
            className={`text-[14px] leading-snug truncate ${
              course.lecturer ? 'font-medium text-ink' : 'text-ink-3'
            }`}
          >
            {course.lecturer ?? 'Not assigned'}
          </span>
        </div>
      </div>
    </Card>
  );
};
