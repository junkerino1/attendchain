import React, { useEffect, useState } from 'react';
import { Alert, Skeleton, Spin } from 'antd';
import { ArrowRightOutlined, CheckSquareOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { RegisterStrip, RegisterLegend } from '../../components/common/RegisterStrip';
import { Code, LinkRow } from '../../components/common/Primitives';
import { marksFromRate, rateTone } from '../../lib/register';
import { api } from '../../services/api';
import { Course, AnalyticsSummary } from '../../types';

export const AdminDashboard: React.FC = () => {
  const [courses, setCourses] = useState<Course[]>([]);
  const [analytics, setAnalytics] = useState<AnalyticsSummary | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    setLoading(true);
    Promise.all([api.isExternalBackendEnabled() ? Promise.resolve([]) : api.getCourses(), api.getAnalytics()])
      .then(([c, a]) => {
        if (!active) return;
        setCourses(c);
        setAnalytics(a);
      })
      .catch(() => {
        // Keep safe fallback state on unexpected failure
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, []);

  const hasAttendance = analytics?.source === 'backend' || analytics?.source === 'demo';
  const overallRate = analytics?.overall_turn_up_rate ?? 0;

  return (
    <AppLayout heading="Faculty Registry">
      <Page
        title="Overview"
        description="Semester 1 attendance posture across FOCS undergraduate programmes."
        actions={
          <Button variant="secondary" size="sm" href="/admin/approvals">
            <CheckSquareOutlined aria-hidden />
            <span>Review approvals</span>
          </Button>
        }
      >
        {!loading && analytics?.source === 'demo' && (
          <Alert
            type="info"
            showIcon
            title="Demo analytics"
            description="These attendance figures are sample data."
            className="!rounded-xl"
          />
        )}
        {!loading && analytics && !hasAttendance && (
          <Alert
            type={analytics.source === 'empty' ? 'warning' : 'error'}
            showIcon
            title={analytics.source === 'empty' ? 'No attendance data' : 'Analytics unavailable'}
            description="Attendance results will appear when records are available."
            className="!rounded-xl"
          />
        )}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard
            label="Turn-up rate"
            value={hasAttendance ? `${overallRate}%` : '—'}
            loading={loading}
            to="/admin/attendance/classes"
          >
            {!loading && analytics?.source === 'demo' && <RegisterStrip marks={marksFromRate(overallRate, 'focs-overall', 14, 11)} size="sm" />}
          </StatCard>

          <StatCard
            label="Students monitored"
            value={hasAttendance && analytics ? analytics.total_students_monitored.toLocaleString() : '—'}
            loading={loading}
            to="/admin/attendance"
          />

          <StatCard
            label={'Below ' + (analytics?.active_policy?.min_attendance_percentage ?? 80) + '% threshold'}
            value={hasAttendance && analytics ? analytics.barred_risk_students : '—'}
            loading={loading}
            change={hasAttendance && analytics ? 'Needs review' : undefined}
            trend="down"
            hint="Senate Rule 4.2 exam debarment risk"
            to="/admin/risk"
          />
        </div>

        {!api.isExternalBackendEnabled() && (
          <Card
            title="Active course attendance"
            subtitle="14-week session register by module (11 weeks held)"
            padding="p-0"
            actions={<div className="hidden sm:block"><RegisterLegend /></div>}
            footer={
              <div className="flex flex-wrap items-center justify-between gap-2 t-callout">
                <span className="text-ink-2">{courses.length} active modules this semester</span>
                <Button variant="ghost" size="sm" href="/admin/courses">
                  <span>All courses</span>
                  <ArrowRightOutlined className="text-[12px]" aria-hidden />
                </Button>
              </div>
            }
          >
            <div className="sm:hidden px-5 py-2.5 border-t border-b border-line bg-surface-2/60">
              <RegisterLegend />
            </div>
            {loading && courses.length === 0 ? (
              <div className="p-5">
                <Skeleton active paragraph={{ rows: 4 }} />
              </div>
            ) : (
            <Spin spinning={loading} description="Refreshing course attendance…">
            <div className="overflow-x-auto">
              <table className="data-table">
                <thead className="bg-surface-2/70">
                  <tr>
                    <th>Module</th>
                    <th>Tutor</th>
                    <th>Cohort</th>
                    <th>14-week register</th>
                    <th className="text-right">Turn-up</th>
                  </tr>
                </thead>
                <tbody>
                  {courses.map((c) => (
                    <tr key={c.code}>
                      <td>
                        <Code className="font-medium text-ink">{c.code}</Code>
                        <div className="t-callout text-ink-2">{c.name}</div>
                      </td>
                      <td className="text-ink whitespace-nowrap">{c.tutor}</td>
                      <td className="tabular-nums text-ink-2 whitespace-nowrap">{c.enrolled_count}</td>
                      <td>
                        <RegisterStrip marks={marksFromRate(c.turn_up_rate, c.code, 14, 11)} size="sm" />
                      </td>
                      <td className="text-right whitespace-nowrap">
                        <Badge variant={rateTone(c.turn_up_rate)}>{c.turn_up_rate}%</Badge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            </Spin>
            )}
          </Card>
        )}

        <Card title="Quick actions" padding="p-0">
          <LinkRow
            to="/admin/risk"
            title="Students below the 80% exam threshold"
            detail="Review absences and send academic intervention notices"
            trailing={
              hasAttendance && analytics ? (
                <Badge variant={analytics.barred_risk_students > 0 ? 'danger' : 'neutral'}>
                  {analytics.barred_risk_students} flagged
                </Badge>
              ) : (
                <Badge variant="neutral">—</Badge>
              )
            }
          />
          <LinkRow
            to="/admin/approvals"
            title="Pending leave and replacement decisions"
            detail="Medical certificates, compassionate claims, and rescheduled classes"
          />
          <LinkRow
            to="/admin/ledger"
            title="Activity log"
            detail="Review recorded administrative and account activity"
          />
        </Card>
      </Page>
    </AppLayout>
  );
};
