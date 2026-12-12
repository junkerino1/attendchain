import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AttendanceBreakdown } from './AttendanceBreakdown';

export function AnalyticsDepartmentsPage() {
  return (
    <AppLayout heading="Analytics · Courses">
      <Page title="Analytics" description="Compare verified attendance across course offerings.">
        <AttendanceBreakdown byCourse/>
      </Page>
    </AppLayout>
  );
}
