/** Author: LIM SHEREEN (2509846) | Actual tutor roster, manual evidence, verification and corrections. */
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { FlagFilter, StaffFlags } from '../../components/attendance/StaffFlags';
import { SessionBrowser } from '../../components/attendance/SessionBrowser';
import { RosterSubjectBrowser } from '../../components/attendance/RosterSubjectBrowser';
import { AttendanceActionDialog, type TutorAction } from '../../components/attendance/AttendanceActionDialog';
import { HistoryDialog, Notice, Pager, RecordFilters, Status, time } from '../../components/attendance/AttendanceCommon';
import { api } from '../../services/api';
import type { AttendanceRecord, Filters } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { useToast } from '../../context/ToastContext';
export const TutorRosterPage = () => {
  const [params, setParams] = useSearchParams(); const id = Number(params.get('session')) || 0;
  const courseId = Number(params.get('course')) || 0;
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20, ...(params.get('flagged') === '1' ? { flagged: 1 } : {}) });
  const [action, setAction] = useState<{ type: TutorAction; record?: AttendanceRecord } | null>(null);
  const flaggedParam = params.get('flagged') === '1';
  useEffect(() => { setFilters(f => (f.flagged === 1) === flaggedParam ? f : { ...f, flagged: flaggedParam ? 1 : undefined, page: 1 }); }, [flaggedParam]);
  const [history, setHistory] = useState<{ record?: number; session?: number } | null>(null);
  const { showToast } = useToast();
  const detail = useAttendanceQuery(`roster-detail:${id}`, signal => id ? api.attendance.session(id, signal) : Promise.resolve(null), id ? 10000 : 0);
  const session = detail.data;
  const roster = useAttendanceQuery(`roster:${id}:${session?.window?.id ?? 0}:${JSON.stringify(filters)}`, signal => id && session?.window ? api.attendance.roster(id, filters, signal) : Promise.resolve(null), session?.attendance_status === 'open' ? 10000 : 0);
  const refresh = () => { detail.reload(); roster.reload(); };
  const setFlagged = (value: boolean) => { setFilters(f => ({ ...f, flagged: value ? 1 : undefined, page: 1 })); const next = new URLSearchParams(params); if (value) next.set('flagged', '1'); else next.delete('flagged'); setParams(next); };
  return <AppLayout heading="Attendance roster"><Page title="Attendance roster" actions={<Button href={`/tutor/session${id ? `?session=${id}` : ''}`} variant="secondary">Check-in code</Button>}>
    {!id && !courseId && <RosterSubjectBrowser onSelect={course => setParams({ course: String(course) })} />}
    {(id > 0 || courseId > 0) && <div className="flex flex-wrap gap-2 mb-4">
      <Button variant="secondary" onClick={() => setParams({})}>All subjects</Button>
      {id > 0 && (courseId || session?.course_id) && <Button variant="secondary" onClick={() => setParams({ course: String(courseId || session?.course_id) })}>Subject sessions</Button>}
    </div>}
    {!id && courseId > 0 && <SessionBrowser key={courseId} courseId={courseId} onSelect={(next, flagged) => { setFilters(f => ({ ...f, flagged: flagged ? 1 : undefined, page: 1 })); setParams({ course: String(courseId), session: String(next), ...(flagged ? { flagged: '1' } : {}) }); }} />}
    {id > 0 && <><Card title={session ? `${session.course_code} · ${session.class_code}` : 'Session roster'} actions={<Button variant="secondary" onClick={refresh} disabled={detail.loading || roster.loading}>Refresh roster</Button>}>
      {detail.error && <Notice error>{detail.error}</Notice>}{roster.error && <Notice error>{roster.error}</Notice>}{detail.loading && !session && <Notice>Loading session…</Notice>}
      {session && <div className="space-y-4"><p className="text-sm">{time(session.starts_at)} · {session.venue_code ?? 'Venue unavailable'} · Correction deadline {time(session.correction_deadline_at)}</p>
        <div className="flex flex-wrap gap-2"><Status value={session.attendance_status} /><Status value={session.verification_status} />{session.window?.is_demonstration && <Notice>Clearly labelled demonstration data; no blockchain anchoring is claimed.</Notice>}</div>
        {session.attendance_counts && <p className="text-sm font-mono">Roster {session.attendance_counts.total} · Present {session.attendance_counts.present} · Late {session.attendance_counts.late} · Absent {session.attendance_counts.absent} · Excused {session.attendance_counts.excused} · Pending {session.attendance_counts.pending}</p>}
        <div className="flex flex-wrap gap-2">{(session.attendance_counts?.flagged ?? 0) > 0 && <Button variant="secondary" onClick={() => setFlagged(true)}>{session.attendance_counts?.flagged} flagged</Button>}<span className="text-sm">{session.class_location?.configured ? `Geofence: ${session.class_location.radius_meters} m` : "No venue GPS configured"}</span>
          {session.capabilities.manual && (!session.window || roster.data?.records.some(r => r.outcome === null)) && <Button onClick={() => setAction({ type: 'manual' })}>Record attendance manually</Button>}
          {session.capabilities.finalize && <Button variant="secondary" onClick={() => setAction({ type: 'finalize' })}>Finalise manual roster</Button>}
          {session.capabilities.close && <Button variant="secondary" onClick={() => setAction({ type: 'close' })}>Close attendance</Button>}
          {session.capabilities.verify && (session.attendance_counts?.pending ?? 0) > 0 && <Button onClick={() => setAction({ type: 'bulk' })}>Verify full roster</Button>}
          {session.window && <Button variant="secondary" onClick={() => setHistory({ session: id })}>Session history</Button>}
        </div>
        {!session.capabilities.manual && <p className="text-sm text-ink-2">Manual recording/correction requires authorised tutor access and the scheduled end + 10 calendar-day period. Verification remains separate.</p>}
      </div>}
    </Card>
    <Card title="Attendance evidence" padding="p-4 sm:p-5">
      <RecordFilters filters={filters} onChange={setFilters} /><FlagFilter flagged={filters.flagged === 1} onChange={setFlagged} />
      {!session?.window && <Notice>No frozen roster exists. The authorised manual recording action uses actual eligible students and creates a roster on the server.</Notice>}
      <div className="mt-4 space-y-3">{roster.data?.records.map(record => <article key={record.id} className="border border-line rounded-lg p-4 space-y-3">
        <div className="flex flex-wrap justify-between gap-2"><div><strong>{record.student_name}</strong><p className="font-mono text-sm">{record.student_number}</p></div><div className="flex gap-2"><Status value={record.outcome} /><Status value={record.verification_status} /></div></div>
        <p className="text-sm text-ink-2">Method: {record.recording_method ?? 'Not recorded'} · Check-in: {time(record.checked_in_at)} · Verified: {time(record.verified_at)} · Record #{record.id}</p>
        <StaffFlags record={record} peers={roster.data?.records} /><div className="flex flex-wrap gap-2">
          {session?.capabilities.cancel && record.outcome !== null && <Button variant="secondary" onClick={() => setAction({ type: 'cancel', record })}>Cancel attendance</Button>}
          {session?.capabilities.manual && record.outcome === null && <Button variant="secondary" onClick={() => setAction({ type: 'manual', record })}>Record manually</Button>}
          {session?.capabilities.correct && record.outcome !== null && <Button variant="secondary" onClick={() => setAction({ type: 'correct', record })}>Correct outcome</Button>}
          {session?.capabilities.verify && record.verification_status === 'pending' && <Button onClick={() => setAction({ type: 'verify', record })}>Verify record</Button>}
          <Button variant="ghost" onClick={() => setHistory({ record: record.id })}>Record history</Button>
        </div>
      </article>)}</div>
      {roster.data?.records.length === 0 && <Notice>No records match these filters.</Notice>}
      <Pager pagination={roster.data?.pagination} busy={roster.loading} onPage={page => setFilters(f => ({ ...f, page }))} />
    </Card></>}
    {action && session && <AttendanceActionDialog action={action.type} session={session} record={action.record}
      eligible={session.eligible_students ?? roster.data?.records.filter(r => r.outcome === null).map(r => ({ student_id: r.student_id, student_name: r.student_name ?? '', student_number: r.student_number ?? '' })) ?? []}
      onConflict={refresh} onClose={() => setAction(null)} onDone={() => { setAction(null); refresh(); showToast('Attendance operation completed.'); }} />}
    {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
  </Page></AppLayout>;
};