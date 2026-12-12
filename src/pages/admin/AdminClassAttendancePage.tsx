import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AdminAttendanceBrowser } from '../../components/attendance/AdminAttendanceBrowser';
export const AdminClassAttendancePage = () => <AppLayout heading="Class attendance"><Page title="Class attendance"><AdminAttendanceBrowser mode="classes" /></Page></AppLayout>;