import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, type ClassTurnUpRow } from '../../services/api';
import { trendPercentage } from '../../services/attendanceTrend';
import type { SummaryRow } from '../../services/attendance';
import { Card } from '../../components/common/Card';
import { SelectField, TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { EmptyState } from '../../components/common/Primitives';

type Report = Awaited<ReturnType<typeof api.getClassTurnUp>>;
type Row = {
  id: number; offering: number; code: string; name: string; details: string; term: string;
  classes: number; students: number; total: number; present: number; late: number; absent: number; excused: number; rate: number;
};
const numeric = 'font-mono tabular-nums';
const linkClass = 'font-medium underline underline-offset-4 focus-visible:outline-focus';
const percent = (rate: number | null) => rate === null ? 'No data' : `${rate}%`;

function groupRows(rows: ClassTurnUpRow[], byCourse: boolean): Row[] {
  const groups = new Map<number, Row>();
  for (const item of rows) {
    const id = byCourse ? item.course_offering_id : item.class_id;
    const previous = groups.get(id);
    const row = previous ?? {
      id, offering: item.course_offering_id, code: item.course_code,
      name: byCourse ? item.course_name : item.class_code,
      details: byCourse ? item.faculty_code : [item.class_type, item.teacher_name].filter(Boolean).join(' · '),
      term: item.academic_term_code, classes: 0, students: 0,
      total: 0, present: 0, late: 0, absent: 0, excused: 0, rate: 0,
    };
    row.classes += 1;
    row.students += item.enrolled_students;
    row.total += item.present_count + item.late_count + item.absent_count;
    row.present += item.present_count;
    row.late += item.late_count;
    row.absent += item.absent_count;
    row.excused += item.excused_count ?? 0;
    row.rate = trendPercentage(row.present + row.late, row.total) ?? 0;
    groups.set(id, row);
  }
  return [...groups.values()].filter(row => row.total > 0);
}

export function AttendanceBreakdown({ byCourse = false, tutor = false }: { byCourse?: boolean; tutor?: boolean }) {
  const [params, setParams] = useSearchParams();
  const offering = params.get('course_offering_id') ?? '';
  const selected = params.get('class_id') ?? '';
  const term = params.get('academic_term_id') ?? '';
  const [options, setOptions] = useState<Awaited<ReturnType<typeof api.getAnalyticsFilters>>>();
  const [result, setResult] = useState<{ scope: string; report?: Report; failed?: boolean }>();
  const [search, setSearch] = useState('');
  const [sort, setSort] = useState('rate');
  const scope = `${term}:${offering}`;
  const live = api.isExternalBackendEnabled();

  useEffect(() => {
    if (!live) return;
    let active = true;
    api.getAnalyticsFilters().then((data) => { if (active) setOptions(data); }).catch(() => undefined);
    return () => { active = false; };
  }, [live]);

  useEffect(() => {
    if (!live) return;
    const controller = new AbortController();
    api.getClassTurnUp({
      course_offering_id: offering ? Number(offering) : undefined,
      academic_term_id: term ? Number(term) : undefined,
    }, controller.signal)
      .then((report) => { if (!controller.signal.aborted) setResult({ scope, report }); })
      .catch(() => { if (!controller.signal.aborted) setResult({ scope, failed: true }); });
    return () => controller.abort();
  }, [live, offering, term, scope]);

  const current = result?.scope === scope ? result : undefined;
  const report = current?.report;
  const incomplete = report && report.total > report.rows.length;
  const rows = groupRows(report?.rows ?? [], byCourse)
    .filter((row) => `${row.code} ${row.name} ${row.details} ${row.term}`.toLowerCase().includes(search.trim().toLowerCase()))
    .sort((a, b) => (sort === 'absences' ? b.absent - a.absent : sort === 'late' ? b.late - a.late : a.rate - b.rate) || a.code.localeCompare(b.code));
  const activeClass = !byCourse && !report?.demo ? rows.find((row) => String(row.id) === selected) : undefined;
  const route = tutor ? '/tutor/analytics/classes' : '/analytics/time-bands';

  function update(key: string, value: string) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key === 'academic_term_id') next.delete('course_offering_id');
    if (key !== 'class_id') next.delete('class_id');
    setParams(next, { replace: true });
  }

  return <>
    <Card title={byCourse ? 'Course attendance' : 'Class attendance'}
      subtitle="Verified student-sessions and attendance outcomes">
      <div className="grid sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-4">
        {Array.isArray(options?.terms) && <SelectField label="Academic term" value={term} onChange={(event) => update('academic_term_id', event.target.value)}>
          <option value="">All terms</option>
          {options.terms.map((entry) => <option key={entry.id} value={entry.id}>{entry.code}</option>)}
        </SelectField>}
        {Array.isArray(options?.course_offerings) && <SelectField label="Course offering" value={offering} onChange={(event) => update('course_offering_id', event.target.value)}>
          <option value="">All courses</option>
          {options.course_offerings.filter((entry) => !term || String(entry.academic_term_id) === term)
            .map((entry) => <option key={entry.id} value={entry.id}>{entry.offering_code}</option>)}
        </SelectField>}
        <TextField label={byCourse ? 'Find course' : 'Find class'} value={search} onChange={(event) => setSearch(event.target.value)} />
        <SelectField label="Sort by" value={sort} onChange={(event) => setSort(event.target.value)}>
          <option value="rate">Lowest turn-up first</option><option value="absences">Most absences</option><option value="late">Most late arrivals</option>
        </SelectField>
      </div>
      {!live || current?.failed ? <EmptyState title="Attendance report unavailable" message="Connect to the attendance service to view verified results." />
        : !current ? <LoadingIndicator compact label="Loading attendance…" />
        : incomplete ? <EmptyState title="Narrow the attendance report" message="Select a term or course to see complete totals." />
        : rows.length === 0 ? <EmptyState title="No matching attendance" message="Try a different search or scope." />
        : <>
          {report?.demo && <p className="t-callout text-ink-2">Sample attendance data.</p>}
          <div className="overflow-x-auto">
            <table className="data-table">
              <thead><tr>
                <th>{byCourse ? 'Course' : 'Class'}</th><th>{byCourse ? 'Classes' : 'Students counted'}</th><th>Student-sessions</th>
                <th>Present</th><th>Late</th><th>Absent</th><th>Excused</th><th>Turn-up</th>
                <th><span className="sr-only">Details</span></th>
              </tr></thead>
              <tbody>{rows.map((row) => <tr key={row.id}>
                <th scope="row">
                  <span className={numeric}>{row.code}{!byCourse && ` · ${row.name}`}</span>
                  <span className="block t-caption font-normal text-ink-2">{[byCourse ? row.name : row.details, row.term].filter(Boolean).join(' · ')}</span>
                </th>
                <td className={numeric}>{byCourse ? row.classes : row.students}</td>
                <td className={numeric}>{row.total}</td>
                <td className={numeric}>{row.present}</td>
                <td className={numeric}>{row.late}</td>
                <td className={numeric}>{row.absent}</td>
                <td className={numeric}>{row.excused}</td>
                <td className={numeric}>{percent(row.rate)}</td>
                <td>
                  {byCourse ? <Link className={linkClass} to={`${route}?course_offering_id=${row.offering}`} aria-label={`View classes for ${row.code}`}>View classes</Link>
                    : !report?.demo && <Link className={linkClass} to={`${route}?${new URLSearchParams({ ...(offering ? { course_offering_id: offering } : {}), ...(term ? { academic_term_id: term } : {}), class_id: String(row.id) })}#class-students`} aria-label={`View students for ${row.code} ${row.name}`}>View students</Link>}
                </td>
              </tr>)}</tbody>
            </table>
          </div>
        </>}
    </Card>
    {activeClass && !incomplete && <ClassStudents key={activeClass.id} row={activeClass} tutor={tutor} />}
  </>;
}

