import React from 'react';
import { Button, Card, Tag, Typography } from 'antd';
import { ApartmentOutlined, ArrowRightOutlined, TeamOutlined } from '@ant-design/icons';
import { useNavigate } from 'react-router-dom';
import type { Programme } from '../../services/programmes';

export const ProgrammeCard: React.FC<{ programme: Programme }> = ({ programme }) => {
  const navigate = useNavigate();
  const cohortStudents = programme.cohorts.reduce((sum, cohort) => sum + cohort.total_students, 0);
  const groupStudents = programme.academic_levels.reduce(
    (sum, level) => sum + level.academic_groups.reduce((groupSum, group) => groupSum + group.total_students, 0),
    0,
  );
  const students = programme.total_students ?? (programme.cohorts.length > 0 ? cohortStudents : groupStudents);
  const levels = programme.academic_levels.length;
  const groups = programme.total_groups ?? programme.academic_levels.reduce((sum, level) => sum + level.academic_groups.length, 0);
  return (
    <Card hoverable className="course-directory-card h-full" styles={{ body: { padding: 0, height: '100%' } }}>
      <article className="flex flex-col h-full" aria-label={programme.code}>
        <div className="p-5 sm:p-6 flex-1">
          <div className="flex items-center justify-between gap-3 mb-5">
            <div className="flex items-center gap-3 min-w-0">
              <span className="flex items-center justify-center h-10 w-10 rounded-xl bg-brand-tint text-brand shrink-0">
                <ApartmentOutlined style={{ fontSize: 20 }} aria-hidden />
              </span>
              <Tag color="blue" className="font-mono" style={{ margin: 0, padding: '3px 9px', fontSize: 13, fontWeight: 600, borderRadius: 6 }}>
                {programme.code}
              </Tag>
            </div>
            <Tag className="tabular-nums font-mono" style={{ margin: 0 }}>
              {levels > 0 ? `${levels} ${levels === 1 ? 'level' : 'levels'}` : programme.faculty.code}
            </Tag>
          </div>
          <Typography.Title level={4} className="!mt-0 !mb-4 !text-[19px] !leading-snug !font-semibold min-h-[3.3rem] break-words">
            {programme.name}
          </Typography.Title>
          <Typography.Text type="secondary" className="inline-flex items-center gap-2 !text-[14px]">
            <TeamOutlined aria-hidden />
            <span className="tabular-nums">{students.toLocaleString()}</span> {students === 1 ? 'student enrolled' : 'students enrolled'}
          </Typography.Text>
        </div>
        <div className="course-directory-card-footer flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6">
          <Typography.Text type="secondary" className="!text-[13px] tabular-nums">
            {programme.cohorts.length > 0
              ? `${programme.cohorts.length} ${programme.cohorts.length === 1 ? 'intake' : 'intakes'} · ${groups} ${groups === 1 ? 'group' : 'groups'}`
              : `${groups} ${groups === 1 ? 'group' : 'groups'}`}
          </Typography.Text>
          <Button type="primary" icon={<ArrowRightOutlined />} iconPlacement="end" aria-label={`View ${programme.name}`}
            onClick={() => navigate(`/admin/programmes/${encodeURIComponent(programme.code)}`)}>View</Button>
        </div>
      </article>
    </Card>
  );
};
