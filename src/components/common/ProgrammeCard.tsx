import React from 'react';
import { Tag } from 'antd';
import { ApartmentOutlined, ArrowRightOutlined } from '@ant-design/icons';
import { Card } from './Card';
import { Button } from './Button';
import type { Programme } from '../../services/programmes';

export const ProgrammeCard: React.FC<{ programme: Programme }> = ({ programme }) => {
  const students = programme.cohorts.reduce((sum, cohort) => sum + cohort.total_students, 0);
  const groups = programme.academic_levels.reduce(
    (sum, level) => sum + level.academic_groups.length,
    0
  );

  return (
    <Card
      className="h-full flex flex-col transition-[border-color,box-shadow] duration-150 hover:border-[var(--brand,#1677ff)]/45 hover:shadow-[0_4px_12px_rgba(0,0,0,0.06)]"
      padding="flex-1 p-5 sm:p-6"
      footer={
        <div className="flex flex-wrap items-center justify-between gap-2.5">
          <Tag
            variant="filled"
            color="default"
            className="t-caption tabular-nums dark:bg-fill dark:text-ink-2"
            style={{ marginInlineEnd: 0, fontSize: 12 }}
          >
            {programme.cohorts.length} {programme.cohorts.length === 1 ? 'intake' : 'intakes'} ·{' '}
            {groups} {groups === 1 ? 'group' : 'groups'}
          </Tag>
          <Button
            size="sm"
            variant="outline"
            href={`/admin/programmes/${encodeURIComponent(programme.code)}`}
            aria-label={`View ${programme.code}`}
          >
            View
            <ArrowRightOutlined className="text-[12px]" aria-hidden />
          </Button>
        </div>
      }
    >
      <div className="flex items-center gap-2.5 mb-4">
        <span className="h-9 w-9 flex items-center justify-center rounded-[8px] border border-[#91caff]/60 dark:border-[#1677ff]/30 bg-[#e6f4ff] dark:bg-[#1677ff]/15 text-[var(--brand,#1677ff)] shrink-0">
          <ApartmentOutlined className="text-[16px]" aria-hidden />
        </span>
        <Tag
          variant="filled"
          color="blue"
          className="font-mono text-[14px] font-semibold tracking-wide px-2.5 py-0.5"
          style={{ marginInlineEnd: 0, fontSize: 14 }}
        >
          {programme.code}
        </Tag>
      </div>

      <h2 className="text-[19px] sm:text-[20px] font-semibold leading-snug tracking-tight text-ink mb-0 min-h-14 break-words">
        {programme.name}
      </h2>

      <div className="flex items-baseline gap-2 border-t border-line mt-5 pt-4">
        <span className="font-mono tabular-nums text-[32px] font-semibold leading-none tracking-tight text-ink">
          {students}
        </span>
        <span className="t-callout text-ink-3">enrolled students</span>
      </div>
    </Card>
  );
};
