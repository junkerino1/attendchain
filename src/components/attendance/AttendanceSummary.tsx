import { formatTermCode } from '../../config/academic';
/** Author: LIM SHEREEN (2509846) | M2 attendance metrics calculated by the backend, not M4 analytics. */
import { useState } from 'react';
import { api } from '../../services/api';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { SelectField, TextField } from '../common/Field';
import { Badge } from '../common/Badge';
import { Notice, rate } from './AttendanceCommon';
export function AttendanceSummary({ student = false, tutorId }: { student?: boolean; tutorId?: string }) {
  const [term, setTerm] = useState(''); const [search, setSearch] = useState('');
  const terms = useAttendanceQuery('summary-terms', signal => api.attendance.sessions({ per_page: 1 }, signal));
  const result = useAttendanceQuery(`summary:${term}:${tutorId}`, signal => api.attendance.summary({ academic_term_id: term, tutor_id: tutorId, limit: 500 }, signal));
  const rows = result.data?.records.filter(r => `${r.course_code} ${r.course_name} ${r.class_code} ${student ? '' : r.student_name + ' ' + r.student_number}`.toLowerCase().includes(search.toLowerCase())) ?? [];
  return <Card title="Official attendance summary" actions={<Button variant="secondary" loading={result.loading} disabled={result.loading} onClick={result.reload}>Refresh summary</Button>}>
    <Notice>Only ended, finalised, non-cancelled sessions with a fully Verified roster count. Late counts as attended. Approved excused leave is excluded from the attendance rate. No official denominator means no percentage.</Notice>
    <div className="grid sm:grid-cols-2 gap-3 my-4"><SelectField label="Summary academic term" value={term} onChange={e => setTerm(e.target.value)}><option value="">All authorised terms</option>{terms.data?.terms.map(t => <option key={t.id} value={t.id}>{formatTermCode(t.code)}{t.is_current ? ` · Week ${t.current_week}` : ''}</option>)}</SelectField><TextField label="Find summary" value={search} onChange={e => setSearch(e.target.value)} placeholder={student ? 'Course or class' : 'Student, course or class'} /></div>
    {result.loading && !result.data && <LoadingIndicator compact label="Loading official metrics…" />}{result.error && <Notice error>{result.error}</Notice>}
    {result.data?.pagination.truncated && <Notice>The server result is truncated. Narrow the academic term before relying on this summary.</Notice>}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading official metrics…">
      <div className="space-y-3">{rows.map(r => <article key={`${r.student_id}:${r.class_id}`} className="border border-line rounded-lg p-4 space-y-2">
        <div className="flex flex-wrap justify-between gap-2"><strong className="font-mono">{r.course_code} · {r.class_code}</strong><Badge variant={r.low_attendance ? 'danger' : 'neutral'}>{r.low_attendance ? 'Low attendance' : r.attendance_percentage == null ? 'No official data' : 'Official summary'}</Badge></div>
        <p>{r.course_name}{!student && ` · ${r.student_name} (${r.student_number})`}</p><p className="text-sm text-ink-2">{formatTermCode(r.academic_term_code)} · {r.teacher_name}</p>
        <dl className="grid grid-cols-2 lg:grid-cols-4 gap-3 text-sm"><div><dt>Attendance</dt><dd className={`font-mono ${r.low_attendance ? 'text-attention' : ''}`}>{rate(r.attendance_percentage)}</dd></div><div><dt>Punctuality</dt><dd className="font-mono">{rate(r.punctuality_percentage)}</dd></div><div><dt>Official sessions</dt><dd>{r.total_sessions}</dd></div><div><dt>Completed recorded sessions</dt><dd>{r.completed_sessions}</dd></div></dl>
        <p className="font-mono text-sm">Present {r.present_count} · Late {r.late_count} · Absent {r.absent_count} · Excused {r.excused_count}</p>
        <p className="text-sm text-ink-2">Pending/non-reportable {r.pending_verification_sessions} · Unrecorded sessions {r.unrecorded_sessions} · Demonstration records {r.demonstration_records}</p>
        {r.low_attendance && <p className="text-sm text-attention">Below the existing attendance threshold. This indicator comes from actual official attendance.</p>}
      </article>)}</div>
    </LoadingOverlay>
    {result.data && rows.length === 0 && <Notice>No official attendance summary matches this selection.</Notice>}
  </Card>;
}