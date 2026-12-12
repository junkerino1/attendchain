/** Author: LIM SHEREEN (2509846) | Own paginated history and integrated authorised evidence. */
import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../../services/api';
import type { AttendanceRecord, StudentOverview } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { SelectField, TextField } from '../common/Field';
import { Modal } from '../common/Modal';
import { Notice, Pager, Status, label, time } from './AttendanceCommon';
export function StudentRecordDetails({ id, onClose }: { id: number; onClose: () => void }) {
  const record = useAttendanceQuery(`own-detail:${id}`, signal => api.attendance.record(id, signal));
  const [page, setPage] = useState(1);
  const evidence = useAttendanceQuery(`own-evidence:${id}:${page}`, signal => api.attendance.changes(id, { page }, signal));
  const r = record.data;
  return <Modal isOpen onClose={onClose} title="Attendance Details" maxWidth="max-w-2xl"><div className="space-y-4">{record.loading && !r && <LoadingIndicator compact label="Loading attendance details…" />}{record.error && <Notice error>{record.error}</Notice>}{r && <><h3 className="font-medium">{r.course_code} · {r.course_name}</h3><p>{r.class_code} · {time(r.starts_at)} — {time(r.ends_at)}</p><div className="flex gap-2"><Status value={r.outcome} /><Status value={r.outcome === 'excused' ? 'not_required' : r.verification_status} /></div><dl className="grid sm:grid-cols-2 gap-3 text-sm"><div><dt>Actual check-in</dt><dd>{time(r.checked_in_at)}</dd></div><div><dt>Recording method</dt><dd>{label(r.recording_method)}</dd></div><div><dt>{r.outcome === 'excused' ? 'Approval' : 'Verified at'}</dt><dd>{r.outcome === 'excused' ? 'Approved leave - no tutor verification' : time(r.verified_at)}</dd></div><div><dt>Attendance reference</dt><dd className="font-mono">#{r.id}</dd></div></dl>{r.demonstration?.synthetic && <Notice>{r.demonstration.notice}</Notice>}</>}
    <h3 className="font-medium">Attendance Evidence</h3>{evidence.error && <Notice error>{evidence.error}</Notice>}{evidence.loading && !evidence.data && <LoadingIndicator compact label="Loading attendance evidence…" />}<LoadingOverlay spinning={evidence.loading && Boolean(evidence.data)} label="Loading attendance evidence…"><ol className="space-y-3">{evidence.data?.changes.map(e => <li key={e.event_id} className="border border-line rounded-lg p-3 text-sm space-y-1"><p>{label(e.event_type.replace('attendance.', ''))} · {time(e.occurred_at)}</p><p>{label(e.before_values?.outcome as string | undefined)} → {label(e.after_values?.outcome as string | undefined)} · {label(e.after_values?.verification_status as string | undefined)}</p>{e.reason && <p>{e.reason}</p>}</li>)}</ol></LoadingOverlay>{evidence.data?.changes.length === 0 && <Notice>No attendance changes are available.</Notice>}<Pager pagination={evidence.data?.pagination} busy={evidence.loading} onPage={setPage} /><p className="text-sm text-ink-2">Attendance evidence is separate from external blockchain anchoring.</p></div></Modal>;
}
export function StudentAttendanceHistory({ term, overview }: { term: number | undefined; overview?: StudentOverview | null }) {
  const [params, setParams] = useSearchParams(); const [page, setPage] = useState(1);
  const course = params.get('course_id') ?? ''; const outcome = params.get('outcome') ?? ''; const verification = params.get('verification_status') ?? '';
  const id = Number(params.get('record')) || 0;
  const academicTerm = overview?.terms.find(item => item.id === term);
  const weeks = overview?.weekly ?? [];
  const currentWeek = weeks.find(item => item.week === Math.max(1, academicTerm?.current_week ?? 1)) ?? weeks[0];
  const requestedWeek = params.get('history_week');
  const week = requestedWeek === 'all' ? undefined : weeks.find(item => String(item.week) === requestedWeek) ?? currentWeek;
  const ready = !!overview && !!academicTerm && (requestedWeek === 'all' || !!week);
  const filters = { academic_term_id: term, course_id: course, outcome, verification_status: verification, date_from: week?.from ?? params.get('date_from') ?? '', date_to: week?.to ?? params.get('date_to') ?? '', page, per_page: 20, direction: 'desc', sort: 'date' };
  const result = useAttendanceQuery(`student-history:${ready}:${JSON.stringify(filters)}`, signal => ready ? api.attendance.mine(filters, signal) : Promise.resolve(null));
  function set(key: string, value: string) { setPage(1); setParams(p => { const next = new URLSearchParams(p); next.delete('flagged'); if (value) next.set(key, value); else next.delete(key); return next; }); }
  function exportPage(records: AttendanceRecord[]) {
    const cell = (v: unknown) => { const t = String(v ?? ''); return `"${(/^[=+\-@]/.test(t) ? "'" + t : t).replace(/"/g, '""')}"`; };
    const rows = [['Date', 'Subject', 'Class', 'Outcome', 'Verification', 'Reference'], ...records.map(r => [r.session_date, r.course_code, r.class_code, r.outcome, r.verification_status, r.id])];
    const url = URL.createObjectURL(new Blob([rows.map(row => row.map(cell).join(',')).join('\r\n')], { type: 'text/csv' })); const a = document.createElement('a'); a.href = url; a.download = 'attendance-history-page.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  return <Card actions={<div className="flex gap-2"><Button variant="secondary" onClick={result.reload} loading={result.loading} disabled={result.loading}>Refresh history</Button><Button variant="secondary" disabled={!result.data?.records.length} onClick={() => exportPage(result.data!.records)}>Export this page</Button></div>}>
    <div className="grid sm:grid-cols-2 gap-3 mb-3">
      <SelectField label="History week" value={requestedWeek === 'all' ? 'all' : week?.week ?? ''} disabled={!academicTerm} onChange={event => {
        setPage(1);
        setParams(previous => { const next = new URLSearchParams(previous); next.set('history_week', event.target.value); next.delete('date_from'); next.delete('date_to'); next.delete('record'); return next; });
      }}>
        {!academicTerm && <option value="">Select an academic term</option>}
        <option value="all">All weeks</option>
        {weeks.map(item => <option key={item.week} value={item.week}>Week {item.week}{item.week === academicTerm?.current_week ? ' (current week)' : ''}</option>)}
      </SelectField>
      {week && <p className="text-sm text-ink-2 self-end pb-2">{week.from} to {week.to}</p>}
    </div>
    <div className="grid sm:grid-cols-3 gap-3"><SelectField label="Subject" value={course} onChange={e => set('course_id', e.target.value)}><option value="">All subjects</option>{overview?.subjects.map(s => <option key={s.course_id} value={s.course_id}>{s.course_code} · {s.course_name}</option>)}</SelectField><SelectField label="Attendance outcome" value={outcome} onChange={e => set('outcome', e.target.value)}><option value="">All outcomes</option>{['present', 'late', 'absent', 'excused'].map(v => <option key={v} value={v}>{label(v)}</option>)}</SelectField><SelectField label="Verification status" value={verification} onChange={e => set('verification_status', e.target.value)}><option value="">All verification states</option><option value="pending">Pending</option><option value="verified">Verified</option></SelectField></div>
    {requestedWeek === 'all' && <details className="my-3 text-sm"><summary>Date range</summary><div className="grid sm:grid-cols-2 gap-3 mt-3"><TextField type="date" label="From date" value={filters.date_from} onChange={e => set('date_from', e.target.value)} /><TextField type="date" label="To date" value={filters.date_to} onChange={e => set('date_to', e.target.value)} /></div></details>}
    {result.loading && !result.data && <LoadingIndicator compact label="Loading attendance history…" />}{result.error && <Notice error>{result.error}</Notice>}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading attendance history…">
      <div className="hidden md:grid grid-cols-[1fr_2fr_1fr_1fr_auto] gap-3 text-sm text-ink-2 py-3 border-b border-line"><span>Date / time</span><span>Subject</span><span>Outcome</span><span>Verification</span><span>Action</span></div>
      {result.data?.records.map(r => <article key={r.id} className="grid md:grid-cols-[1fr_2fr_1fr_1fr_auto] gap-3 py-4 border-b border-line items-center"><div className="text-sm"><p>{r.session_date}</p><p className="text-ink-2">{time(r.starts_at)} — {time(r.ends_at)}</p></div><div><p className="font-mono">{r.course_code}</p><p className="text-sm">{r.course_name} · {r.class_code}</p></div><div><Status value={r.outcome} /></div><div><Status value={r.outcome === 'excused' ? 'not_required' : r.verification_status} /></div><Button variant="secondary" onClick={() => set('record', String(r.id))}>View Details <span className="sr-only">record {r.id}</span></Button></article>)}
    </LoadingOverlay>
    {!result.loading && !result.error && result.data?.records.length === 0 && <Notice>{week ? `No attendance records match Week ${week.week} and these filters.` : 'No attendance records match these filters.'}</Notice>}<Pager pagination={result.data?.pagination} busy={result.loading} onPage={setPage} />{id > 0 && <StudentRecordDetails id={id} onClose={() => set('record', '')} />}
  </Card>;
}
