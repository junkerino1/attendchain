/** Author: LIM SHEREEN (2509846) | Tutor session selection and genuine server credentials. */
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { SessionBrowser } from '../../components/attendance/SessionBrowser';
import { OpenAttendance } from '../../components/attendance/OpenAttendance';
import { TutorCredentials } from '../../components/attendance/TutorCredentials';
import { AttendanceActionDialog, type TutorAction } from '../../components/attendance/AttendanceActionDialog';
import { HistoryDialog, Notice, Status, time } from '../../components/attendance/AttendanceCommon';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { api } from '../../services/api';
import { serverNow } from '../../services/attendance';
import { useToast } from '../../context/ToastContext';
export const TutorAttendancePage = () => {
  const [params, setParams] = useSearchParams(); const id = Number(params.get('session')) || 0;
  const [action, setAction] = useState<TutorAction | null>(null); const [history, setHistory] = useState(false);
  const { showToast } = useToast();
  const detail = useAttendanceQuery(`tutor-session:${id}`, signal => id ? api.attendance.session(id, signal) : Promise.resolve(null), id ? 10000 : 0);
  const session = detail.data;
  const [clock, setClock] = useState(serverNow);
  useEffect(() => { const timer = setInterval(() => setClock(serverNow()), 1000); return () => clearInterval(timer); }, []);
  const remaining = session?.ends_at ? Math.max(0, Math.ceil((Date.parse(session.ends_at) - clock) / 1000)) : 0;
  function select(next: number, flagged?: boolean) { setAction(null); setHistory(false); if (flagged) { window.location.assign(`/tutor/session/roster?session=${next}&flagged=1`); return; } setParams({ session: String(next) }); }
  return <AppLayout heading="Class session"><Page title="Attendance session" actions={<Button href={`/tutor/session/roster${id ? `?session=${id}` : ''}`} variant="secondary">Attendance roster</Button>}>
    {id > 0 && <Card title={session ? `${session.course_code} · ${session.class_code}` : 'Session details'}>
      {detail.error && <Notice error>{detail.error}</Notice>}{detail.loading && !session && <LoadingIndicator compact label="Loading session…" />}
      {session && <LoadingOverlay spinning={detail.loading} label="Refreshing session…"><div className="space-y-4"><p>{session.course_name} · {session.tutor_name} · {session.venue_code ?? 'Venue unavailable'}</p>
        <p className="font-mono text-sm">{time(session.starts_at)} — {time(session.ends_at)} · Malaysia time</p>
        <div className="flex flex-wrap gap-2"><Status value={session.attendance_status} /><Status value={session.verification_status} />{session.window?.is_demonstration && <span className="text-sm">Synthetic demonstration evidence</span>}</div>
        <div className="flex flex-wrap items-center gap-2"><Button variant="secondary" href={`/tutor/session/roster?session=${id}&checked_in=1`}>{session.attendance_counts?.checked_in !== undefined ? `${session.attendance_counts.checked_in} checked in` : 'View checked-in students'}</Button>{(session.attendance_counts?.flagged ?? 0) > 0 && <Button variant="secondary" href={`/tutor/session/roster?session=${id}&flagged=1`}>{session.attendance_counts?.flagged} flagged</Button>}<span className="text-sm">{session.class_location?.configured ? `Geofence: ${session.class_location.radius_meters} m` : 'No venue GPS configured'}</span></div>
        <dl className="grid sm:grid-cols-2 gap-3 text-sm"><div><dt>Earliest opening</dt><dd>{time(session.earliest_open_at)}</dd></div><div><dt>First opened</dt><dd>{time(session.window?.first_opened_at)}</dd></div><div><dt>Late deadline</dt><dd>{time(session.window?.late_deadline_at)}</dd></div><div><dt>Correction deadline</dt><dd>{time(session.correction_deadline_at)}</dd></div></dl>
        {session.window?.state === 'open' && <p className="font-mono text-sm" aria-live="off">Attendance time remaining: {Math.floor(remaining / 60)}m {remaining % 60}s. Server expiry is authoritative.</p>}
        <>{session.capabilities.open && <OpenAttendance key={session.session_id} session={session} onOpened={() => { showToast('Attendance opened.'); detail.reload(); }} />}<div className="flex flex-wrap gap-2">
          {session.capabilities.close && <Button variant="secondary" onClick={() => setAction('close')}>Close attendance</Button>}
          {session.capabilities.review && <Button variant="secondary" onClick={() => setAction('review')}>Review suspension</Button>}
          {session.window && <Button variant="secondary" onClick={() => setHistory(true)}>Session history</Button>}
          <Button variant="ghost" loading={detail.loading} disabled={detail.loading} onClick={detail.reload}>Refresh details</Button>
        </div></>
        {!session.capabilities.open && !session.window && <Notice>Opening requires a valid assigned session between 15 minutes before class start and class end. Server decisions remain authoritative.</Notice>}
      </div></LoadingOverlay>}
    </Card>}
    {session?.capabilities.credentials && <TutorCredentials key={id} session={session} onChanged={detail.reload} />}
    <SessionBrowser selected={id} onSelect={select} todayOnly />
    {action && session && <AttendanceActionDialog action={action} session={session} onClose={() => setAction(null)} onDone={() => { setAction(null); detail.reload(); showToast('Attendance updated.'); }} />}
    {history && <HistoryDialog session={id} onClose={() => setHistory(false)} />}
  </Page></AppLayout>;
};