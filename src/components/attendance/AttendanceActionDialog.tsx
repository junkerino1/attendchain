/** Author: LIM SHEREEN (2509846) | Real tutor mutations with reasons, versions and explicit confirmation. */
import { useRef, useState } from 'react';
import { Modal } from '../common/Modal';
import { Button } from '../common/Button';
import { SelectField, TextArea } from '../common/Field';
import { Notice, label } from './AttendanceCommon';
import { api } from '../../services/api';
import type { AttendanceRecord, EligibleStudent, Outcome, Session } from '../../services/attendance';
export type TutorAction = 'manual' | 'correct' | 'close' | 'finalize' | 'review' | 'verify' | 'bulk' | 'cancel';
export function AttendanceActionDialog({ action, session, record, eligible = [], onClose, onDone, onConflict, selectedRecords }: {
  selectedRecords?: AttendanceRecord[]; action: TutorAction; session: Session; record?: AttendanceRecord; eligible?: EligibleStudent[]; onClose: () => void; onDone: () => void; onConflict?: () => void;
}) {
  const [reason, setReason] = useState(''); const [outcome, setOutcome] = useState<Outcome>(record?.outcome ?? 'present');
  const [student, setStudent] = useState(String(record?.student_id ?? eligible[0]?.student_id ?? ''));
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const pending = useRef(false);
  const [conflicted, setConflicted] = useState(false);
  const [markAbsent, setMarkAbsent] = useState(Boolean(session.window?.finalized_at));
  const reasonValid = reason.trim().length >= 10 && reason.trim().length <= 1000 && /\p{L}/u.test(reason);
  const needsReason = !['verify', 'bulk'].includes(action);
  async function submit(e: React.FormEvent) {
    e.preventDefault(); if (pending.current || (needsReason && !reasonValid)) return;
    pending.current = true; setBusy(true); setError('');
    try {
      switch (action) {
        case 'manual': await api.attendance.manual(session.session_id, Number(student), outcome, reason.trim()); break;
        case 'cancel': await api.attendance.cancel(record!.id, reason.trim(), record!.version, markAbsent); break;
        case 'correct': await api.attendance.correct(record!.id, outcome, reason.trim(), record!.version); break;
        case 'close': await api.attendance.close(session.session_id, reason.trim()); break;
        case 'finalize': await api.attendance.finalize(session.session_id, reason.trim()); break;
        case 'review': await api.attendance.review(session.session_id, reason.trim()); break;
        case 'verify': await api.attendance.verify(record!.id); break;
        case 'bulk': if (selectedRecords !== undefined) { if (!selectedRecords.length) throw new Error('Select at least one student.'); await api.attendance.verifySelected(session.session_id, selectedRecords.map(({ id, version }) => ({ id, version }))); } else { await api.attendance.verifyAll(session.session_id); } break;
      }
      onDone();
    } catch (e) { if ((e as { status?: number }).status === 409) { setConflicted(true); setError('This attendance record was updated elsewhere. Reloading latest roster…'); onConflict?.(); } else { const err = e as { message?: string; fieldErrors?: Record<string, string[]> }; setError([err.message, ...Object.values(err.fieldErrors ?? {}).flat()].filter(Boolean).join(' ') || 'Attendance action failed.'); } }
    finally { pending.current = false; setBusy(false); }
  }
  return <Modal isOpen onClose={() => !busy && onClose()} title={`${action === 'bulk' ? 'Verify roster' : label(action)} attendance`}>
    <form onSubmit={e => void submit(e)} className="space-y-4">
      <p className="text-sm">{session.course_code} · {session.class_code} · Session #{session.session_id}</p>
      {['close', 'finalize'].includes(action) && <Notice>Unresolved eligible attendance will become Absent or applicable Excused. This does not verify the roster.</Notice>}
      {action === 'bulk' && selectedRecords && <Notice>{selectedRecords.length} selected {selectedRecords.length === 1 ? 'student' : 'students'} will be verified. Unselected records will remain unchanged.</Notice>}
      {['verify', 'bulk'].includes(action) && <Notice>Verify only after reviewing the actual evidence. Official totals require an ended, finalised roster with every student resolved and verified.</Notice>}
      {action === 'review' && <Notice>The server can resume this window only if the original frozen schedule and authority are restored.</Notice>}
      {action === 'correct' && <Notice>Current outcome: {label(record?.outcome)}. Version {record?.version}. A correction preserves evidence and is automatically verified under your tutor account.</Notice>}
      {['manual', 'cancel'].includes(action) && <Notice>This action is automatically verified under your tutor account.</Notice>}
      {action === 'manual' && !record && <SelectField label="Eligible student" value={student} disabled={busy} onChange={e => setStudent(e.target.value)}><option value="">Select a student</option>{eligible.map(s => <option key={s.student_id} value={s.student_id}>{s.student_number} · {s.student_name}</option>)}</SelectField>}
      {['manual', 'correct'].includes(action) && <SelectField label="Attendance outcome" value={outcome} disabled={busy} onChange={e => setOutcome(e.target.value as Outcome)}>{['present', 'late', 'absent', 'excused'].map(v => <option key={v} value={v}>{label(v)}</option>)}</SelectField>}
      {outcome === 'excused' && ['manual', 'correct'].includes(action) && <p className="text-sm text-ink-2">Excused requires approved leave and does not require tutor verification.</p>}
      {action === 'cancel' && <><Notice>{session.window?.finalized_at ? 'This session is finalized — cancelling attendance will mark the student as Absent.' : 'Cancelling clears the check-in and its flags. Leave unchecked to allow another scan while attendance is open.'}</Notice><label className="inline-flex min-h-11 gap-2 items-center text-sm"><input type="checkbox" checked={markAbsent} disabled={busy || Boolean(session.window?.finalized_at)} onChange={e => setMarkAbsent(e.target.checked)} /> Mark as absent</label><div className="flex flex-wrap gap-2">{['Proxy check-in suspected (duplicate IP)', 'Student not physically present in classroom', 'Checked in outside venue geofence'].map(value => <Button key={value} variant="secondary" className="!whitespace-normal h-auto max-w-full text-left py-2" type="button" onClick={() => setReason(value)}>{value}</Button>)}</div></>}
      {needsReason && <TextArea label="Reason" value={reason} disabled={busy} onChange={e => setReason(e.target.value)} required maxLength={1000} rows={3} hint={`${reason.trim().length}/1000 characters; at least 10 and one letter required.`} />}
      {error && <Notice error>{error}</Notice>}
      <div className="flex flex-wrap gap-2"><Button variant="secondary" disabled={busy} onClick={onClose}>Cancel</Button><Button type="submit" loading={busy} disabled={busy || conflicted || (needsReason && !reasonValid) || (action === 'manual' && !student)}>{busy ? 'Submitting…' : 'Confirm attendance action'}</Button></div>
    </form>
  </Modal>;
}