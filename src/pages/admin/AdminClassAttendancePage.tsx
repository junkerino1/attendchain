/** Author: LIM SHEREEN (2509846) | M2 class attendance inspection, not M4 analytics. */
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { FacultySessions } from '../../components/attendance/FacultySessions';
export const AdminClassAttendancePage = () => <AppLayout heading="Class attendance"><Page title="Class attendance"><FacultySessions /></Page></AppLayout>;