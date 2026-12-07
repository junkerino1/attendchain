import React, { useEffect, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { EmptyState } from '../../components/common/Primitives';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { rateTone } from '../../lib/register';
import { api } from '../../services/api';
import { AnalyticsSummary } from '../../types';

export const AnalyticsDepartmentsPage: React.FC = () => {
  const [analytics, setAnalytics] = useState<AnalyticsSummary | null>(null);

  useEffect(() => {
    api.getAnalytics().then(setAnalytics);
  }, []);

  if (!analytics) {
    return (
      <AppLayout heading="Analytics · Departments">
        <Page title="Analytics" description="Attendance rates grouped by faculty and course.">
          <LoadingIndicator label="Loading attendance rates" />
        </Page>
      </AppLayout>
    );
  }

  const entries = Object.entries(analytics.department_rates);

  return (
    <AppLayout heading="Analytics · Departments">
      <Page
        title="Analytics"
        description="Attendance rates grouped by faculty and course."

      >
        {analytics.source === 'demo' && <Card title="Demo data" subtitle="Sample data is shown." children={null} />}
        <Card padding="p-0">
          {entries.length === 0 ? (
            <EmptyState
              title={analytics.source === 'empty' ? 'No attendance data' : 'Analytics unavailable'}
              message="Course attendance breakdowns will appear when attendance records are available."
            />
          ) : (
            <>
              <div className="md:hidden divide-y divide-line">
                {entries.map(([dept, rate]) => {
                  const diff = (rate - 90).toFixed(1);
                  return (
                    <div key={dept} className="p-4 space-y-2.5">
                      <div className="flex items-start justify-between gap-3">
                        <span className="font-medium text-ink">{dept}</span>
                        <Badge variant={rateTone(rate)}>{rate}%</Badge>
                      </div>

                      <div className="t-caption tabular-nums text-ink-2">
                        Benchmark (90%): {Number(diff) >= 0 ? `+${diff} pts` : `${diff} pts`}
                      </div>
                    </div>
                  );
                })}
              </div>

              <div className="hidden md:block overflow-x-auto">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Faculty and course</th>

                      <th>Benchmark (90%)</th>
                      <th className="text-right">Turn-up rate</th>
                    </tr>
                  </thead>
                  <tbody>
                    {entries.map(([dept, rate]) => {
                      const diff = (rate - 90).toFixed(1);
                      return (
                        <tr key={dept}>
                          <td className="font-medium text-ink">{dept}</td>

                          <td className="tabular-nums text-ink-2">
                            {Number(diff) >= 0 ? `+${diff} pts` : `${diff} pts`}
                          </td>
                          <td className="text-right">
                            <Badge variant={rateTone(rate)}>{rate}%</Badge>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
