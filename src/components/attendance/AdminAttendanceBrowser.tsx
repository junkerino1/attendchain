import { useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../../services/api';
import type { AttendanceRecord, Filters, Term } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { formatTermCode } from '../../config/academic';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { Modal } from '../common/Modal';
import { SelectField, TextField } from '../common/Field';
import { HistoryDialog, Notice, Pager, Status, time } from './AttendanceCommon';
import { StaffFlags } from './StaffFlags';
import { FacultySessions } from './FacultySessions';

export type AdminAttendanceMode = 'students' | 'classes' | 'tutors';
export function adminAttendanceWeeks(term?: Term) {
  if (!term) return [];
  const start = Date.parse(`${term.start_date}T00:00:00Z`);
  const end = Date.parse(`${term.end_date}T00:00:00Z`);
  if (!Number.isFinite(start) || !Number.isFinite(end) || end < start) return [];
  return Array.from({ length: Math.ceil((end - start + 86400000) / (7 * 86400000)) }, (_, index) => ({
    week: index + 1,
    from: new Date(start + index * 7 * 86400000).toISOString().slice(0, 10),
    to: new Date(Math.min(end, start + (index * 7 + 6) * 86400000)).toISOString().slice(0, 10),
  }));
}

type BrowseRow = { id: number; cells: ReactNode[]; action: string; open: () => void };
function BrowseTable({ columns, rows }: { columns: string[]; rows: BrowseRow[] }) {
  return <>
    <div className="hidden md:block overflow-x-auto"><table className="w-full text-sm text-left">
      <thead><tr className="border-b border-line text-ink-2">{columns.map(column => <th key={column} scope="col" className="p-3 font-medium">{column}</th>)}<th scope="col" className="p-3"><span className="sr-only">Actions</span></th></tr></thead>
      <tbody>{rows.map(row => <tr key={row.id} className="border-b border-line">{row.cells.map((cell, index) => <td key={index} className="p-3">{cell}</td>)}<td className="p-3 text-right"><Button variant="secondary" onClick={row.open}>{row.action}</Button></td></tr>)}</tbody>
    </table></div>
    <div className="md:hidden divide-y divide-line">{rows.map(row => <article key={row.id} className="py-4 space-y-2">{row.cells.map((cell, index) => <div key={index} className="text-sm"><span className="text-ink-2">{columns[index]}: </span>{cell}</div>)}<Button variant="secondary" onClick={row.open}>{row.action}</Button></article>)}</div>
  </>;
}

/** One hierarchy per route. Entity selection happens before any attendance detail request. */
export function AdminAttendanceBrowser({ mode }: { mode: AdminAttendanceMode }) {
  const [params, setParams] = useSearchParams();
  const [record, setRecord] = useState<AttendanceRecord | null>(null);
  const [history, setHistory] = useState<number | null>(null);
  const metadata = useAttendanceQuery('admin-attendance-terms', signal => api.attendance.sessions({ per_page: 1 }, signal));
  const terms = metadata.data?.terms ?? [];
  const termId = params.get('term') || String(terms.find(t => t.is_current)?.id ?? terms[0]?.id ?? '');
  const term = terms.find(t => String(t.id) === termId);
  const weeks = adminAttendanceWeeks(term);
  const weekValue = params.get('week') || 'all';
  const week = weeks.find(w => String(w.week) === weekValue);
  const valid = !!term && (weekValue === 'all' || !!week);
  const studentId = params.get('student') || '';
  const tutorId = params.get('tutor') || '';
  const courseId = params.get('course') || '';
  const classId = params.get('class') || '';
  const sessionId = Number(params.get('session')) || 0;
  const page = Number(params.get('page')) || 1;
  const search = params.get('search') || '';
  const recordsView = mode === 'students' && !!studentId && !!courseId;
  const sessionsView = mode !== 'students' && !!classId;
  const kind = mode === 'students' ? studentId ? 'courses' : 'students' : mode === 'tutors' && !tutorId ? 'tutors' : 'classes';
  const scope: Filters = { academic_term_id: termId, student_id: mode === 'students' ? studentId : '', tutor_id: tutorId, course_id: courseId,
    class_id: classId, ...(week ? { academic_week: week.week } : {}), page, per_page: 20, direction: 'asc' };
  const dates = { date_from: week?.from ?? term?.start_date, date_to: week?.to ?? term?.end_date };
  const directory = useAttendanceQuery(`admin-browse:${kind}:${JSON.stringify(scope)}:${search}:${valid}`, signal => valid && !recordsView && !sessionsView && !sessionId
    ? api.attendance.browse({ ...scope, kind, search }, signal) : Promise.resolve(null));
  const sessions = useAttendanceQuery(`admin-sessions:${JSON.stringify(scope)}:${valid}:${sessionId}`, signal => valid && sessionsView && !sessionId
    ? api.attendance.sessions(scope, signal) : Promise.resolve(null));
  const records = useAttendanceQuery(`admin-records:${JSON.stringify(scope)}:${valid}:${JSON.stringify(dates)}`, signal => valid && recordsView
    ? api.attendance.records({ ...scope, academic_week: undefined, ...dates, sort: 'date' }, signal) : Promise.resolve(null));
  // Facets stay available at every level without loading attendance details.
  const facets = useAttendanceQuery(`admin-tutor-options:${termId}:${valid}`, signal => valid
    ? api.attendance.browse({ kind: 'tutors', academic_term_id: termId, per_page: 1 }, signal) : Promise.resolve(null));
  const change = (values: Record<string, string>, clear: string[] = []) => {
    const next = new URLSearchParams(params);
    clear.forEach(key => next.delete(key));
    Object.entries(values).forEach(([key, value]) => value ? next.set(key, value) : next.delete(key));
    next.delete('page'); next.delete('search');
    setRecord(null); setHistory(null); setParams(next);
  };
  const selections = ['student', 'student_name', 'course', 'course_name', 'class', 'class_name', 'session'];
  const back = () => {
    if (sessionId) change({}, ['session']);
    else if (recordsView) change({}, ['course', 'course_name']);
    else if (studentId) change({}, ['student', 'student_name', 'course', 'course_name']);
    else if (classId) change({}, ['class', 'class_name', 'session']);
    else change({}, ['tutor', 'tutor_name']);
  };
  const title = sessionId ? 'Session attendance' : recordsView ? 'Attendance records' : sessionsView ? 'Weekly class sessions' : kind === 'courses' ? 'Courses' : kind === 'classes' ? 'Classes' : kind === 'tutors' ? 'Tutors' : 'Students';
  const selected = [params.get('student_name'), params.get('tutor_name'), params.get('course_name'), params.get('class_name')].filter(Boolean).join(' / ');
  const active = recordsView ? records : sessionsView ? sessions : directory;
  const hasActiveData = recordsView ? Boolean(records.data) : sessionsView ? Boolean(sessions.data) : Boolean(directory.data);
  const empty = recordsView ? records.data?.records.length === 0 : sessionsView ? sessions.data?.sessions.length === 0 : directory.data?.items.length === 0;
  const setPage = (value: number) => { const next = new URLSearchParams(params); next.set('page', String(value)); setParams(next); };
  const recordWeek = (date?: string) => weeks.find(w => date && date.slice(0, 10) >= w.from && date.slice(0, 10) <= w.to)?.week;

  return <div className="space-y-4">
    <Card title="Attendance filters"><div className="grid sm:grid-cols-3 gap-3">
      <SelectField label="Academic term" value={termId} onChange={e => change({ term: e.target.value }, [...selections, 'week', 'tutor', 'tutor_name'])}>
        {terms.map(t => <option key={t.id} value={t.id}>{formatTermCode(t.code)}</option>)}
      </SelectField>
      <SelectField label="Attendance week" value={weekValue} disabled={!term} onChange={e => change({ week: e.target.value }, ['session'])}>
        <option value="all">All weeks</option>{weeks.map(w => <option key={w.week} value={w.week}>Week {w.week} ({w.from} to {w.to})</option>)}
      </SelectField>
      <SelectField label="Tutor" value={tutorId} onChange={e => change({ tutor: e.target.value, tutor_name: facets.data?.tutors.find(t => String(t.id) === e.target.value)?.name ?? '' }, selections)}>
        <option value="">All tutors</option>{facets.data?.tutors.map(t => <option key={t.id} value={t.id}>{t.name}</option>)}
      </SelectField>
    </div></Card>
    {metadata.loading && !metadata.data && <LoadingIndicator compact label="Loading academic terms…" />}
    {metadata.error && <Notice error>{metadata.error}</Notice>}
    {facets.error && <Notice error>{facets.error}</Notice>}
    {metadata.data && !valid && <Notice>{term ? 'Choose a week within this semester.' : 'No authorised academic term is available for this selection.'}</Notice>}
    {(studentId || classId || sessionId || (mode === 'tutors' && tutorId)) && <div className="flex flex-wrap items-center gap-3"><Button variant="secondary" onClick={back}>Back</Button><p className="text-sm text-ink-2">{selected}</p></div>}
    {valid && sessionId > 0 ? <FacultySessions detailsOnly /> : valid && <Card title={title} subtitle={recordsView || sessionsView ? undefined : 'Choose an entry to view its attendance details.'} actions={<Button variant="secondary" onClick={active.reload} loading={active.loading} disabled={active.loading}>Refresh</Button>}>
      {!recordsView && !sessionsView && <TextField label={`Find ${kind}`} value={search} maxLength={100} onChange={e => { const next = new URLSearchParams(params); next.set('search', e.target.value); next.delete('page'); setParams(next); }} />}
      {active.loading && !hasActiveData && <LoadingIndicator compact label={`Loading ${title.toLowerCase()}…`} />}{active.error && <Notice error>{active.error}</Notice>}
      {!active.loading && !active.error && empty && <Notice>No {title.toLowerCase()} match this selection{week ? ` in Week ${week.week}` : ''}.</Notice>}
      {hasActiveData && <LoadingOverlay spinning={active.loading} label={`Loading ${title.toLowerCase()}…`}>
        {!recordsView && !sessionsView && directory.data && <BrowseTable columns={kind === 'classes' ? ['Class', 'Subject', 'Course and tutor'] : kind === 'students' ? ['Student', 'Student ID'] : kind === 'tutors' ? ['Tutor', 'Staff ID'] : ['Course', 'Course code']} rows={directory.data.items.map(item => ({ id: item.id,
          cells: [item.name, <span className="font-mono">{item.code}</span>, ...(kind === 'classes' ? [item.description] : [])], action: kind === 'students' ? 'View courses' : kind === 'courses' ? 'View attendance' : kind === 'tutors' ? 'View classes' : 'View sessions',
          open: () => change({ [kind === 'students' ? 'student' : kind === 'courses' ? 'course' : kind === 'tutors' ? 'tutor' : 'class']: String(item.id),
            [kind === 'students' ? 'student_name' : kind === 'courses' ? 'course_name' : kind === 'tutors' ? 'tutor_name' : 'class_name']: `${item.code} ${item.name}` }),
        }))} />}
        {sessionsView && sessions.data && <BrowseTable columns={['Week', 'Class date (Malaysia)', 'Class', 'Attendance', 'Verification']} rows={sessions.data.sessions.map(s => ({ id: s.session_id,
          cells: [`Week ${s.academic_week}`, time(s.starts_at), `${s.course_code} / ${s.class_code}`, <Status value={s.attendance_status} />, <Status value={s.verification_status} />],
          action: 'View roster', open: () => change({ session: String(s.session_id) }),
        }))} />}
        {recordsView && records.data && <BrowseTable columns={['Week', 'Class date (Malaysia)', 'Class', 'Attendance', 'Verification']} rows={records.data.records.map(r => ({ id: r.id,
          cells: [recordWeek(r.session_date) ? `Week ${recordWeek(r.session_date)}` : '--', time(r.starts_at), r.class_code, <Status value={r.outcome} />, <Status value={r.outcome === 'excused' ? 'not_required' : r.verification_status} />],
          action: 'Details', open: () => setRecord(r),
        }))} />}
      </LoadingOverlay>}
      <Pager pagination={recordsView ? records.data?.pagination : sessionsView ? sessions.data?.pagination : directory.data?.pagination} busy={active.loading} onPage={setPage} />
    </Card>}
    {record && <Modal isOpen onClose={() => setRecord(null)} title="Attendance details"><div className="space-y-3 text-sm">
      <p>{record.course_code} / {record.class_code} / Week {recordWeek(record.session_date) ?? '--'}</p><div className="flex gap-2"><Status value={record.outcome} /><Status value={record.outcome === 'excused' ? 'not_required' : record.verification_status} /></div>
      <p>Class: {time(record.starts_at)}</p><p>Check-in: {time(record.checked_in_at)}</p><p>Verified: {time(record.verified_at)}</p>
      <StaffFlags record={record} peers={records.data?.records} /><Button variant="secondary" onClick={() => { setHistory(record.id); setRecord(null); }}>Record history</Button>
    </div></Modal>}
    {history && <HistoryDialog record={history} onClose={() => setHistory(null)} />}
  </div>;
}
