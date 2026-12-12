import { formatTermCode } from '../../config/academic';
/** Author: LIM SHEREEN (2509846) | Real attendance history/evidence for students and scoped faculty users. */
import { useState } from 'react';
import { api } from '../../services/api';
import type { Filters } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { FlagFilter, StaffFlags } from './StaffFlags';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { SelectField, TextField } from '../common/Field';
import { HistoryDialog, Notice, Pager, RecordFilters, Status, time } from './AttendanceCommon';
export function AttendanceRecords({ student = false, evidence = false, tutorId }: { student?: boolean; evidence?: boolean; tutorId?: string }) {
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20 }); const [history, setHistory] = useState<number | null>(null);
  const terms = useAttendanceQuery('record-terms', signal => api.attendance.sessions({ per_page: 1 }, signal));
  const result = useAttendanceQuery(`records:${student}:${tutorId}:${JSON.stringify(filters)}`, signal => student ? api.attendance.mine(filters, signal) : api.attendance.records({ ...filters, tutor_id: tutorId }, signal));
  function exportPage() {
    if (!result.data) return;
    const cell = (value: unknown) => { let text = String(value ?? ''); if (/^[=+\-@]/.test(text)) text = `'${text}`; return `"${text.replace(/"/g, '""')}"`; };
    const lines = [['Record', 'Student number', 'Course', 'Class', 'Session date', 'Outcome', 'Verification', 'Method', 'Demonstration'],
      ...result.data.records.map(r => [r.id, r.student_number, r.course_code, r.class_code, r.session_date, r.outcome ?? 'not_recorded', r.verification_status, r.recording_method, r.demonstration?.synthetic ? 'yes' : 'no'])];
    const url = URL.createObjectURL(new Blob([lines.map(row => row.map(cell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
    const a = document.createElement('a'); a.href = url; a.download = `attendance-page-${filters.page}.csv`; a.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  return <Card title={evidence ? 'Attendance references and evidence' : 'Attendance records'} actions={<div className="flex flex-wrap gap-2"><Button variant="secondary" loading={result.loading} disabled={result.loading} onClick={result.reload}>Refresh records</Button><Button variant="secondary" disabled={!result.data?.records.length} onClick={exportPage}>Export this page</Button></div>}>
    {evidence && <Notice>These are actual attendance record references and verification states. Blockchain anchoring is unavailable; no transaction hashes are fabricated.</Notice>}
    <div className="grid sm:grid-cols-2 gap-3 mb-3"><SelectField label="Record academic term" value={filters.academic_term_id ?? ''} onChange={e => setFilters(f => ({ ...f, academic_term_id: e.target.value, page: 1 }))}><option value="">All authorised terms</option>{terms.data?.terms.map(t => <option key={t.id} value={t.id}>{formatTermCode(t.code)}</option>)}</SelectField>{!student && <TextField label="Student ID filter" type="number" min="1" value={filters.student_id ?? ''} onChange={e => setFilters(f => ({ ...f, student_id: e.target.value, page: 1 }))} />}</div>
    <RecordFilters filters={filters} onChange={setFilters} />{!student && <FlagFilter flagged={filters.flagged === 1} onChange={value => setFilters(f => ({ ...f, flagged: value ? 1 : undefined, page: 1 }))} />}
    {result.loading && !result.data && <LoadingIndicator compact label="Loading attendance records…" />}{result.error && <Notice error>{result.error}</Notice>}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading attendance records…">
      <div className="mt-4 space-y-3">{result.data?.records.map(r => <article key={r.id} className="border border-line rounded-lg p-4 space-y-2">
        <div className="flex flex-wrap justify-between gap-2"><strong className="font-mono">{r.course_code} · {r.class_code}</strong><div className="flex gap-2"><Status value={r.outcome} /><Status value={r.outcome === 'excused' ? 'not_required' : r.verification_status} /></div></div>
        <p className="text-sm">{r.course_name}{!student && ` · ${r.student_name} (${r.student_number})`}</p>
        <p className="text-sm text-ink-2">Scheduled: {time(r.starts_at)} — {time(r.ends_at)} · Check-in: {time(r.checked_in_at)} · Method: {r.recording_method ?? 'Not recorded'}</p>
        <p className="text-sm text-ink-2">Record #{r.id} · Session #{r.class_session_id} · Version {r.version} · {r.official_reportable ? 'Official reportable evidence' : 'Not included in official totals'}</p>
        {r.demonstration?.synthetic && <Notice>Demonstration data · Week {r.demonstration.week}. {r.demonstration.notice}</Notice>}
        {!student && <StaffFlags record={r} peers={result.data?.records} />}<Button variant="secondary" onClick={() => setHistory(r.id)}>View record history</Button>
      </article>)}</div>
    </LoadingOverlay>
    {result.data?.records.length === 0 && <Notice>No attendance records match these filters. Missing attendance is not automatically 100% or Absent.</Notice>}
    <Pager pagination={result.data?.pagination} busy={result.loading} onPage={page => setFilters(f => ({ ...f, page }))} />
    {history !== null && <HistoryDialog key={history} record={history} onClose={() => setHistory(null)} />}
  </Card>;
}