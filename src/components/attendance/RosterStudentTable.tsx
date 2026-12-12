import { canSelectForVerification } from '../../services/rosterVerification';
import { Fragment, useState } from 'react';
import type { AttendanceRecord, Session } from '../../services/attendance';
import type { TutorAction } from './AttendanceActionDialog';
import { Button } from '../common/Button';
import { StaffFlags } from './StaffFlags';
import { Status, label, time } from './AttendanceCommon';

interface RosterSelection {
  ids: Set<number>;
  all: boolean;
  disabled: boolean;
  onToggle: (record: AttendanceRecord, checked: boolean) => void;
  onAll: (checked: boolean) => void;
}
interface Props {
  selection?: RosterSelection;
  records: AttendanceRecord[];
  capabilities: Session['capabilities'];
  onAction: (type: TutorAction, record: AttendanceRecord) => void;
  onHistory: (recordId: number) => void;
}
const checkInTime = (value: string | null) => value ? new Intl.DateTimeFormat('en-MY', { timeZone: 'Asia/Kuala_Lumpur', timeStyle: 'short' }).format(new Date(value)) : '--';

export function RosterStudentTable({ records, capabilities, onAction, onHistory, selection }: Props) {
  const [expanded, setExpanded] = useState<number | null>(null);
  const toggle = (id: number) => setExpanded(current => current === id ? null : id);
  const details = (record: AttendanceRecord) => <div className="space-y-3 p-4 bg-surface-2">
    <dl className="grid sm:grid-cols-2 gap-2 text-sm">
      <div><dt className="text-ink-2">Method</dt><dd>{label(record.recording_method)}</dd></div>
      <div><dt className="text-ink-2">Attendance reference</dt><dd className="font-mono">#{record.id}</dd></div>
      <div><dt className="text-ink-2">Checked in</dt><dd>{time(record.checked_in_at)}</dd></div>
      <div><dt className="text-ink-2">{record.outcome === 'excused' ? 'Approval' : 'Verified'}</dt><dd>{record.outcome === 'excused' ? 'Approved leave - no tutor verification' : time(record.verified_at)}</dd></div>
    </dl>
    <StaffFlags record={record} peers={records} />
    <div className="flex flex-wrap gap-2">
      {capabilities.manual && record.outcome === null && <Button variant="secondary" onClick={() => onAction('manual', record)}>Record manually</Button>}
      {capabilities.verify && record.outcome !== 'excused' && record.verification_status === 'pending' && <Button onClick={() => onAction('verify', record)}>Verify record</Button>}
      {capabilities.correct && record.outcome !== null && <Button variant="secondary" onClick={() => onAction('correct', record)}>Correct outcome</Button>}
      {capabilities.cancel && record.outcome !== null && <Button variant="secondary" onClick={() => onAction('cancel', record)}>Cancel attendance</Button>}
      <Button variant="ghost" onClick={() => onHistory(record.id)}>Record history</Button>
    </div>
  </div>;

  const allCheckbox = () => <label className="inline-flex items-center gap-2 min-h-11 text-sm cursor-pointer"><input type="checkbox" aria-label="Select all matching pending students" checked={selection?.all ?? false} ref={input => { if (input) input.indeterminate = Boolean(selection && selection.ids.size > 0 && !selection.all); }} disabled={selection?.disabled} onChange={event => selection?.onAll(event.target.checked)} />All</label>;
  const checkbox = (record: AttendanceRecord) => <input type="checkbox" aria-label={`Select attendance for ${record.student_name ?? record.student_number ?? record.student_id}`} checked={Boolean(selection?.ids.has(record.id) && canSelectForVerification(record))} disabled={selection?.disabled || !canSelectForVerification(record)} onChange={event => selection?.onToggle(record, event.target.checked)} className="h-4 w-4" />;
  return <>
    <div className="hidden md:block overflow-x-auto">
      <table className="w-full text-sm text-left" aria-label="Student attendance roster">
        <thead><tr className="border-b border-line text-ink-2">{selection && <th scope="col" className="px-3 py-3">{allCheckbox()}</th>}<th scope="col" className="px-3 py-3 font-medium">Student</th><th scope="col" className="px-3 py-3 font-medium">Attendance</th><th scope="col" className="px-3 py-3 font-medium">Check-in</th><th scope="col" className="px-3 py-3 font-medium">Verification</th><th scope="col" className="px-3 py-3 font-medium">Flags</th><th scope="col" className="px-3 py-3 font-medium"><span className="sr-only">Actions</span></th></tr></thead>
        <tbody>{records.map(record => <Fragment key={record.id}>
          <tr className="border-b border-line">
            {selection && <td className="px-3 py-3">{checkbox(record)}</td>}<th scope="row" className="px-3 py-3 font-normal"><span className="block font-medium">{record.student_name}</span><span className="text-xs font-mono text-ink-2">{record.student_number}</span></th>
            <td className="px-3 py-3"><Status value={record.outcome} /></td>
            <td className="px-3 py-3 font-mono whitespace-nowrap">{checkInTime(record.checked_in_at)}</td>
            <td className="px-3 py-3"><Status value={record.outcome === 'excused' ? 'not_required' : record.verification_status} /></td>
            <td className="px-3 py-3">{record.is_flagged ? <Button variant="ghost" onClick={() => toggle(record.id)}>Flagged</Button> : <span className="text-ink-3">--</span>}</td>
            <td className="px-3 py-3 text-right"><Button variant="ghost" aria-label={`${expanded === record.id ? 'Hide details' : 'Details'} for ${record.student_name ?? record.student_number}`} aria-expanded={expanded === record.id} onClick={() => toggle(record.id)}>{expanded === record.id ? 'Hide details' : 'Details'}<span className="sr-only"> for {record.student_name ?? record.student_number}</span></Button></td>
          </tr>
          {expanded === record.id && <tr><td colSpan={selection ? 7 : 6}>{details(record)}</td></tr>}
        </Fragment>)}</tbody>
      </table>
    </div>
    <div className="md:hidden divide-y divide-line">{selection && <div className="py-2">{allCheckbox()}</div>}{records.map(record => <article key={record.id} className="py-3 space-y-2">{selection && <label className="inline-flex min-h-11 items-center gap-2 text-sm">{checkbox(record)}Select student</label>}
      <div className="flex items-start justify-between gap-3"><div><p className="font-medium">{record.student_name}</p><p className="text-xs font-mono text-ink-2">{record.student_number}</p></div><Status value={record.outcome} /></div>
      <div className="flex flex-wrap items-center justify-between gap-2 text-sm"><span className="text-ink-2">Check-in <span className="font-mono text-ink">{checkInTime(record.checked_in_at)}</span></span><Status value={record.outcome === 'excused' ? 'not_required' : record.verification_status} />{record.is_flagged && <span className="text-late">Flagged</span>}<Button variant="ghost" aria-label={`${expanded === record.id ? 'Hide details' : 'Details'} for ${record.student_name ?? record.student_number}`} aria-expanded={expanded === record.id} onClick={() => toggle(record.id)}>{expanded === record.id ? 'Hide details' : 'Details'}<span className="sr-only"> for {record.student_name ?? record.student_number}</span></Button></div>
      {expanded === record.id && details(record)}
    </article>)}</div>
  </>;
}
