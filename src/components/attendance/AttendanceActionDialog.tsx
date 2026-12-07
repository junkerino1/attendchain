/** Author: LIM SHEREEN (2509846) | Real tutor mutations with reasons, versions and explicit confirmation. */
import { useRef, useState } from 'react';
import { Modal } from '../common/Modal';
import { Button } from '../common/Button';
import { SelectField, TextArea } from '../common/Field';
import { Notice, label } from './AttendanceCommon';
import { api } from '../../services/api';
import type { AttendanceRecord, EligibleStudent, Outcome, Session } from '../../services/attendance';
export type TutorAction = 'manual' | 'correct' | 'close' | 'finalize' | 'review' | 'verify' | 'bulk';
export function AttendanceActionDialog({ action, session, record, eligible = [], onClose, onDone }: {
  action: TutorAction; session: Session; record?: AttendanceRecord; eligible?: EligibleStudent[]; onClose: () => void; onDone: () => void;
}) {
  const [reason, setReason] = useState(''); const [outcome, setOutcome] = useState<Outcome>(record?.outcome ?? 'present');
  const [student, setStudent] = useState(String(record?.student_id ?? eligible[0]?.student_id ?? ''));
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const pending = useRef(false);
  const needsReason = !['verify', 'bulk'].includes(action);
  async function submit(e: React.FormEvent) {
    e.preventDefault(); if (pending.current) return;
    pending.current = true; setBusy(true); setError('');
    try {
      switch (action) {
        case 'manual': await api.attendance.manual(session.session_id, Number(student), outcome, reason.trim()); break;
        case 'correct': await api.attendance.correct(record!.id, outcome, reason.trim(), record!.version); break;
        case 'close': await api.attendance.close(session.session_id, reason.trim()); break;
        case 'finalize': await api.attendance.finalize(session.session_id, reason.trim()); break;
        case 'review': await api.attendance.review(session.session_id, reason.trim()); break;
        case 'verify': await api.attendance.verify(record!.id); break;
        case 'bulk': await api.attendance.verifyAll(session.session_id); break;
      }
      onDone();
    } catch (e) { setError(e instanceof Error ? e.message : 'Attendance action failed.'); }
    finally { pending.current = false; setBusy(false); }
  }
  return <Modal isOpen onClose={() => !busy && onClose()} title={`${action === 'bulk' ? 'Verify roster' : label(action)} attendance`}>
    <form onSubmit={e => void submit(e)} className="space-y-4">
      <p className="text-sm">{session.course_code} · {session.class_code} · Session #{session.session_id}</p>
      {['close', 'finalize'].includes(action) && <Notice>Unresolved eligible attendance will become Absent or applicable Excused. This does not verify the roster.</Notice>}
      {['verify', 'bulk'].includes(action) && <Notice>Verify only after reviewing the actual evidence. Official totals require the entire finalised roster to be Verified.</Notice>}
      {action === 'review' && <Notice>The server can resume this window only if the original frozen schedule and authority are restored.</Notice>}
      {action === 'correct' && <Notice>Current outcome: {label(record?.outcome)}. Version {record?.version}. A correction preserves evidence and returns the record to Pending.</Notice>}
      {action === 'manual' && !record && <SelectField label="Eligible student" value={student} disabled={busy} onChange={e => setStudent(e.target.value)}><option value="">Select a student</option>{eligible.map(s => <option key={s.student_id} value={s.student_id}>{s.student_number} · {s.student_name}</option>)}</SelectField>}
      {['manual', 'correct'].includes(action) && <SelectField label="Attendance outcome" value={outcome} disabled={busy} onChange={e => setOutcome(e.target.value as Outcome)}>{['present', 'late', 'absent', 'excused'].map(v => <option key={v} value={v}>{label(v)}</option>)}</SelectField>}
      {outcome === 'excused' && ['manual', 'correct'].includes(action) && <p className="text-sm text-ink-2">Excused requires an applicable committed approved leave. The server checks this.</p>}
      {needsReason && <TextArea label="Reason" value={reason} disabled={busy} onChange={e => setReason(e.target.value)} required minLength={10} maxLength={1000} rows={3} />}
      {error && <Notice error>{error} {action === 'correct' ? 'For a version conflict, cancel and refresh the roster before reviewing the latest version.' : ''}</Notice>}
      <div className="flex flex-wrap gap-2"><Button variant="secondary" disabled={busy} onClick={onClose}>Cancel</Button><Button type="submit" disabled={busy || (needsReason && reason.trim().length < 10) || (action === 'manual' && !student)}>{busy ? 'Submitting…' : 'Confirm attendance action'}</Button></div>
    </form>
  </Modal>;
}