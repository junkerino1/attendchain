import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AdminAttendanceBrowser } from '../../components/attendance/AdminAttendanceBrowser';
export const AttendanceReportPage = () => <AppLayout heading="Student attendance"><Page title="Student attendance"><AdminAttendanceBrowser mode="students" /></Page></AppLayout>;