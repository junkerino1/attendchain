import React, { useState, useEffect, useMemo } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { PopUpSelect } from '../../components/common/PopUpSelect';
import { Code, EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { INITIAL_ANALYTICS } from '../../data/mockData';
import { AnalyticsSummary } from '../../types';
import { useTheme } from '../../context/ThemeContext';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
} from 'chart.js';
import { Line } from 'react-chartjs-2';
import { useToast } from '../../context/ToastContext';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend);

type FilterOptions = Awaited<ReturnType<typeof api.getAnalyticsFilters>>;
type ExportStrategy = 'low_attendance' | 'turn_up' | 'leave_trends';

export const AnalyticsPage: React.FC = () => {
  const [analytics, setAnalytics] = useState<AnalyticsSummary>({ ...INITIAL_ANALYTICS, source: 'loading' });
  const [filterOptions, setFilterOptions] = useState<FilterOptions>({
    terms: [],
    faculties: [],
    course_offerings: [],
    tutors: [],
  });
  const [termId, setTermId] = useState('');
  const [facultyId, setFacultyId] = useState('');
  const [offeringId, setOfferingId] = useState('');
  const [tutorId, setTutorId] = useState('');
  const [showFilters, setShowFilters] = useState(false);
  const [exportStrategy, setExportStrategy] = useState<ExportStrategy>('low_attendance');
  const [exporting, setExporting] = useState(false);
  const { showToast } = useToast();
  const { isDark } = useTheme();

  useEffect(() => {
    if (!api.isExternalBackendEnabled()) return;
    api
      .getAnalyticsFilters()
      .then((opts) => {
        if (opts) setFilterOptions(opts);
      })
      .catch(() => undefined);
  }, []);

  const activeFilters = useMemo(() => {
    const f: NonNullable<Parameters<typeof api.getAnalytics>[0]> = {};
    if (termId) f.academic_term_id = Number(termId);
    if (facultyId) f.faculty_id = Number(facultyId);
    if (offeringId) f.course_offering_id = Number(offeringId);
    if (tutorId) f.tutor_id = Number(tutorId);
    return f;
  }, [termId, facultyId, offeringId, tutorId]);

  useEffect(() => {
    let current = true;
    setAnalytics((prev) => ({ ...prev, source: 'loading' }));
    api.getAnalytics(activeFilters).then((a) => {
      if (current && a && a.monthly_trend) setAnalytics(a);
    });
    return () => { current = false; };
  }, [activeFilters]);

  const filteredOfferings = useMemo(() => {
    if (!termId) return filterOptions.course_offerings;
    return filterOptions.course_offerings.filter(
      (co) => !co.academic_term_id || String(co.academic_term_id) === termId
    );
  }, [filterOptions.course_offerings, termId]);

  const handleTermChange = (nextTerm: string) => {
    setTermId(nextTerm);
    if (
      nextTerm &&
      offeringId &&
      !filterOptions.course_offerings.some(
        (co) => String(co.id) === offeringId && String(co.academic_term_id ?? '') === nextTerm
      )
    ) {
      setOfferingId('');
    }
  };

  const handleExportReport = async () => {
    if (!api.isExternalBackendEnabled()) {
      showToast('Export is currently unavailable.', 'error');
      return;
    }
    setExporting(true);
    try {
      const filename = await api.exportAnalyticsCsv(exportStrategy, activeFilters);
      showToast(`Exported ${filename}.`);
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to export report.', 'error');
    } finally {
      setExporting(false);
    }
  };

  const inkColor = isDark ? '#f2f2f3' : '#17181c';
  const lateColor = isDark ? '#edb04a' : '#8f5600';
  const tickColor = isDark ? '#a7a9b1' : '#555862';
  const gridColor = isDark ? 'rgba(242, 242, 243, 0.08)' : 'rgba(23, 24, 28, 0.08)';

  const chartData = {
    labels: analytics.monthly_trend.labels,
    datasets: [
      {
        label: 'Turn-up (%)',
        data: analytics.monthly_trend.turn_up,
        borderColor: inkColor,
        pointBackgroundColor: inkColor,
        backgroundColor: 'transparent',
        tension: 0.3,
        borderWidth: 2,
        pointRadius: 3,
      },
      {
        label: 'Late (%)',
        data: analytics.monthly_trend.late,
        borderColor: lateColor,
        pointBackgroundColor: lateColor,
        borderDash: [4, 4],
        tension: 0.3,
        borderWidth: 1.5,
        pointRadius: 2,
      },
    ],
  };

  const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'top' as const,
        labels: { color: tickColor, font: { size: 12 } },
      },
      tooltip: {
        backgroundColor: isDark ? '#1f2024' : '#17181c',
        titleColor: '#f2f2f3',
        bodyColor: '#f2f2f3',
        borderColor: isDark ? 'rgba(242, 242, 243, 0.2)' : 'rgba(23, 24, 28, 0.2)',
        borderWidth: 1,
      },
    },
    scales: {
      y: {
        min: 0,
        max: 100,
        ticks: { color: tickColor, font: { size: 12, family: "'IBM Plex Mono', monospace" } },
        grid: { color: gridColor },
      },
      x: {
        ticks: { color: tickColor, font: { size: 12, family: "'IBM Plex Sans Variable', sans-serif" } },
        grid: { color: gridColor },
      },
    },
  };

  const leaveTrends = analytics.leave_trends_summary;
  const hasFilters =
    filterOptions.terms.length > 0 ||
    filterOptions.faculties.length > 0 ||
    filterOptions.course_offerings.length > 0;

  return (
    <AppLayout heading="Analytics · Trend">
      <Page
        title="Analytics"
        description="Attendance rates and leave/replacement trends across courses."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {hasFilters && (
              <Button
                variant="ghost"
                size="sm"
                onClick={() => setShowFilters((open) => !open)}
                aria-expanded={showFilters}
              >
                {showFilters ? 'Hide filters' : 'Filters'}
              </Button>
            )}
            <PopUpSelect
              ariaLabel="Select CSV export report"
              value={exportStrategy}
              onChange={(val) => setExportStrategy(val as ExportStrategy)}
              size="sm"
              align="right"
              className="w-full sm:w-44"
              options={[
                { value: 'low_attendance', label: 'Low-attendance CSV' },
                { value: 'turn_up', label: 'Turn-up rates CSV' },
                { value: 'leave_trends', label: 'Leave trends CSV' },
              ]}
            />
            <Button
              variant="secondary"
              size="sm"
              className="w-full sm:w-auto"
              onClick={handleExportReport}
              disabled={exporting}
            >
              {exporting ? 'Exporting…' : 'Export report'}
            </Button>
          </div>
        }
      >
        {hasFilters && showFilters && (
          <Card title="Filter scope" subtitle={filterOptions.tutors.length ? "Narrow reports and exports by term, faculty, course, or tutor." : "Narrow attendance reports by term, faculty, or course."}>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <PopUpSelect
                ariaLabel="Filter by academic term"
                value={termId}
                onChange={handleTermChange}
                size="sm"
                options={[
                  { value: '', label: 'All terms' },
                  ...filterOptions.terms.map((t) => ({
                    value: String(t.id),
                    label: t.code,
                  })),
                ]}
              />
              <PopUpSelect
                ariaLabel="Filter by faculty"
                value={facultyId}
                onChange={setFacultyId}
                size="sm"
                options={[
                  { value: '', label: 'All faculties' },
                  ...filterOptions.faculties.map((f) => ({
                    value: String(f.id),
                    label: `${f.code} · ${f.name}`,
                  })),
                ]}
              />
              <PopUpSelect
                ariaLabel="Filter by course offering"
                value={offeringId}
                onChange={setOfferingId}
                size="sm"
                options={[
                  { value: '', label: 'All course offerings' },
                  ...filteredOfferings.map((co) => {
                    const courseCode = co.course?.code ?? co.course_code;
                    const courseName = co.course?.name ?? co.course_name;
                    return {
                      value: String(co.id),
                      label: courseCode ? `${co.offering_code} (${courseCode})` : co.offering_code,
                      detail: courseName,
                    };
                  }),
                ]}
              />
              {filterOptions.tutors.length > 0 && (
                <PopUpSelect
                  ariaLabel="Filter by tutor"
                  value={tutorId}
                  onChange={setTutorId}
                  size="sm"
                  options={[
                    { value: '', label: 'All tutors' },
                    ...filterOptions.tutors.map((tutor) => ({ value: String(tutor.id), label: tutor.name })),
                  ]}
                />
              )}
            </div>
          </Card>
        )}

        {analytics.source === 'demo' && <Card title="Demo data" subtitle="Sample attendance data is shown." children={null} />}
        {['loading', 'unavailable', 'empty'].includes(analytics.source ?? '') ? (
          <Card
            title={
              analytics.source === 'loading'
                ? 'Loading analytics'
                : analytics.source === 'empty'
                ? 'No attendance data'
                : 'Attendance analytics unavailable'
            }
            subtitle="Attendance results will appear once attendance records are available."
            children={null}
          />
        ) : (
          <>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <StatCard
                label="Faculty turn-up rate"
                value={`${analytics.overall_turn_up_rate}%`}
               />

              <StatCard
                label={`Below ${analytics.active_policy?.min_attendance_percentage ?? 80}% threshold`}
                value={`${analytics.barred_risk_students} students`}
                change="Watchlist"
                trend="down"
                hint="Senate Rule 4.2 threshold"
                to="/analytics/watchlist"
              />

              <StatCard
                label="Pending leave / replacement"
                value={`${analytics.pending_leave_requests} / ${analytics.pending_replacements}`}
                hint="Awaiting faculty admin review"
              />
            </div>

            <Card
              title={analytics.source === 'demo' ? 'Sample attendance trend' : 'Attendance by class'}
              subtitle={analytics.source === 'demo' ? 'Sample data' : 'Turn-up and late rates for each class'}
            >
              <div className="h-72 w-full">
                <Line data={chartData} options={chartOptions} />
              </div>
            </Card>
          </>
        )}

        {leaveTrends && (
          <Card
            title="Leave & class-replacement trends"
            subtitle={
              leaveTrends.data_status === 'demo'
                ? 'Sample leave and replacement summary'
                : 'Leave applications, quota usage, and class replacement requests'
            }
          >
            {leaveTrends.data_status === 'unavailable' ? (
              <EmptyState
                title="Leave trends unavailable"
                message="Leave and class-replacement aggregates cannot be shown for the current scope."
              />
            ) : leaveTrends.data_status === 'empty' ? (
              <EmptyState
                title="No leave or replacement requests"
                message="Submitted student leave applications and tutor class replacements will appear here."
              />
            ) : (
              <div className="space-y-5">
                <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                  <StatCard
                    label="Leave requests"
                    value={leaveTrends.total_leaves}
                    hint={`${leaveTrends.approved_leaves} approved · ${leaveTrends.pending_leaves} pending`}
                  />
                  <StatCard
                    label="Leave approval rate"
                    value={`${leaveTrends.approval_rate}%`}
                    hint={`${leaveTrends.rejected_leaves} rejected`}
                  />
                  <StatCard
                    label="Avg quota usage"
                    value={`${leaveTrends.avg_quota_utilization_pct}%`}
                    hint="Student annual allowance"
                  />
                  <StatCard
                    label="Class replacements"
                    value={leaveTrends.total_replacements}
                    hint={`${leaveTrends.approved_replacements} approved · ${leaveTrends.pending_replacements} pending`}
                  />
                </div>

                {leaveTrends.by_course.length > 0 && (
                  <>
                    <div className="md:hidden divide-y divide-line border border-line rounded-[var(--radius-control)]">
                      {leaveTrends.by_course.map((row) => (
                        <div key={row.course_offering_id} className="p-3.5 space-y-1.5">
                          <div className="flex items-center justify-between gap-2">
                            <Code className="font-medium text-ink">{row.course_code}</Code>
                            <Code className="text-[12px] text-ink-2 tabular-nums">{row.term_code}</Code>
                          </div>
                          <div className="t-caption text-ink-2">{row.course_name}</div>
                          <div className="flex flex-wrap gap-x-4 gap-y-1 t-caption font-mono tabular-nums text-ink-2 pt-1">
                            <span>
                              Leave: {row.leave_requests_total} ({row.leave_approved}/{row.leave_pending}/{row.leave_rejected})
                            </span>
                            <span>
                              Replace: {row.replacement_requests_total} ({row.replacement_approved}/{row.replacement_pending})
                            </span>
                          </div>
                        </div>
                      ))}
                    </div>

                    <div className="hidden md:block overflow-x-auto border border-line rounded-[var(--radius-control)]">
                      <table className="data-table">
                        <thead>
                          <tr>
                            <th>Course offering</th>
                            <th>Term</th>
                            <th>Leave (A / P / R)</th>
                            <th className="text-right">Replacements (A / P)</th>
                          </tr>
                        </thead>
                        <tbody>
                          {leaveTrends.by_course.map((row) => (
                            <tr key={row.course_offering_id}>
                              <td>
                                <Code className="font-medium text-ink">{row.course_code}</Code>
                                <div className="t-caption text-ink-2">{row.course_name}</div>
                              </td>
                              <td>
                                <Code className="text-ink-2 tabular-nums">{row.term_code}</Code>
                              </td>
                              <td className="font-mono text-[13px] tabular-nums text-ink-2">
                                {row.leave_requests_total} ({row.leave_approved} / {row.leave_pending} / {row.leave_rejected})
                              </td>
                              <td className="text-right font-mono text-[13px] tabular-nums text-ink-2">
                                {row.replacement_requests_total} ({row.replacement_approved} / {row.replacement_pending})
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </>
                )}
              </div>
            )}
          </Card>
        )}
      </Page>
    </AppLayout>
  );
};
