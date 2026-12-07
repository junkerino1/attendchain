/** Author: LIM SHEREEN (2509846) | M2 attendance supervised by actual assigned tutors. */
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { FacultySessions } from '../../components/attendance/FacultySessions';
export const AdminTutorAttendancePage = () => <AppLayout heading="Tutor-supervised attendance"><Page title="Tutor-supervised sessions"><FacultySessions /></Page></AppLayout>;