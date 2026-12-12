import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Chart as ChartJS, BarElement, CategoryScale, LinearScale, PointElement, LineElement, Tooltip, Legend,
} from 'chart.js';
import { Bar, Line } from 'react-chartjs-2';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { SelectField, TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { EmptyState } from '../../components/common/Primitives';
import { useTheme } from '../../context/ThemeContext';
import { api } from '../../services/api';
import type { Sessions } from '../../services/attendance';
import {
  buildAttendanceTrend, formatTrendDate, initialTrendRange, isTrendDate, trendPercentage,
  type TrendPeriod, type TrendRange, type TrendRecord,
} from '../../services/attendanceTrend';

ChartJS.register(BarElement, CategoryScale, LinearScale, PointElement, LineElement, Tooltip, Legend);

const periods = [{ id: 'day', label: 'Day' }, { id: 'week', label: 'Week' }, { id: 'month', label: 'Month' }] as const;
const pageSize = 100;
const maxPages = 30;
type Scope = NonNullable<Parameters<typeof api.getAnalytics>[0]>;

async function fetchTrendRecords(scope: Scope, classId: string, range: TrendRange, signal: AbortSignal) {
  const eligible: TrendRecord[] = [];
  const seen = new Set<number>();
  let total = 0;
  for (let page = 1; page === 1 || page <= Math.ceil(total / pageSize); page += 1) {
    const result = await api.attendance.records({
      ...scope, class_id: classId, date_from: range.from, date_to: range.to,
      verification_status: 'verified', sort: 'date', direction: 'asc', page, per_page: pageSize,
    }, signal);
    const count = result.pagination?.total;
    if (!Array.isArray(result.records) || !Number.isInteger(count) || count < 0
        || result.pagination.current_page !== page || (page > 1 && count !== total)) {
      throw new Error('Attendance records changed while loading. Apply the dates to try again.');
    }
    total = count;
    if (total > maxPages * pageSize) throw new Error('This range has more than 3,000 records. Choose fewer dates, a course, or a class.');
    for (const record of result.records) {
      if (seen.has(record.id)) throw new Error('Attendance records changed while loading. Apply the dates to try again.');
      seen.add(record.id);
      if (record.official_reportable === true && !record.demonstration) {
        const { session_date, attendance_status, outcome, official_reportable, verification_status, demonstration } = record;
        eligible.push({ session_date, attendance_status, outcome, official_reportable, verification_status, demonstration });
      }
    }
  }
  if (seen.size !== total) throw new Error('Attendance records changed while loading. Apply the dates to try again.');
  return eligible;
}

export function AttendanceTrendCard({ scope, term }: { scope: Scope; term?: { start_date?: string; end_date?: string } }) {
  const { isDark } = useTheme();
  const [params, setParams] = useSearchParams();
  const classId = params.get('class_id') ?? '';
  const requestedPeriod = params.get('period');
  const period: TrendPeriod = requestedPeriod === 'day' || requestedPeriod === 'month' ? requestedPeriod : 'week';
  const [range, setRange] = useState(() => initialTrendRange(term));
  const [draft, setDraft] = useState(range);
  const [classes, setClasses] = useState<NonNullable<Sessions['classes']>>([]);
  const [result, setResult] = useState<{ key: string; records?: TrendRecord[]; error?: string }>();
  const [requestVersion, setRequestVersion] = useState(0);
  const [rangeError, setRangeError] = useState('');
  const requestKey = JSON.stringify([scope, classId, range, requestVersion]);

  useEffect(() => {
    const controller = new AbortController();
    api.attendance.sessions({ per_page: 1 }, controller.signal)
      .then((data) => setClasses(Array.isArray(data.classes) ? data.classes : []))
      .catch(() => undefined);
    return () => controller.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    fetchTrendRecords(scope, classId, range, controller.signal)
      .then((records) => {
        if (!controller.signal.aborted) setResult({ key: requestKey, records });
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) setResult({
          key: requestKey, error: error instanceof Error ? error.message : 'Unable to load attendance.',
        });
      });
    return () => controller.abort();
  }, [scope, classId, range, requestKey]);

  const current = result?.key === requestKey ? result : undefined;
  const buckets = useMemo(() => current?.records ? buildAttendanceTrend(current.records, range, period) : [], [current, range, period]);
  const loggedDays = period === 'day' ? buckets.filter((bucket) => bucket.total > 0) : buckets;
  const hasAttendance = loggedDays.some((bucket) => bucket.total > 0);
  const selectedClasses = classes.filter((entry) => (!scope.academic_term_id || entry.academic_term_id === scope.academic_term_id)
    && (!scope.course_offering_id || entry.course_offering_id === scope.course_offering_id));
  const ink = isDark ? '#f2f2f3' : '#17181c';
  const late = isDark ? '#edb04a' : '#8f5600';
  const tick = isDark ? '#a7a9b1' : '#555862';
  const grid = isDark ? 'rgba(242, 242, 243, 0.08)' : 'rgba(23, 24, 28, 0.08)';

  const labels = loggedDays.map((bucket) => formatTrendDate(bucket.from, period === 'month'));
  const turnUpRates = loggedDays.map((bucket) => trendPercentage(bucket.attended, bucket.total));
  const lateRates = loggedDays.map((bucket) => trendPercentage(bucket.late, bucket.total));
  const options = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index' as const, intersect: false },
    plugins: {
      legend: { labels: { color: tick, font: { size: 12 } } },
      tooltip: {
        titleFont: { size: 13 }, bodyFont: { size: 12 }, footerFont: { size: 12 },
        callbacks: {
          footer: ([item]: { dataIndex: number }[]) => {
            if (!item) return '';
            const bucket = loggedDays[item.dataIndex];
            return `${bucket.attended} / ${bucket.total} attended · ${bucket.late} late`;
          },
        },
      },
    },
    scales: {
      y: { min: 0, max: 100, ticks: { color: tick, font: { size: 12 }, callback: (value: number | string) => `${value}%` }, grid: { color: grid } },
      x: { ticks: { color: tick, font: { size: 12 }, maxRotation: 0, maxTicksLimit: 10 }, grid: { display: false } },
    },
  };

  function updateParam(key: string, value: string) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    setParams(next, { replace: true });
  }

  return (
    <Card
      title="Attendance over time"
      subtitle="Turn-up and late rates from verified attendance"
      actions={<div className="segmented-bar" role="group" aria-label="Attendance period">
        {periods.map(({ id, label }) => (
          <button key={id} type="button" aria-pressed={period === id}
            className={`segmented-item ${period === id ? 'segmented-item-active' : ''}`}
            onClick={() => updateParam('period', id)}>{label}</button>
        ))}
      </div>}
    >
      <form className="grid gap-3 items-end sm:grid-cols-[minmax(0,2fr)_1fr_1fr_auto] mb-4" onSubmit={(event) => {
        event.preventDefault();
        if (!isTrendDate(draft.from) || !isTrendDate(draft.to) || draft.from > draft.to
            || Date.parse(draft.to) - Date.parse(draft.from) > 365 * 86400000) {
          setRangeError('Choose a valid date range of up to one year.');
          return;
        }
        setRangeError('');
        setRange(draft);
        setRequestVersion((version) => version + 1);
      }}>
        <SelectField label="Trend class" value={classId} onChange={(event) => updateParam('class_id', event.target.value)}>
          <option value="">All classes</option>
          {classId && !selectedClasses.some((entry) => String(entry.id) === classId) && <option value={classId}>Selected class</option>}
          {selectedClasses.map((entry) => <option key={entry.id} value={entry.id}>{entry.course_code} · {entry.class_code}</option>)}
        </SelectField>
        <TextField label="From" type="date" required value={draft.from} onChange={(event) => setDraft({ ...draft, from: event.target.value })} />
        <TextField label="To" type="date" required value={draft.to} onChange={(event) => setDraft({ ...draft, to: event.target.value })} />
        <Button type="submit" variant="secondary" loading={!current}>Apply dates</Button>
      </form>
      {rangeError && <p role="alert" className="t-callout text-attention">{rangeError}</p>}
      {!current ? <LoadingIndicator compact label="Loading verified attendance…" />
        : current.error ? <EmptyState title="Attendance trend unavailable" message={current.error} />
        : !hasAttendance ? <EmptyState title="No verified attendance" message="Choose another date range or class." />
        : <>

          {period === 'day' ? (
            <div className="overflow-x-auto" tabIndex={loggedDays.length > 10 ? 0 : undefined} aria-label="Daily chart">
              <div className="h-72" style={{ minWidth: loggedDays.length * 64 }}>
                <Bar role="img" aria-label="Turn-up and late rates on recorded class dates"
                  options={options} data={{
                    labels,
                    datasets: [
                      { label: 'Turn-up', data: turnUpRates, backgroundColor: ink, maxBarThickness: 40 },
                      { label: 'Late', data: lateRates, backgroundColor: late, maxBarThickness: 40 },
                    ],
                  }} />
              </div>
            </div>
          ) : (
            <div className="h-72">
              <Line role="img" aria-label="Turn-up and late rates by selected period"
                options={{ ...options, spanGaps: false }} data={{
                  labels,
                  datasets: [
                    { label: 'Turn-up', data: turnUpRates, borderColor: ink, backgroundColor: ink, borderWidth: 2, pointRadius: 3 },
                    { label: 'Late', data: lateRates, borderColor: late, backgroundColor: late, borderDash: [4, 4], borderWidth: 2, pointRadius: 3 },
                  ],
                }} />
            </div>
          )}
          <p className="t-caption text-ink-2 mt-3">
            Turn-up includes present and late. Approved excused leave is excluded. {period === 'day' ? 'Only dates with verified records are shown.' : 'Gaps mean no verified records.'}
          </p>
          <details key={period} open={period === 'day'} className="mt-3 border-t border-line pt-3">
            <summary className="cursor-pointer t-callout font-medium">{period === 'day' ? 'Daily totals' : 'View period totals'}</summary>
            <div className="overflow-x-auto">
              <table className="data-table">
                <thead><tr><th>{period === 'day' ? 'Date' : 'Period'}</th><th>Student-sessions</th><th>Turn-up</th><th>Late</th></tr></thead>
                <tbody>{loggedDays.map((bucket) => (
                  <tr key={bucket.from}>
                    <th scope="row">{formatTrendDate(bucket.from)}{bucket.to !== bucket.from ? ` – ${formatTrendDate(bucket.to)}` : ''}</th>
                    <td className="font-mono tabular-nums">{bucket.total}</td>
                    <td className="font-mono tabular-nums">{bucket.total ? `${trendPercentage(bucket.attended, bucket.total)}% (${bucket.attended}/${bucket.total})` : 'No data'}</td>
                    <td className="font-mono tabular-nums">{bucket.total ? `${trendPercentage(bucket.late, bucket.total)}% (${bucket.late}/${bucket.total})` : 'No data'}</td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
          </details>
        </>}
    </Card>
  );
}
