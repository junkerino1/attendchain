import { formatTermCode } from '../../config/academic';
/** Author: LIM SHEREEN (2509846) | One My Attendance page: complete Overview and scoped History. */
import { useEffect } from 'react';
import { Navigate, useLocation, useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { SelectField } from '../../components/common/Field';
import { Notice } from '../../components/attendance/AttendanceCommon';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { StudentAttendanceOverview } from '../../components/attendance/StudentAttendanceOverview';
import { StudentAttendanceHistory } from '../../components/attendance/StudentAttendanceHistory';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { api } from '../../services/api';
export const StudentAttendancePage = () => {
  const [params, setParams] = useSearchParams(); const history = params.get('tab') === 'history';
  const term = Number(params.get('academic_term_id')) || undefined;
  const result = useAttendanceQuery(`student-overview:${term ?? 'current'}`, signal => api.attendance.overview({ academic_term_id: term }, signal));
  useEffect(() => { if (params.has('flagged')) setParams(p => { const q = new URLSearchParams(p); q.delete('flagged'); return q; }, { replace: true }); }, [params, setParams]);
  useEffect(() => { if (!history && params.get('section') === 'trend' && result.data) document.getElementById('attendance-subjects')?.scrollIntoView({ block: 'nearest' }); }, [history, params, result.data]);
  function tab(next: 'overview' | 'history') { setParams(p => { const q = new URLSearchParams(p); q.delete('flagged'); if (next === 'history') q.set('tab', 'history'); else { q.delete('tab'); q.delete('record'); } q.delete('section'); return q; }); }
  return <AppLayout heading="My Attendance"><Page title="My Attendance" actions={<Button href="/student/check-in">Attendance Check-In</Button>}>
    <div className="flex flex-wrap gap-3 items-center justify-between"><div role="tablist" aria-label="My Attendance" className="segmented-bar">{(['overview', 'history'] as const).map(t => <button key={t} id={`attendance-${t}-tab`} role="tab" type="button" aria-selected={history === (t === 'history')} aria-controls={`attendance-${t}-panel`} className={`segmented-item min-h-11 ${history === (t === 'history') ? 'segmented-item-active' : ''}`} tabIndex={history === (t === 'history') ? 0 : -1} onKeyDown={e => { if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) { e.preventDefault(); const next = e.key === 'Home' ? 'overview' : e.key === 'End' ? 'history' : t === 'overview' ? 'history' : 'overview'; tab(next); document.getElementById('attendance-' + next + '-tab')?.focus(); } }} onClick={() => tab(t)}>{t === 'overview' ? 'Overview' : 'History'}</button>)}</div>
    <div className="w-full sm:w-64"><SelectField label="Academic term" value={term ?? result.data?.selected_term_id ?? ''} onChange={e => setParams(p => { const q = new URLSearchParams(p); q.set('academic_term_id', e.target.value); q.delete('course_id'); q.delete('history_week'); q.delete('date_from'); q.delete('date_to'); q.delete('record'); return q; })}>{result.data?.terms.map(t => <option key={t.id} value={t.id}>{formatTermCode(t.code)}</option>)}</SelectField></div></div>
    {result.error && <Notice error>{result.error}</Notice>}
    {result.loading && !result.data && <LoadingIndicator compact label="Loading your attendance…" />}
    <div role="tabpanel" id={`attendance-${history ? 'history' : 'overview'}-panel`} aria-labelledby={`attendance-${history ? 'history' : 'overview'}-tab`} className="space-y-5">
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading attendance…">
    {history ? <StudentAttendanceHistory key={term ?? result.data?.selected_term_id ?? 'all'} term={term ?? result.data?.selected_term_id ?? undefined} overview={result.data} /> : result.data && <StudentAttendanceOverview data={result.data} onSubject={id => setParams(p => { const q = new URLSearchParams(p); q.set('tab', 'history'); q.set('course_id', String(id)); if (result.data?.selected_term_id) q.set('academic_term_id', String(result.data.selected_term_id)); return q; })} />}
    </LoadingOverlay>
    </div>
  </Page></AppLayout>;
};
export function LegacyAttendanceRedirect({ history = false }: { history?: boolean }) {
  const location = useLocation(); const q = new URLSearchParams(location.search);
  q.delete('flagged');
  if (history) q.set('tab', 'history'); else { q.delete('tab'); q.set('section', 'trend'); }
  return <Navigate replace to={`/student/attendance?${q}${history ? location.hash : '#attendance-subjects'}`} />;
}