function ClassStudents({ row, tutor }: { row: Row; tutor: boolean }) {
  const [result, setResult] = useState<{ rows?: SummaryRow[]; error?: string }>();
  const [search, setSearch] = useState('');
  const panel = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (window.location.hash === '#class-students') panel.current?.scrollIntoView({ block: 'start' });
  }, []);
  useEffect(() => {
    const controller = new AbortController();
    api.attendance.summary({ class_id: row.id, official_only: 1, limit: 500 }, controller.signal)
      .then((data) => {
        if (controller.signal.aborted) return;
        if (!Array.isArray(data.records) || data.pagination?.truncated !== false) {
          setResult({ error: 'The complete student list could not be loaded.' });
          return;
        }
        setResult({ rows: data.records });
      })
      .catch(() => { if (!controller.signal.aborted) setResult({ error: 'Student attendance is currently unavailable.' }); });
    return () => controller.abort();
  }, [row.id]);

  const students = new Map<number, SummaryRow>();
  for (const entry of result?.rows ?? []) {
    if (entry.demonstration_records > 0 || entry.total_sessions < 1) continue;
    const previous = students.get(entry.student_id);
    if (!previous) { students.set(entry.student_id, { ...entry }); continue; }
    previous.total_sessions += entry.total_sessions;
    previous.present_count += entry.present_count;
    previous.late_count += entry.late_count;
    previous.absent_count += entry.absent_count;
    previous.excused_count += entry.excused_count;
  }
  const rate = (entry: SummaryRow) => trendPercentage(entry.present_count + entry.late_count, entry.present_count + entry.late_count + entry.absent_count);
  const matches = [...students.values()]
    .filter((entry) => `${entry.student_name} ${entry.student_number}`.toLowerCase().includes(search.trim().toLowerCase()))
    .sort((a, b) => (rate(a) ?? 0) - (rate(b) ?? 0) || a.student_name.localeCompare(b.student_name));

  return <div ref={panel} id="class-students" className="scroll-mt-24"><Card title={`Student attendance · ${row.code} ${row.name}`}
    actions={<Link className={linkClass} to={`${tutor ? '/tutor/analytics' : '/analytics'}?course_offering_id=${row.offering}&class_id=${row.id}`}>View class trend</Link>}>
    <div className="max-w-sm mb-4"><TextField label="Find student" value={search} onChange={(event) => setSearch(event.target.value)} /></div>
    {!result ? <LoadingIndicator compact label="Loading students…" />
      : result.error ? <EmptyState title="Student attendance unavailable" message={result.error} />
      : matches.length === 0 ? <EmptyState title="No matching students" message="Search by student name or number." />
      : <div className="overflow-x-auto"><table className="data-table">
        <thead><tr><th>Student</th><th>Verified sessions</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th><th>Turn-up</th></tr></thead>
        <tbody>{matches.map((entry) => <tr key={entry.student_id}>
          <th scope="row">{entry.student_name}<span className={`block t-caption font-normal ${numeric}`}>{entry.student_number}</span></th>
          <td className={numeric}>{entry.total_sessions}</td><td className={numeric}>{entry.present_count}</td>
          <td className={numeric}>{entry.late_count}</td><td className={numeric}>{entry.absent_count}</td>
          <td className={numeric}>{entry.excused_count}</td><td className={numeric}>{percent(rate(entry))}</td>
        </tr>)}</tbody>
      </table></div>}
  </Card></div>;
}
