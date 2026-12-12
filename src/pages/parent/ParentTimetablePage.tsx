import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { Card } from '../../components/common/Card';
import { SelectField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { PersonalTimetablePage } from '../../components/common/PersonalTimetablePage';
import { CURRENT_TERM } from '../../config/academic';
import { useMonitoredStudent } from './ParentDashboard';

export function ParentTimetablePage() {
  const { students, current, overview, selectStudent, selected, loading, error } = useMonitoredStudent();
  const childId = overview?.student.id;
  const terms = [...new Set(overview?.weekly_timetable.flatMap(slot => slot.academic_term_code ? [slot.academic_term_code] : []))].sort();
  const defaultTerm = terms.includes(CURRENT_TERM) ? CURRENT_TERM : terms.at(-1) ?? CURRENT_TERM;
  const picker = students.length > 1 && <SelectField label="Linked student" value={selected} onChange={event => selectStudent(event.target.value)}>
    {students.map(student => <option key={student.id} value={student.id}>{student.name}</option>)}
  </SelectField>;

  if (current && childId && !error) {
    return <PersonalTimetablePage key={childId} role="parent" studentId={childId} studentName={current.name}
      defaultTerm={defaultTerm} studentPicker={picker} />;
  }

  return <AppLayout heading="Timetable"><Page title="Timetable">
    {picker && <div className="mb-4 max-w-xs">{picker}</div>}
    <Card>
      {loading ? <LoadingIndicator compact label="Loading linked student…" />
        : error ? <p role="alert">Unable to load the linked student’s timetable. Refresh to try again.</p>
        : !students.length ? <Button href="/parent/link">Link a student</Button>
        : <p>Published timetables could not be loaded.</p>}
    </Card>
  </Page></AppLayout>;
}
