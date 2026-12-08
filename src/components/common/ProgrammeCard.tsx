import React from 'react';
import { Button, Card, Tag, Typography } from 'antd';
import { ApartmentOutlined, ArrowRightOutlined, TeamOutlined } from '@ant-design/icons';
import { useNavigate } from 'react-router-dom';
import type { Programme } from '../../services/programmes';

export const ProgrammeCard: React.FC<{ programme: Programme }> = ({ programme }) => {
  const navigate = useNavigate();
  const students = programme.cohorts.reduce((sum, cohort) => sum + cohort.total_students, 0);
  const groups = programme.academic_levels.reduce((sum, level) => sum + level.academic_groups.length, 0);
  return (
    <Card hoverable className="course-directory-card h-full" styles={{ body: { padding: 0, height: '100%' } }}>
      <article className="flex flex-col h-full" aria-label={programme.code}>
        <div className="p-5 sm:p-6 flex-1">
          <div className="flex items-center gap-3 mb-5">
            <span className="flex items-center justify-center h-10 w-10 rounded-xl bg-brand-tint text-brand"><ApartmentOutlined style={{ fontSize: 20 }} /></span>
            <Tag color="blue" style={{ margin: 0, padding: '3px 9px', fontSize: 13, fontWeight: 600 }}>{programme.code}</Tag>
          </div>
          <Typography.Title level={4} className="!mt-0 !mb-4 !text-[19px] !leading-snug min-h-14">{programme.name}</Typography.Title>
          <Typography.Text type="secondary" className="inline-flex items-center gap-2 !text-[14px]">
            <TeamOutlined />{students.toLocaleString()} students enrolled
          </Typography.Text>
        </div>
        <div className="course-directory-card-footer flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
          <Typography.Text type="secondary" className="!text-[13px]">{programme.cohorts.length} {programme.cohorts.length === 1 ? 'intake' : 'intakes'} · {groups} {groups === 1 ? 'group' : 'groups'}</Typography.Text>
          <Button type="primary" icon={<ArrowRightOutlined />} iconPlacement="end" aria-label={`View ${programme.code}`}
            onClick={() => navigate(`/admin/programmes/${encodeURIComponent(programme.code)}`)}>View</Button>
        </div>
      </article>
    </Card>
  );
};
