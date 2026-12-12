import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AdminAttendanceBrowser } from '../../components/attendance/AdminAttendanceBrowser';
export const AdminTutorAttendancePage = () => <AppLayout heading="Tutor attendance"><Page title="Tutor attendance"><AdminAttendanceBrowser mode="tutors" /></Page></AppLayout>;