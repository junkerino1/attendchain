import { sessionWeeks } from '../../services/sessionWeeks';
import { formatTermCode } from '../../config/academic';
/** Author: LIM SHEREEN (2509846) | Actual scoped academic sessions, never mock timetable data. */
import { useEffect, useState } from 'react';
import { api } from '../../services/api';
import type { Filters, Session, Sessions } from '../../services/attendance';
import { serverNow } from '../../services/attendance';
import { malaysiaDay, sessionDateFilters } from '../../services/attendanceSessionDate';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { SelectField, TextField } from '../common/Field';
import { Notice, Pager, Status, time } from './AttendanceCommon';
export function SessionBrowser({ selected, onSelect, todayOnly = false, courseId }: { selected?: number; onSelect: (id: number, flagged?: boolean) => void; todayOnly?: boolean; courseId?: number }) {
  const [filters, setFilters] = useState<Filters>({ page: 1, per_page: 10, direction: todayOnly ? 'asc' : 'desc' });
  const [today, setToday] = useState(() => malaysiaDay(serverNow()));
  useEffect(() => {
    if (!todayOnly) return;
    const timer = setInterval(() => setToday(malaysiaDay(serverNow())), 1000);
    return () => clearInterval(timer);
  }, [todayOnly]);
  useEffect(() => { setFilters(current => current.page === 1 ? current : { ...current, page: 1 }); }, [today]);
  const [options, setOptions] = useState<Pick<Sessions, 'terms' | 'classes'>>({ terms: [], classes: [] });
  const relevantTerms = courseId ? options.terms.filter(t => options.classes?.some(c => c.course_id === courseId && c.academic_term_id === t.id)) : options.terms;
  const defaultTerm = relevantTerms.find(t => t.is_current) ?? relevantTerms[0];
  const termId = filters.academic_term_id ?? (!todayOnly ? defaultTerm?.id : undefined);
  const selectedTerm = options.terms.find(t => String(t.id) === String(termId));
  const weeks = sessionWeeks(selectedTerm);
  const scopedFilters = { ...sessionDateFilters(filters, todayOnly, today), academic_term_id: termId || undefined, ...(courseId ? { course_id: courseId } : {}) };
  const hasFilters = Object.entries(filters).some(([key, value]) => !['page', 'per_page', 'direction'].includes(key) && value !== undefined && value !== '');
  const result = useAttendanceQuery(`sessions:${JSON.stringify(scopedFilters)}`, signal => api.attendance.sessions(scopedFilters, signal), todayOnly ? 30000 : 0);

  useEffect(() => { if (result.data) setOptions({ terms: result.data.terms, classes: result.data.classes }); }, [result.data]);
  const set = (key: string, value: string) => setFilters(f => ({ ...f, [key]: value, ...(['academic_term_id', 'academic_week'].includes(key) ? { date_from: undefined, date_to: undefined } : {}), ...(key === 'academic_term_id' ? { academic_week: undefined, class_id: undefined, course_id: undefined } : {}), page: 1 }));
  return <Card title={todayOnly ? "Today's classes" : "Class sessions"} subtitle={todayOnly ? `${today} - Malaysia time` : undefined} actions={<Button variant="secondary" onClick={result.reload} loading={result.loading} disabled={result.loading}>Refresh sessions</Button>}>
    {!todayOnly && <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-4">
      <SelectField label="Academic term" value={termId ?? ''} onChange={e => set('academic_term_id', e.target.value)}><option value="">All authorised terms</option>{options.terms.map(t => <option key={t.id} value={t.id}>{formatTermCode(t.code)}{t.is_current ? ` · Week ${t.current_week}` : t.current_week === 0 ? ' · Not started' : ''}</option>)}</SelectField>
      <SelectField label="Academic week" disabled={!selectedTerm} value={filters.academic_week ?? ''} onChange={e => set('academic_week', e.target.value)} hint={selectedTerm ? undefined : 'Select a term first.'}><option value="">All weeks</option>{weeks.map(week => <option key={week.week} value={week.week}>Week {week.week} ({week.from} to {week.to})</option>)}</SelectField>
      <TextField label="Find course or class" value={filters.search ?? ''} onChange={e => set('search', e.target.value)} />
      <SelectField label="Attendance window" value={filters.window_state ?? ''} onChange={e => set('window_state', e.target.value)}><option value="">All window states</option><option value="not_recorded">Not Recorded</option><option value="open">Open (including expired awaiting closure)</option><option value="closed">Closed</option><option value="suspended">Suspended</option></SelectField>
      <SelectField label="Session verification" value={filters.verification_status ?? ''} onChange={e => set('verification_status', e.target.value)}><option value="">All states</option><option value="pending">Pending</option><option value="verified">Verified</option><option value="not_recorded">Not Recorded</option></SelectField>
      <SelectField label="Teaching class" value={filters.class_id ?? ''} onChange={e => set('class_id', e.target.value)}><option value="">All authorised classes</option>{options.classes?.filter(c => (!courseId || c.course_id === courseId) && (!termId || c.academic_term_id === Number(termId))).map(c => <option key={c.id} value={c.id}>{c.course_code} · {c.class_code}</option>)}</SelectField>
      {!courseId && <SelectField label="Course" value={filters.course_id ?? ''} onChange={e => set('course_id', e.target.value)}><option value="">All authorised courses</option>{[...new Map(options.classes?.map(c => [c.course_id, c]) ?? []).values()].map(c => <option key={c.course_id} value={c.course_id}>{c.course_code} · {c.course_name}</option>)}</SelectField>}
      {!todayOnly && <TextField label="From date" type="date" value={filters.date_from ?? ''} onChange={e => set('date_from', e.target.value)} />}
      {!todayOnly && <TextField label="To date" type="date" value={filters.date_to ?? ''} onChange={e => set('date_to', e.target.value)} />}
      <SelectField label="Academic status" value={filters.academic_status ?? ''} onChange={e => set('academic_status', e.target.value)}><option value="">All academic statuses</option>{['scheduled', 'completed', 'cancelled', 'replacement'].map(s => <option key={s} value={s}>{s}</option>)}</SelectField>
      <SelectField label="Session order" value={filters.direction ?? 'desc'} onChange={e => set('direction', e.target.value)}><option value="desc">Latest scheduled first</option><option value="asc">Earliest scheduled first</option></SelectField>
    </div>}
    {result.error && <Notice error>{result.error}</Notice>}{result.loading && !result.data && <LoadingIndicator compact label="Loading your authorised sessions…" />}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading sessions…">
      <div className="space-y-3">{result.data?.sessions.map((session: Session) => <article key={session.session_id} className={`border rounded-lg p-4 ${selected === session.session_id ? 'border-ink' : 'border-line'}`}>
        <div className="flex flex-col sm:flex-row sm:justify-between gap-3">
          <div className="space-y-1 min-w-0"><strong className="font-mono">{session.course_code} · {session.class_code}</strong><p className="text-sm">{session.course_name}</p>
            <p className="text-sm text-ink-2">{time(session.starts_at)} — {time(session.ends_at)} · Malaysia time</p>
            <p className="text-sm text-ink-2">{formatTermCode(session.academic_term_code)} · Week {session.academic_week} · {session.academic_groups.map(g => g.label).join(', ')} · {session.venue_code ?? 'Venue unavailable'} · {session.tutor_name ?? 'Tutor unavailable'}</p>
            <div className="flex flex-wrap gap-2 pt-1">{(session.attendance_counts?.flagged ?? 0) > 0 && <Button variant="secondary" onClick={() => onSelect(session.session_id, true)}>{session.attendance_counts?.flagged} flagged</Button>}<span className="text-sm">{session.class_location?.configured ? `Geofence: ${session.class_location.radius_meters} m` : "No venue GPS configured"}</span><Status value={session.attendance_status} /><Status value={session.verification_status} />{session.replacement_for_session_id && <span className="text-sm">Replacement for #{session.replacement_for_session_id}</span>}{session.window?.is_demonstration && <span className="text-sm">Demonstration data</span>}</div>
          </div><Button onClick={() => onSelect(session.session_id)} variant={selected === session.session_id ? 'primary' : 'secondary'}>View session #{session.session_id}</Button>
        </div>
      </article>)}</div>
    </LoadingOverlay>
    {!result.loading && !result.error && result.data?.sessions.length === 0 && <div className="space-y-3">
      <Notice>{todayOnly ? hasFilters ? 'No classes match your filters for today.' : 'No classes scheduled for today.' : 'No sessions match these filters. Upcoming or ongoing sessions are never fabricated.'}</Notice>
      {todayOnly && <Button variant="secondary" href="/tutor/session/roster">Open attendance roster</Button>}
    </div>}
    <Pager pagination={result.data?.pagination} busy={result.loading} onPage={page => setFilters(f => ({ ...f, page }))} />
  </Card>;
}