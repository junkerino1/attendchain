/** Author: LIM SHEREEN (2509846) | M2 faculty-scoped attendance records and summaries. */
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AttendanceRecords } from '../../components/attendance/AttendanceRecords';
import { AttendanceSummary } from '../../components/attendance/AttendanceSummary';
export const AttendanceReportPage = () => <AppLayout heading="Attendance"><Page title="Faculty attendance"><AttendanceRecords /><AttendanceSummary /></Page></AppLayout>;