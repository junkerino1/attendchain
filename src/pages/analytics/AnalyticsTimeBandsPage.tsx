import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AttendanceBreakdown } from './AttendanceBreakdown';

export function AnalyticsTimeBandsPage() {
  return (
    <AppLayout heading="Analytics · Classes">
      <Page title="Analytics" description="Compare class attendance and open a student breakdown.">
        <AttendanceBreakdown />
      </Page>
    </AppLayout>
  );
}
