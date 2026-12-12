/** Compact tutor roster with session-scoped records and progressive disclosure. */
import { canSelectForVerification, loadVerificationSelection } from '../../services/rosterVerification';
import { useEffect, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { SelectField } from '../../components/common/Field';
import { FlagFilter } from '../../components/attendance/StaffFlags';
import { SessionBrowser } from '../../components/attendance/SessionBrowser';
import { RosterSubjectBrowser } from '../../components/attendance/RosterSubjectBrowser';
import { RosterStudentTable } from '../../components/attendance/RosterStudentTable';
import { AttendanceActionDialog, type TutorAction } from '../../components/attendance/AttendanceActionDialog';
import { HistoryDialog, Notice, Pager, RecordFilters, Status, time } from '../../components/attendance/AttendanceCommon';
import { api } from '../../services/api';
import type { AttendanceRecord, Filters } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { useToast } from '../../context/ToastContext';

export const TutorRosterPage = () => {
  const [params, setParams] = useSearchParams();
  const id = Number(params.get('session')) || 0;
  const courseId = Number(params.get('course')) || 0;
  const flaggedParam = params.get('flagged') === '1';
  const checkedInParam = params.get('checked_in') === '1';
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 20, sort: 'student', direction: 'asc', ...(flaggedParam ? { flagged: 1 } : {}), ...(checkedInParam ? { checked_in: 1 } : {}) });
  const [action, setAction] = useState<{ type: TutorAction; record?: AttendanceRecord; selection?: AttendanceRecord[] } | null>(null);
  const [selected, setSelected] = useState<Map<number, AttendanceRecord>>(new Map());
  const [allMatching, setAllMatching] = useState(false);
  const [selectingAll, setSelectingAll] = useState(false);
  const [selectionError, setSelectionError] = useState('');
  const selectionRequest = useRef<AbortController | null>(null);
  const [history, setHistory] = useState<{ record?: number; session?: number } | null>(null);
  const { showToast } = useToast();
  useEffect(() => { setFilters(current => ({ ...current, flagged: flaggedParam ? 1 : undefined, checked_in: checkedInParam ? 1 : undefined, page: 1 })); }, [id, flaggedParam, checkedInParam]);
  const detail = useAttendanceQuery(`roster-detail:${id}`, signal => id ? api.attendance.session(id, signal) : Promise.resolve(null), id ? 10000 : 0);
  const session = detail.data;
  const roster = useAttendanceQuery(`roster:${id}:${session?.window?.id ?? 0}:${JSON.stringify(filters)}`, signal => id && session?.window ? api.attendance.roster(id, filters, signal) : Promise.resolve(null), session?.attendance_status === 'open' ? 10000 : 0);
  const selectionScope = JSON.stringify({ ...filters, page: undefined, per_page: undefined });
  useEffect(() => {
    selectionRequest.current?.abort(); setSelected(new Map()); setAllMatching(false); setSelectingAll(false); setSelectionError('');
    return () => selectionRequest.current?.abort();
  }, [id, selectionScope]);
  useEffect(() => {
    if (!roster.data) return;
    setSelected(previous => {
      const next = new Map(previous);
      for (const record of roster.data?.records ?? []) {
        if (!canSelectForVerification(record) || next.get(record.id)?.version !== record.version) next.delete(record.id);
      }
      return next.size === previous.size ? previous : next;
    });
  }, [roster.data]);
  async function selectAll(checked: boolean) {
    selectionRequest.current?.abort();
    if (!checked) { setSelected(new Map()); setAllMatching(false); setSelectingAll(false); return; }
    const controller = new AbortController(); selectionRequest.current = controller;
    setSelectingAll(true); setSelectionError('');
    try {
      const rows = await loadVerificationSelection((page, signal) => api.attendance.roster(id, { ...filters, ...page }, signal), controller.signal);
      if (!controller.signal.aborted) { setSelected(new Map(rows.map(record => [record.id, record]))); setAllMatching(rows.length > 0); }
    } catch (error) { if (!controller.signal.aborted) setSelectionError(error instanceof Error ? error.message : 'Unable to select students.'); }
    finally { if (!controller.signal.aborted) setSelectingAll(false); }
  }
  const selectable = (roster.data?.records ?? []).filter(canSelectForVerification);
  const allSelected = selected.size > 0 && (allMatching || (roster.data?.pagination.last_page === 1 && selectable.length > 0 && selectable.every(record => selected.has(record.id))));
  const toggleStudent = (record: AttendanceRecord, checked: boolean) => {
    setAllMatching(false); setSelectionError('');
    setSelected(previous => { const next = new Map(previous); if (checked && canSelectForVerification(record)) next.set(record.id, record); else next.delete(record.id); return next; });
  };
  const refresh = () => { detail.reload(); roster.reload(); };
  const setFlagged = (value: boolean) => setParams(previous => { const next = new URLSearchParams(previous); if (value) next.set('flagged', '1'); else next.delete('flagged'); return next; });
  function setView(value: string) {
    setFilters(current => ({ ...current, page: 1 }));
    setParams(previous => { const next = new URLSearchParams(previous); next.delete('flagged'); next.delete('checked_in'); if (value === 'flagged') next.set('flagged', '1'); if (value === 'checked_in') next.set('checked_in', '1'); return next; });
  }

  return <AppLayout heading="Attendance roster"><Page title="Attendance roster" actions={<Button href={`/tutor/session${id ? `?session=${id}` : ''}`} variant="secondary">Check-in code</Button>}>
    {!id && !courseId && <RosterSubjectBrowser onSelect={course => setParams({ course: String(course) })} />}
    {(id > 0 || courseId > 0) && <div className="flex flex-wrap gap-2 mb-4"><Button variant="ghost" onClick={() => setParams({})}>All subjects</Button>{id > 0 && (courseId || session?.course_id) && <Button variant="ghost" onClick={() => setParams({ course: String(courseId || session?.course_id) })}>Subject sessions</Button>}</div>}
    {!id && courseId > 0 && <SessionBrowser key={courseId} courseId={courseId} onSelect={(next, flagged) => { setFilters({ page: 1, per_page: 20, sort: 'student', direction: 'asc', ...(flagged ? { flagged: 1 } : {}) }); setParams({ course: String(courseId), session: String(next), ...(flagged ? { flagged: '1' } : {}) }); }} />}
    {id > 0 && <Card title={session ? `${session.course_code} - ${session.class_code}` : 'Session roster'} subtitle={session ? `${time(session.starts_at)} - ${session.venue_code ?? 'Venue unavailable'}` : undefined} actions={<Button variant="secondary" onClick={refresh} loading={detail.loading || roster.loading} disabled={detail.loading || roster.loading}>Refresh</Button>}>
      {detail.error && <Notice error>{detail.error}</Notice>}{roster.error && <Notice error>{roster.error}</Notice>}
      {detail.loading && !session && <LoadingIndicator compact label="Loading session…" />}
      {session && <>
        <div className="flex flex-wrap items-center gap-3 mb-4"><Status value={session.attendance_status} /><Status value={session.verification_status} />{session.attendance_counts && <p className="text-sm text-ink-2"><span className="font-mono text-ink">{session.attendance_counts.total}</span> students{session.attendance_counts.checked_in !== undefined ? ` - ${session.attendance_counts.checked_in} checked in` : ''}</p>}{session.window?.is_demonstration && <span className="text-xs text-ink-2">Demonstration data</span>}</div>
        <div className="flex flex-wrap items-end justify-between gap-3 mb-4">
          <div className="w-full sm:w-56"><SelectField label="Show students" value={checkedInParam ? 'checked_in' : flaggedParam ? 'flagged' : 'all'} onChange={event => setView(event.target.value)}><option value="all">All students</option><option value="checked_in">Checked-in students</option><option value="flagged">Flagged students</option></SelectField></div>
          <div className="flex flex-wrap gap-2">
            {session.capabilities.manual && (!session.window || roster.data?.records.some(record => record.outcome === null)) && <Button variant="secondary" onClick={() => setAction({ type: 'manual' })}>Record manually</Button>}
            {session.capabilities.finalize && <Button variant="secondary" onClick={() => setAction({ type: 'finalize' })}>Finalise roster</Button>}
            {session.capabilities.close && <Button variant="secondary" onClick={() => setAction({ type: 'close' })}>Close attendance</Button>}
            {session.capabilities.review && <Button variant="secondary" onClick={() => setAction({ type: 'review' })}>Review suspension</Button>}
            {session.capabilities.verify && <Button variant={selected.size ? 'primary' : 'secondary'} disabled={selected.size === 0 || selectingAll || roster.loading} onClick={() => setAction({ type: 'bulk', selection: [...selected.values()] })}>Verify roster{selected.size > 0 ? ` (${selected.size} selected)` : ''}</Button>}
          </div>
        </div>
        <details className="text-sm mb-4 border-b border-line pb-3"><summary>Filters</summary><div className="mt-3"><RecordFilters filters={filters} onChange={setFilters} /><FlagFilter flagged={filters.flagged === 1} onChange={setFlagged} /></div></details>
        {session.window && <>
          {roster.loading && !roster.data && <LoadingIndicator compact label="Loading students…" />}
          {selectionError && <Notice error>{selectionError}</Notice>}{selectingAll && <Notice>Selecting pending students...</Notice>}
          <LoadingOverlay spinning={roster.loading && Boolean(roster.data)} label="Loading students…">
            <RosterStudentTable selection={session.capabilities.verify ? { ids: new Set(selected.keys()), all: allSelected, disabled: selectingAll || roster.loading || Boolean(action) || session.attendance_counts?.pending === 0, onToggle: toggleStudent, onAll: checked => void selectAll(checked) } : undefined} records={roster.data?.records ?? []} capabilities={session.capabilities} onAction={(type, record) => setAction({ type, record })} onHistory={record => setHistory({ record })} />
          </LoadingOverlay>
          {!roster.loading && !roster.error && roster.data?.records.length === 0 && <Notice>{checkedInParam ? 'No students have checked in with these filters.' : flaggedParam ? 'No flagged students match these filters.' : 'No students match these filters.'}</Notice>}
          <Pager pagination={roster.data?.pagination} busy={roster.loading} onPage={page => setFilters(current => ({ ...current, page }))} />
        </>}
        {!session.window && <Notice>Attendance has not been recorded for this session yet.</Notice>}
        <details className="text-sm mt-3 border-t border-line pt-3"><summary>Session details</summary><dl className="grid sm:grid-cols-2 gap-3 mt-3"><div><dt className="text-ink-2">Correction deadline</dt><dd>{time(session.correction_deadline_at)}</dd></div><div><dt className="text-ink-2">Geofence</dt><dd>{session.class_location?.configured ? `${session.class_location.radius_meters} m` : 'No venue GPS configured'}</dd></div></dl>{session.window && <Button variant="ghost" onClick={() => setHistory({ session: id })}>Session history</Button>}</details>
      </>}
    </Card>}
    {action && session && <AttendanceActionDialog action={action.type} selectedRecords={action.selection} session={session} record={action.record} eligible={session.eligible_students ?? roster.data?.records.filter(record => record.outcome === null).map(record => ({ student_id: record.student_id, student_name: record.student_name ?? '', student_number: record.student_number ?? '' })) ?? []} onConflict={refresh} onClose={() => setAction(null)} onDone={() => { setSelected(new Map()); setAllMatching(false); setAction(null); refresh(); showToast('Attendance operation completed.'); }} />}
    {history && <HistoryDialog {...history} onClose={() => setHistory(null)} />}
  </Page></AppLayout>;
};
