import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { CriticalStudent } from '../../types';

export const AnalyticsWatchlistPage: React.FC = () => {
  const [students, setStudents] = useState<CriticalStudent[]>([]);
  const [dataSource, setDataSource] = useState('loading');

  useEffect(() => {
    let active = true;
    api
      .getAnalytics()
      .then((a) => {
        if (!active) return;
        setStudents(a.critical_low_attendance_students);
        setDataSource(a.source ?? 'unavailable');
      })
      .catch(() => {
        if (active) setDataSource('unavailable');
      });
    return () => { active = false; };
  }, []);

  return (
    <AppLayout heading="Analytics · Watchlist">
      <Page
        title="Analytics"
        description="Students flagged by the attendance or late-arrival policy."

      >
        {dataSource === 'demo' && <Card title="Demo data" subtitle="Sample students are shown." children={null} />}
        <Card padding="p-0">
          {dataSource === 'loading' ? (
            <LoadingIndicator compact label="Loading attendance watchlist…" />
          ) : students.length === 0 ? (
            <EmptyState
              title={dataSource === 'unavailable' ? 'Analytics unavailable' : dataSource === 'empty' ? 'No attendance data' : 'No students at risk'}
              message={dataSource === 'unavailable' ? 'Check the connection and try again.' : 'No at-risk records are available.'}
            />
          ) :
          <>
            <div className="md:hidden divide-y divide-line">
              {students.map((st) => (
                <div key={`${st.id}-${st.course}`} className="p-4 space-y-2.5">
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <div className="font-medium text-ink">{st.name}</div>
                      <div className="t-caption text-ink-2">
                        <Code className="text-[12px]">{st.id}</Code> · <Code className="text-[12px]">{st.course}</Code>
                      </div>
                    </div>
                    <Badge variant={st.risk_level === 'late_warning' ? 'warning' : 'danger'}>{st.attendance}%</Badge>
                  </div>

                  <div className="t-caption text-ink-2 tabular-nums">
                    {st.absent_count} missed · {st.late_count ?? 0} late · {st.tutor}
                  </div>
                  <div className="t-caption text-ink-2">{st.status}</div>
                </div>
              ))}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Student</th>
                    <th>Module</th>
                    <th>Tutor</th>

                    <th>Absences / late</th>
                    <th className="text-right">Standing</th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((st) => (
                    <tr key={`${st.id}-${st.course}`}>
                      <td>
                        <div className="font-medium text-ink">{st.name}</div>
                        <Code className="text-ink-2">{st.id}</Code>
                      </td>
                      <td>
                        <Code className="text-ink">{st.course}</Code>
                      </td>
                      <td className="text-ink-2">{st.tutor}</td>

                      <td className="tabular-nums text-ink-2">{st.absent_count} missed · {st.late_count ?? 0} late</td>
                      <td className="text-right">
                        <Badge variant={st.risk_level === 'late_warning' ? 'warning' : 'danger'}>{st.attendance}%</Badge>
                        <div className="t-caption text-ink-2">{st.status}</div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>}
        </Card>
      </Page>
    </AppLayout>
  );
};
