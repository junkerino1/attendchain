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

export const AnalyticsTimeBandsPage: React.FC = () => {
  const [analytics, setAnalytics] = useState<AnalyticsSummary | null>(null);

  useEffect(() => {
    api.getAnalytics().then(setAnalytics);
  }, []);

  if (!analytics) {
    return (
      <AppLayout heading="Analytics · Classes">
        <Page title="Analytics" description="Turn-up and late-arrival rates grouped by class and class type.">
          <LoadingIndicator label="Loading class attendance" />
        </Page>
      </AppLayout>
    );
  }

  const bands = Object.entries(analytics.time_slot_breakdown);

  return (
    <AppLayout heading="Analytics · Classes">
      <Page
        title="Analytics"
        description="Turn-up and late-arrival rates grouped by class and class type."

      >
        {analytics.source === 'demo' && <Card title="Demo data" subtitle="Sample data is shown." children={null} />}
        {bands.length === 0 ? (
          <Card padding="p-0">
            <EmptyState
              title={analytics.source === 'empty' ? 'No attendance data' : 'Analytics unavailable'}
              message="Class turn-up and late-arrival breakdowns will appear when attendance records are available."
            />
          </Card>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {bands.map(([slot, data]) => (
              <Card
                key={slot}
                title={slot}
                actions={<Badge variant={rateTone(data.turn_up)}>{data.turn_up}%</Badge>}
              >

                <div className="flex items-baseline justify-between pt-3 border-t border-line t-callout">
                  <span className="text-ink-2">Late arrival rate</span>
                  <span className="font-mono font-medium text-late tabular-nums">{data.late_rate}%</span>
                </div>
              </Card>
            ))}
          </div>
        )}
      </Page>
    </AppLayout>
  );
};
