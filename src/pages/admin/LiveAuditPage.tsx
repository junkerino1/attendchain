import { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import { Alert } from 'antd';
import { BarChartOutlined, DownloadOutlined, RightOutlined, SafetyCertificateOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { StatCard } from '../../components/common/StatCard';
import { EmptyState } from '../../components/common/Primitives';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { apiRequest } from '../../services/api';
import { actionUrl } from '../../services/portalOperations';

interface AuditLog {
  id: number;
  timestamp: string;
  action: string;
  module: string;
  actor?: { name: string };
  verification_status: string;
  summarize_message?: string;
}

interface AuditStats {
  total_logs: number;
  by_verification_status?: Record<string, number>;
}

const statusTone = (status?: string): 'success' | 'warning' | 'danger' | 'neutral' => {
  switch ((status ?? '').toLowerCase()) {
    case 'verified':
      return 'success';
    case 'unanchored':
    case 'pending':
      return 'warning';
    case 'tampered':
    case 'failed':
      return 'danger';
    default:
      return 'neutral';
  }
};

const statusLabel = (status?: string): string => {
  switch ((status ?? '').toLowerCase()) {
    case 'verified':
      return 'Verified';
    case 'unanchored':
    case 'pending':
      return 'Pending verification';
    case 'tampered':
    case 'failed':
      return 'Attention needed';
    default:
      return 'Recorded';
  }
};

const areaLabel = (module?: string): string => {
  switch ((module ?? '').toLowerCase()) {
    case 'users':
      return 'Accounts & parent access';
    case 'analytics':
      return 'Attendance analytics';
    case 'notifications':
      return 'Notifications';
    case 'leaves':
      return 'Leave management';
    case 'replacements':
      return 'Class replacements';
    case 'timetable':
      return 'Timetable';
    default:
      return module ? module.charAt(0).toUpperCase() + module.slice(1) : 'General';
  }
};

const formatDateTime = (iso?: string) => {
  if (!iso) return '—';
  const parsed = new Date(iso);
  return Number.isNaN(parsed.getTime()) ? iso : parsed.toLocaleString();
};

export function LiveAuditPage() {
  const { id } = useParams();
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<AuditLog[]>([]);
  const [pages, setPages] = useState(1);
  const [stats, setStats] = useState<AuditStats>();
  const [showSummary, setShowSummary] = useState(false);
  const [record, setRecord] = useState<AuditLog>();
  const [busy, setBusy] = useState(true);
  const [actionBusy, setActionBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState<{ tone: 'success' | 'warning' | 'danger' | 'neutral'; text: string }>();
  const [reload, setReload] = useState(0);

  useEffect(() => {
    setNotice(undefined);
  }, [id, page]);

  useEffect(() => {
    const request = new AbortController();
    setBusy(true);
    setError('');
    setRecord(undefined);
    setRows([]);

    const load = id
      ? apiRequest('/audit-logs/' + encodeURIComponent(id), { signal: request.signal })
          .then((r) => r.json())
          .then(({ data }) => {
            if (!request.signal.aborted) setRecord(data);
          })
      : apiRequest('/audit-logs?page=' + page, { signal: request.signal })
          .then((r) => r.json())
          .then(({ data }) => {
            if (request.signal.aborted) return;
            setRows(data?.items ?? []);
            setPages(data?.pagination?.last_page ?? 1);
          });

    load
      .catch((e) => {
        if (!request.signal.aborted) setError(e instanceof Error ? e.message : 'Unable to load activity records.');
      })
      .finally(() => {
        if (!request.signal.aborted) setBusy(false);
      });

    return () => request.abort();
  }, [id, page, reload]);

  async function toggleSummary() {
    if (showSummary) {
      setShowSummary(false);
      return;
    }
    setShowSummary(true);
    if (stats) return;
    try {
      const r = await apiRequest('/audit-logs/stats');
      const { data } = await r.json();
      if (data) setStats(data);
    } catch {
      setError('Unable to load activity summary right now.');
    }
  }

  async function apply(action: 'verify' | 'anchor' | 'summarize') {
    if (!record || actionBusy) return;
    setActionBusy(true);
    setError('');
    setNotice(undefined);
    try {
      const r = await apiRequest('/audit-logs/' + record.id + '/' + action, { method: 'POST' });
      const { data } = await r.json();
      const updated: AuditLog = action === 'verify' ? data.audit_log : data;
      setRecord(updated);
      if (action === 'verify') {
        const valid = Boolean(data.is_valid);
        const pending = !valid && updated?.verification_status === 'unanchored';
        setNotice({
          tone: valid ? 'success' : pending ? 'warning' : 'danger',
          text: valid
            ? 'Record integrity verified.'
            : pending
            ? 'Record is intact and waiting for final confirmation.'
            : 'Record integrity check found a discrepancy.',
        });
      } else if (action === 'anchor') {
        setNotice({ tone: 'success', text: 'Record verification proof saved.' });
      } else {
        setNotice({ tone: 'success', text: 'Record summary refreshed.' });
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to complete this action.');
    } finally {
      setActionBusy(false);
    }
  }

  async function verifyAllRecords() {
    if (actionBusy) return;
    setActionBusy(true);
    setError('');
    setNotice(undefined);
    try {
      const r = await apiRequest('/audit-logs/verify-chain');
      const { data } = await r.json();
      const valid = Boolean(data?.is_valid);
      const tampered = Number(data?.tampered_logs_count ?? 0);
      setNotice({
        tone: valid ? 'success' : tampered > 0 ? 'danger' : 'warning',
        text: valid
          ? 'All activity records passed integrity verification.'
          : tampered > 0
          ? 'One or more activity records require integrity review.'
          : 'Records are intact; some entries are pending final confirmation.',
      });
      setStats(undefined);
      setReload((n) => n + 1);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to verify activity records.');
    } finally {
      setActionBusy(false);
    }
  }

  const verifiedCount = stats?.by_verification_status?.verified ?? 0;
  const flaggedCount =
    (stats?.by_verification_status?.tampered ?? 0) + (stats?.by_verification_status?.failed ?? 0);
  const needsProof =
    record && ['unanchored', 'pending'].includes((record.verification_status ?? '').toLowerCase());

  return (
    <AppLayout heading="Activity log">
      <Page
        title={id ? `Activity record #${id}` : 'Activity log'}
        back={id ? { to: '/admin/ledger', label: 'Activity log' } : undefined}
        actions={
          !id && (
            <div className="flex flex-wrap items-center gap-2">
              <Button variant="ghost" size="sm" onClick={() => void toggleSummary()}>
                <BarChartOutlined aria-hidden />
                <span>{showSummary ? 'Hide summary' : 'View summary'}</span>
              </Button>
              <Button variant="secondary" size="sm" disabled={actionBusy || busy} onClick={() => void verifyAllRecords()}>
                <SafetyCertificateOutlined aria-hidden />
                <span>{actionBusy ? 'Verifying…' : 'Verify integrity'}</span>
              </Button>
              <Button variant="outline" size="sm" href={actionUrl('GET /audit-logs/export')}>
                <DownloadOutlined aria-hidden />
                <span>Export CSV</span>
              </Button>
            </div>
          )
        }
      >
        {error && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load activity records"
            description={error}
            action={
              <Button variant="outline" size="sm" onClick={() => setReload((n) => n + 1)}>
                Reload
              </Button>
            }
            className="!rounded-xl"
          />
        )}

        {notice && (
          <Alert
            type={
              notice.tone === 'success'
                ? 'success'
                : notice.tone === 'danger'
                ? 'error'
                : notice.tone === 'warning'
                ? 'warning'
                : 'info'
            }
            showIcon
            role="status"
            aria-live="polite"
            title={notice.tone === 'success' ? 'Verified' : notice.tone === 'danger' ? 'Attention' : 'Notice'}
            description={notice.text}
            className="!rounded-xl"
          />
        )}

        {!id && showSummary && stats && (
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <StatCard label="Total records" value={stats.total_logs.toLocaleString()} />
            <StatCard label="Verified" value={verifiedCount.toLocaleString()} />
            <StatCard
              label="Needs review"
              value={flaggedCount.toLocaleString()}
              trend={flaggedCount > 0 ? 'down' : undefined}
              change={flaggedCount > 0 ? 'Attention' : undefined}
            />
          </div>
        )}

        {busy && <LoadingIndicator label={id ? 'Loading record' : 'Loading activity log'} />}

        {record && id && (
          <Card
            title={record.action}
            subtitle={<span className="font-mono text-[13px] tabular-nums">{formatDateTime(record.timestamp)}</span>}
            actions={<Badge variant={statusTone(record.verification_status)}>{statusLabel(record.verification_status)}</Badge>}
          >
            <dl className="divide-y divide-line">
              {[
                { label: 'Performed by', value: record.actor?.name || 'Automated action' },
                { label: 'Area', value: areaLabel(record.module) },
                { label: 'Status', value: statusLabel(record.verification_status) },
                { label: 'Summary', value: record.summarize_message || 'No summary available yet.' },
              ].map(({ label, value }) => (
                <div key={label} className="grid gap-1 sm:grid-cols-[minmax(9rem,1fr)_3fr] py-2.5">
                  <dt className="t-callout text-ink-2">{label}</dt>
                  <dd className="min-w-0 t-body text-ink">{value}</dd>
                </div>
              ))}
            </dl>
            <div className="flex flex-col sm:flex-row sm:flex-wrap gap-2 pt-5 mt-4 border-t border-line [&>*]:w-full sm:[&>*]:w-auto">
              <Button variant="primary" size="md" disabled={actionBusy} onClick={() => void apply('verify')}>
                {actionBusy ? 'Working…' : 'Verify integrity'}
              </Button>
              {needsProof && (
                <Button variant="secondary" size="md" disabled={actionBusy} onClick={() => void apply('anchor')}>
                  Confirm record
                </Button>
              )}
              <Button variant="secondary" size="md" disabled={actionBusy} onClick={() => void apply('summarize')}>
                Refresh summary
              </Button>
            </div>
          </Card>
        )}

        {!id && !busy && !error && (
          <Card title="Recorded activity" padding="p-0">
            {!rows.length ? (
              <EmptyState
                title="No activity records yet"
                message="Completed administrative and account actions will appear here."
              />
            ) : (
              <>
                <ul className="divide-y divide-line">
                  {rows.map((row) => (
                    <li key={row.id}>
                      <Link
                        className="flex items-center justify-between gap-4 px-5 py-3.5 hover:bg-fill transition-colors"
                        to={'/admin/ledger/' + row.id}
                      >
                        <div className="min-w-0 flex-1">
                          <div className="t-body font-medium text-ink truncate">{row.action}</div>
                          <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-1 t-caption text-ink-2">
                            <span className="font-mono tabular-nums">{formatDateTime(row.timestamp)}</span>
                            <span>·</span>
                            <span>{row.actor?.name || 'Automated action'}</span>
                            <span>·</span>
                            <span>{areaLabel(row.module)}</span>
                          </div>
                        </div>
                        <div className="flex items-center gap-3 shrink-0">
                          <Badge variant={statusTone(row.verification_status)} size="sm">
                            {statusLabel(row.verification_status)}
                          </Badge>
                          <RightOutlined className="text-[12px] text-ink-3" aria-hidden />
                        </div>
                      </Link>
                    </li>
                  ))}
                </ul>
                {pages > 1 && (
                  <div className="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-5 py-3.5 border-t border-line bg-surface-2">
                    <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                      Previous
                    </Button>
                    <span className="t-caption font-mono tabular-nums text-ink-2">
                      Page {page} of {pages}
                    </span>
                    <Button variant="secondary" size="sm" disabled={page >= pages} onClick={() => setPage(page + 1)}>
                      Next
                    </Button>
                  </div>
                )}
              </>
            )}
          </Card>
        )}
      </Page>
    </AppLayout>
  );
}
