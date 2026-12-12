import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AttendanceBreakdown } from '../analytics/AttendanceBreakdown';

export function TutorClassAnalyticsPage() {
  return (
    <AppLayout heading="Analytics · Classes">
      <Page title="Analytics" description="Compare your classes and open a student attendance breakdown.">
        <AttendanceBreakdown tutor />
      </Page>
    </AppLayout>
  );
}
