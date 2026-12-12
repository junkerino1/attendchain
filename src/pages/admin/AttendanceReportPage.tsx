/** Author: LIM SHEREEN (2509846) | M2 faculty-scoped attendance records and summaries. */
import { useEffect, useState } from 'react';
import { SelectField } from '../../components/common/Field';
import { api } from '../../services/api';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AttendanceRecords } from '../../components/attendance/AttendanceRecords';
import { AttendanceSummary } from '../../components/attendance/AttendanceSummary';
export function AttendanceReportPage() {
  const [tutors, setTutors] = useState<Awaited<ReturnType<typeof api.getAnalyticsFilters>>['tutors']>([]);
  const [tutorId, setTutorId] = useState('');
  useEffect(() => {
    api.getAnalyticsFilters().then(({ tutors }) => setTutors(tutors)).catch(() => undefined);
  }, []);

  return (
    <AppLayout heading="Attendance">
      <Page title="Faculty attendance">
        {tutors.length > 0 && (
          <SelectField label="Filter attendance by tutor" value={tutorId} onChange={e => setTutorId(e.target.value)}>
            <option value="">All tutors</option>
            {tutors.map(tutor => <option key={tutor.id} value={tutor.id}>{tutor.name}</option>)}
          </SelectField>
        )}
        <AttendanceRecords key={tutorId} tutorId={tutorId || undefined} />
        <AttendanceSummary tutorId={tutorId || undefined} />
      </Page>
    </AppLayout>
  );
}