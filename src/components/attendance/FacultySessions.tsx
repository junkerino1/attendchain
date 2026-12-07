/** Author: LIM SHEREEN (2509846) | Faculty-scoped read-only attendance sessions, roster and history. */
import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { SessionBrowser } from './SessionBrowser';
import { HistoryDialog, Notice, Pager, RecordFilters, Status, time } from './AttendanceCommon';
import { api } from '../../services/api';
import type { Filters } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
export function FacultySessions() {
  const [params, setParams] = useSearchParams(); const id = Number(params.get('session')) || 0;
  const [filters, setFilters] = useState<Filters>({ page: 1 });
  const [history, setHistory] = useState<{ record?: number; session?: number } | null>(null);
  const detail = useAttendanceQuery(`faculty-session:${id}`, signal => id ? api.attendance.session(id, signal) : Promise.resolve(null));
  const roster = useAttendanceQuery(`faculty-roster:${id}:${detail.data?.window?.id ?? 0}:${JSON.stringify(filters)}`, signal => id && detail.data?.window ? api.attendance.roster(id, filters, signal) : Promise.resolve(null));
  return <>
    <Notice>Faculty-scoped attendance is read-only. Administrative verification and correction permissions have not been granted.</Notice>
    {id > 0 && <Card title={detail.data ? `${detail.data.course_code} · ${detail.data.class_code}` : 'Session details'} actions={<Button variant="secondary" onClick={() => { detail.reload(); roster.reload(); }}>Refresh details</Button>}>
      {detail.error && <Notice error>{detail.error}</Notice>}{roster.error && <Notice error>{roster.error}</Notice>}
      {detail.loading && !detail.data && <Notice>Loading faculty-scoped session…</Notice>}
      {detail.data && <div className="space-y-4"><p>{detail.data.course_name} · {detail.data.tutor_name} · {detail.data.venue_code ?? 'Venue unavailable'}</p><p className="text-sm font-mono">{time(detail.data.starts_at)} — {time(detail.data.ends_at)}</p><div className="flex gap-2"><Status value={detail.data.attendance_status} /><Status value={detail.data.verification_status} /></div>
        {detail.data.window ? <Button variant="secondary" onClick={() => setHistory({ session: id })}>Session history</Button> : <Notice>Attendance Not Recorded. No attendance window or absence was fabricated.</Notice>}
        {detail.data.window && <><RecordFilters filters={filters} onChange={setFilters} /><div className="space-y-3">{roster.data?.records.map(record => <article key={record.id} className="border border-line rounded-lg p-3 space-y-2"><strong>{record.student_name} · {record.student_number}</strong><div className="flex gap-2"><Status value={record.outcome} /><Status value={record.verification_status} /></div><p className="text-sm">{record.recording_method ?? 'Not recorded'} · {time(record.checked_in_at)}{record.demonstration?.synthetic ? ' · Demonstration data' : ''}</p><Button variant="secondary" onClick={() => setHistory({ record: record.id })}>Record history</Button></article>)}</div><Pager pagination={roster.data?.pagination} onPage={page => setFilters(f => ({ ...f, page }))} busy={roster.loading} /></>}
      </div>}
    </Card>}
    <SessionBrowser selected={id} onSelect={next => { setFilters({ page: 1 }); setParams({ session: String(next) }); }} />
    {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
  </>;
}