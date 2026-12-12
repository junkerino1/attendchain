import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { SelectField } from '../../components/common/Field';
import { api } from '../../services/api';
import type { AnalyticsSummary } from '../../types';
import { AttendanceTrendCard } from '../analytics/AttendanceTrendCard';

export function TutorAnalyticsPage() {
  const [params, setParams] = useSearchParams();
  const offering = params.get('course_offering_id') ?? '';
  const scope = useMemo(() => ({ course_offering_id: offering ? Number(offering) : undefined }), [offering]);
  const [options, setOptions] = useState<Awaited<ReturnType<typeof api.getAnalyticsFilters>>>();
  const [result, setResult] = useState<{ offering: string; analytics: AnalyticsSummary }>();
  const [loading, setLoading] = useState(true);
  const live = api.isExternalBackendEnabled();

  useEffect(() => {
    if (live) api.getAnalyticsFilters().then(setOptions).catch(() => undefined);
  }, [live]);

  useEffect(() => {
    let current = true;
    setLoading(true);
    api
      .getAnalytics(scope)
      .then((analytics) => {
        if (current) setResult({ offering, analytics });
      })
      .catch(() => {
        if (current) setResult(undefined);
      })
      .finally(() => {
        if (current) setLoading(false);
      });
    return () => { current = false; };
  }, [scope, offering]);

  const analytics = result?.offering === offering ? result.analytics : undefined;
  return (
    <AppLayout heading="Analytics">
      <Page title="Analytics" description="Follow verified attendance across your teaching sessions."
        actions={<Button variant="secondary" href={`/tutor/analytics/classes${offering ? `?course_offering_id=${offering}` : ''}`}>View classes</Button>}>
        {Array.isArray(options?.course_offerings) && <div className="max-w-sm">
          <SelectField label="Course offering" value={offering} onChange={(event) => {
            const next = new URLSearchParams(params);
            next.delete('class_id');
            if (event.target.value) next.set('course_offering_id', event.target.value);
            else next.delete('course_offering_id');
            setParams(next, { replace: true });
          }}>
            <option value="">All assigned courses</option>
            {options.course_offerings.map((entry) => <option key={entry.id} value={entry.id}>{entry.offering_code}</option>)}
          </SelectField>
        </div>}
        {loading || analytics?.source === 'backend' ? <div className="grid gap-4 sm:grid-cols-3">
          <StatCard loading={loading} label="Turn-up rate" value={analytics ? `${analytics.overall_turn_up_rate}%` : '—'} hint="Course scope" />
          <StatCard loading={loading} label="Students monitored" value={analytics ? analytics.total_students_monitored : '—'} />
          <StatCard loading={loading} label="Below attendance threshold" value={analytics ? analytics.barred_risk_students : '—'} to="/tutor/analytics/at-risk" />
        </div> : <Card title="Attendance summary unavailable"
          subtitle="Summary rates appear when verified attendance is available." />}
        {live && <AttendanceTrendCard scope={scope} />}
      </Page>
    </AppLayout>
  );
}
