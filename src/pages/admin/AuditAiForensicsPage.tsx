import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
  Alert,
  App as AntApp,
  Button as AntButton,
  Card as AntCard,
  DatePicker,
  Empty,
  Input,
  InputNumber,
  Segmented,
  Select,
  Skeleton,
  Spin,
  Table,
  Tabs,
  Tag,
  Tooltip,
  Typography,
} from 'antd';
import type { TableColumnsType, TagProps } from 'antd';
import {
  ArrowRightOutlined,
  BulbOutlined,
  CheckCircleOutlined,
  ClockCircleOutlined,
  CloseCircleOutlined,
  DisconnectOutlined,
  ExperimentOutlined,
  FileTextOutlined,
  LinkOutlined,
  QuestionCircleOutlined,
  SafetyCertificateOutlined,
  ThunderboltOutlined,
  WarningOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { shortHash } from '../../components/common/Primitives';
import {
  auditApi,
  formatUtcTimestamp,
  type AiAskPayload,
  type AiDigestPayload,
  type AiHashReference,
  type AiInvestigatePayload,
  type AiTier,
  type AuditVerificationStatus,
} from '../../services/auditUsers';

type ForensicsTab = 'digest' | 'investigate' | 'ask';
type InvestigateMode = 'chain_scan' | 'single_log';
type RangePickerValue = React.ComponentProps<typeof DatePicker.RangePicker>['value'];

const MODULE_OPTIONS = [
  'attendance',
  'user_management',
  'users',
  'leave_management',
  'leaves',
  'analytics',
  'notifications',
  'media',
  'course_timetable',
  'module2',
  'system',
].map((mod) => ({ value: mod, label: mod }));

const STATUS_OPTIONS: Array<{ value: AuditVerificationStatus; label: string }> = [
  { value: 'verified', label: 'Verified' },
  { value: 'unanchored', label: 'Unanchored' },
  { value: 'pending', label: 'Pending' },
  { value: 'tampered', label: 'Tampered' },
  { value: 'failed', label: 'Failed' },
];

const QUICK_PROMPTS = [
  'Which attendance records were manually recorded or corrected this week?',
  'Are there any tampered or unanchored logs that need attention?',
  'Summarize recent user status changes and parent-student links.',
  'List recent login audit events with their blockchain hashes.',
];

function normalizeTab(raw: string | null, hasLogId: boolean): ForensicsTab {
  if (raw === 'digest' || raw === 'investigate' || raw === 'ask') {
    return raw;
  }
  return hasLogId ? 'investigate' : 'digest';
}

function getStatusTagMeta(status: string | null | undefined): {
  color: TagProps['color'];
  label: string;
  icon: React.ReactNode;
} {
  switch ((status ?? '').trim().toLowerCase()) {
    case 'verified':
      return { color: 'success', label: 'Verified', icon: <CheckCircleOutlined /> };
    case 'unanchored':
      return { color: 'warning', label: 'Unanchored', icon: <ClockCircleOutlined /> };
    case 'pending':
      return { color: 'warning', label: 'Pending', icon: <ClockCircleOutlined /> };
    case 'tampered':
      return { color: 'error', label: 'Tampered', icon: <CloseCircleOutlined /> };
    case 'failed':
      return { color: 'error', label: 'Failed', icon: <WarningOutlined /> };
    default:
      return {
        color: 'default',
        label: status ? status : 'Recorded',
        icon: <ClockCircleOutlined />,
      };
  }
}

function getSeverityColor(severity: string | null | undefined): TagProps['color'] {
  switch ((severity ?? '').trim().toLowerCase()) {
    case 'critical':
    case 'high':
      return 'error';
    case 'medium':
      return 'warning';
    case 'low':
      return 'blue';
    default:
      return 'default';
  }
}

function getSeverityAlertType(
  severity: AiInvestigatePayload['overall_severity'] | string
): 'info' | 'warning' | 'error' {
  switch ((severity ?? '').trim().toLowerCase()) {
    case 'critical':
    case 'high':
      return 'error';
    case 'medium':
      return 'warning';
    default:
      return 'info';
  }
}

function getConfidenceColor(confidence: AiAskPayload['confidence'] | string): TagProps['color'] {
  switch ((confidence ?? '').trim().toLowerCase()) {
    case 'high':
      return 'success';
    case 'medium':
      return 'warning';
    default:
      return 'default';
  }
}

const CopyableHash: React.FC<{ value: string | null | undefined; prefix?: string }> = ({
  value,
  prefix,
}) => {
  if (!value) {
    return (
      <span className="font-mono text-[12px] text-ink-3 tabular-nums">
        {prefix ? `${prefix} —` : '—'}
      </span>
    );
  }
  return (
    <span className="inline-flex items-center gap-1 min-w-0">
      {prefix && <span className="font-mono text-[12px] text-ink-3 shrink-0">{prefix}</span>}
      <Typography.Text
        copyable={{ text: value }}
        code
        className="font-mono !text-[12px] tabular-nums !m-0"
      >
        {shortHash(value, 6, 4)}
      </Typography.Text>
    </span>
  );
};

interface ProvenanceStripProps {
  model_used: string;
  thinking_level: string;
  ai_provider: string;
  generated_at: string;
  fallback_reason: string | null;
}

const ProvenanceStrip: React.FC<ProvenanceStripProps> = ({
  model_used,
  thinking_level,
  ai_provider,
  generated_at,
  fallback_reason,
}) => (
  <div className="space-y-3">
    {fallback_reason && (
      <Alert
        type="warning"
        showIcon
        title="Rule-based fallback active"
        description={fallback_reason}
      />
    )}
    <div className="flex flex-wrap items-center gap-2 px-3 py-2.5 rounded-lg bg-surface-2 border border-line">
      <span className="text-[12px] font-medium text-ink-2">Provenance:</span>
      <Tag variant="outlined" color="blue" className="font-mono !text-[12px] !m-0">
        model: {model_used || '—'}
      </Tag>
      <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
        thinking: {thinking_level || '—'}
      </Tag>
      <Tag
        variant="outlined"
        color={ai_provider?.toLowerCase().includes('rule') ? 'warning' : 'default'}
        className="font-mono !text-[12px] !m-0"
      >
        provider: {ai_provider || '—'}
      </Tag>
      <Tag variant="outlined" className="font-mono tabular-nums !text-[12px] !m-0">
        generated: {formatUtcTimestamp(generated_at)}
      </Tag>
    </div>
  </div>
);

export function AuditAiForensicsPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const { message } = AntApp.useApp();

  const urlLogIdParam = searchParams.get('log_id');
  const parsedUrlLogId = useMemo(() => {
    if (!urlLogIdParam) return null;
    const numeric = Number(urlLogIdParam);
    return Number.isInteger(numeric) && numeric > 0 ? numeric : null;
  }, [urlLogIdParam]);

  const activeTab = useMemo<ForensicsTab>(
    () => normalizeTab(searchParams.get('tab'), parsedUrlLogId !== null),
    [searchParams, parsedUrlLogId]
  );

  // Shared Model Tier Bar (deep is default for forensics)
  const [tier, setTier] = useState<AiTier>('deep');

  // --- Tab 1: Executive Compliance Digest ---
  const [digestModule, setDigestModule] = useState<string | undefined>(undefined);
  const [digestStatus, setDigestStatus] = useState<string | undefined>(undefined);
  const [digestDateRange, setDigestDateRange] = useState<RangePickerValue>(null);
  const [digestLimit, setDigestLimit] = useState<number>(60);
  const [digestLoading, setDigestLoading] = useState(false);
  const [digestError, setDigestError] = useState<string | null>(null);
  const [digestResult, setDigestResult] = useState<AiDigestPayload | null>(null);

  // --- Tab 2: Tamper & Anomaly Investigator ---
  const [investigateMode, setInvestigateMode] = useState<InvestigateMode>(
    parsedUrlLogId !== null ? 'single_log' : 'chain_scan'
  );
  const [investigateLogId, setInvestigateLogId] = useState<number | null>(parsedUrlLogId);
  const [investigateModule, setInvestigateModule] = useState<string | undefined>(undefined);
  const [investigateStatus, setInvestigateStatus] = useState<string | undefined>(undefined);
  const [investigateDateRange, setInvestigateDateRange] = useState<RangePickerValue>(null);
  const [investigateLimit, setInvestigateLimit] = useState<number>(50);
  const [investigateLoading, setInvestigateLoading] = useState(false);
  const [investigateError, setInvestigateError] = useState<string | null>(null);
  const [investigateResult, setInvestigateResult] = useState<AiInvestigatePayload | null>(null);

  // --- Tab 3: Ask the Audit Log ---
  const [askQuestion, setAskQuestion] = useState('');
  const [askModule, setAskModule] = useState<string | undefined>(undefined);
  const [askDateRange, setAskDateRange] = useState<RangePickerValue>(null);
  const [askLimit, setAskLimit] = useState<number>(50);
  const [askLoading, setAskLoading] = useState(false);
  const [askError, setAskError] = useState<string | null>(null);
  const [askResult, setAskResult] = useState<AiAskPayload | null>(null);

  const completedAutoLogIdRef = useRef<number | null>(null);

  const handleTabChange = (nextTab: string) => {
    const tab = normalizeTab(nextTab, false);
    setSearchParams((prev) => {
      const next = new URLSearchParams(prev);
      next.set('tab', tab);
      return next;
    });
  };

  // Run Digest
  const handleRunDigest = async () => {
    setDigestLoading(true);
    setDigestError(null);
    try {
      const env = await auditApi.aiDigest({
        module: digestModule || undefined,
        verification_status: digestStatus || undefined,
        date_from: digestDateRange?.[0]?.format('YYYY-MM-DD') || undefined,
        date_to: digestDateRange?.[1]?.format('YYYY-MM-DD') || undefined,
        limit: digestLimit || 60,
        tier,
      });
      setDigestResult(env.data ?? null);
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Unable to generate compliance digest.';
      setDigestError(msg);
      message.error(msg);
    } finally {
      setDigestLoading(false);
    }
  };

  // Run Investigate
  const runInvestigate = useCallback(
    async (
      mode: InvestigateMode,
      targetLogId: number | null,
      selectedTier: AiTier,
      signalState?: { cancelled: boolean }
    ) => {
      if (mode === 'single_log' && (!targetLogId || targetLogId < 1)) {
        const msg = 'Enter a valid numeric Log ID to investigate a record and its neighbor chain.';
        setInvestigateError(msg);
        message.warning(msg);
        return false;
      }

      setInvestigateLoading(true);
      setInvestigateError(null);
      try {
        const body =
          mode === 'single_log'
            ? {
                log_id: targetLogId ?? undefined,
                tier: selectedTier,
              }
            : {
                module: investigateModule || undefined,
                verification_status: investigateStatus || undefined,
                date_from: investigateDateRange?.[0]?.format('YYYY-MM-DD') || undefined,
                date_to: investigateDateRange?.[1]?.format('YYYY-MM-DD') || undefined,
                limit: investigateLimit || 50,
                tier: selectedTier,
              };

        const env = await auditApi.aiInvestigate(body);
        if (signalState?.cancelled) return false;
        setInvestigateResult(env.data ?? null);
        return true;
      } catch (err) {
        if (signalState?.cancelled) return false;
        const msg = err instanceof Error ? err.message : 'Unable to complete forensic investigation.';
        setInvestigateError(msg);
        message.error(msg);
        return false;
      } finally {
        if (!signalState?.cancelled) {
          setInvestigateLoading(false);
        }
      }
    },
    [
      investigateDateRange,
      investigateLimit,
      investigateModule,
      investigateStatus,
      message,
    ]
  );

  // Sync URL ?log_id= -> Single Log Investigate + auto-run once
  useEffect(() => {
    if (parsedUrlLogId === null) return;
    setInvestigateMode('single_log');
    setInvestigateLogId(parsedUrlLogId);

    if (activeTab !== 'investigate') return;
    if (completedAutoLogIdRef.current === parsedUrlLogId) return;

    const signalState = { cancelled: false };
    void runInvestigate('single_log', parsedUrlLogId, 'deep', signalState).then((ok) => {
      if (ok && !signalState.cancelled) {
        completedAutoLogIdRef.current = parsedUrlLogId;
      }
    });

    return () => {
      signalState.cancelled = true;
    };
  }, [parsedUrlLogId, activeTab, runInvestigate]);

  // Run Ask AI
  const handleRunAsk = async (questionOverride?: string) => {
    const trimmed = (questionOverride ?? askQuestion).trim();
    if (!trimmed) {
      const msg = 'Enter a forensic question to query the audit log.';
      setAskError(msg);
      message.warning(msg);
      return;
    }

    setAskLoading(true);
    setAskError(null);
    try {
      const env = await auditApi.aiAsk({
        question: trimmed,
        module: askModule || undefined,
        date_from: askDateRange?.[0]?.format('YYYY-MM-DD') || undefined,
        date_to: askDateRange?.[1]?.format('YYYY-MM-DD') || undefined,
        limit: askLimit || 50,
        tier,
      });
      setAskResult(env.data ?? null);
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Unable to query audit logs.';
      setAskError(msg);
      message.error(msg);
    } finally {
      setAskLoading(false);
    }
  };

  const referencedHashColumns: TableColumnsType<AiHashReference> = [
    {
      title: '#ID',
      dataIndex: 'log_id',
      key: 'log_id',
      width: 85,
      render: (logId: number) => (
        <Link
          to={`/admin/ledger/${logId}`}
          className="font-mono text-[13px] tabular-nums font-medium text-[var(--brand)] hover:underline no-underline"
        >
          #{logId}
        </Link>
      ),
    },
    {
      title: 'Timestamp',
      dataIndex: 'timestamp',
      key: 'timestamp',
      width: 170,
      render: (ts: string | null) => (
        <span className="font-mono text-[12px] tabular-nums text-ink-2 whitespace-nowrap">
          {formatUtcTimestamp(ts)}
        </span>
      ),
    },
    {
      title: 'Module & Event',
      key: 'module_event',
      width: 210,
      render: (_, ref) => (
        <div className="space-y-1">
          <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
            {ref.module}
          </Tag>
          <div className="font-mono text-[12px] text-ink-2">{ref.event_type}</div>
        </div>
      ),
    },
    {
      title: 'Status',
      dataIndex: 'verification_status',
      key: 'verification_status',
      width: 130,
      render: (status: string) => {
        const meta = getStatusTagMeta(status);
        return (
          <Tag variant="outlined" color={meta.color} icon={meta.icon} className="!text-[12px] !m-0">
            {meta.label}
          </Tag>
        );
      },
    },
    {
      title: 'Payload Hash',
      dataIndex: 'payload_hash',
      key: 'payload_hash',
      width: 175,
      render: (hash: string | null) => <CopyableHash value={hash} />,
    },
    {
      title: 'Chain TX Hash',
      dataIndex: 'blockchain_tx_hash',
      key: 'blockchain_tx_hash',
      width: 175,
      render: (hash: string | null) => <CopyableHash value={hash} />,
    },
  ];

  type AnomalyRow = AiInvestigatePayload['anomalies'][number] & { rowKey: string };

  const anomalyColumns: TableColumnsType<AnomalyRow> = [
    {
      title: 'Anomaly Type',
      dataIndex: 'type',
      key: 'type',
      width: 170,
      render: (t: string) => (
        <span className="font-mono text-[12px] font-medium text-ink">{t}</span>
      ),
    },
    {
      title: 'Severity',
      dataIndex: 'severity',
      key: 'severity',
      width: 115,
      render: (sev: string) => (
        <Tag variant="outlined" color={getSeverityColor(sev)} className="!text-[12px] !m-0 uppercase">
          {sev}
        </Tag>
      ),
    },
    {
      title: 'Description',
      dataIndex: 'description',
      key: 'description',
      render: (desc: string) => <span className="text-[13px] text-ink">{desc}</span>,
    },
    {
      title: 'Log IDs',
      dataIndex: 'log_ids',
      key: 'log_ids',
      width: 165,
      render: (ids: number[] | undefined) => {
        const list = Array.isArray(ids) ? ids : [];
        if (list.length === 0) return <span className="text-[12px] text-ink-3">—</span>;
        return (
          <div className="flex flex-wrap gap-1">
            {list.map((logId) => (
              <Link key={logId} to={`/admin/ledger/${logId}`} className="no-underline">
                <Tag
                  variant="outlined"
                  color="blue"
                  className="font-mono tabular-nums cursor-pointer !text-[12px] !m-0"
                >
                  #{logId}
                </Tag>
              </Link>
            ))}
          </div>
        );
      },
    },
    {
      title: 'Hashes',
      dataIndex: 'hashes',
      key: 'hashes',
      width: 185,
      render: (hashes: string[] | undefined) => {
        const list = Array.isArray(hashes) ? hashes : [];
        if (list.length === 0) return <span className="text-[12px] text-ink-3">—</span>;
        return (
          <div className="flex flex-col gap-1">
            {list.map((h) => (
              <CopyableHash key={h} value={h} />
            ))}
          </div>
        );
      },
    },
  ];

  // Safe array extraction for rendered sections
  const digestHighlights = Array.isArray(digestResult?.highlights) ? digestResult.highlights : [];
  const digestRisks = Array.isArray(digestResult?.risk_signals) ? digestResult.risk_signals : [];
  const digestRecommendations = Array.isArray(digestResult?.recommendations)
    ? digestResult.recommendations
    : [];
  const digestHashes = Array.isArray(digestResult?.referenced_hashes)
    ? digestResult.referenced_hashes
    : [];

  const chainSegment = Array.isArray(investigateResult?.affected_chain_segment)
    ? investigateResult.affected_chain_segment
    : [];
  const anomalyRows: AnomalyRow[] = useMemo(() => {
    const raw = Array.isArray(investigateResult?.anomalies) ? investigateResult.anomalies : [];
    return raw.map((item, idx) => ({
      ...item,
      rowKey: `${item.type}-${idx}`,
    }));
  }, [investigateResult]);
  const rootHypotheses = Array.isArray(investigateResult?.root_cause_hypotheses)
    ? investigateResult.root_cause_hypotheses
    : [];
  const remediationSteps = Array.isArray(investigateResult?.remediation_steps)
    ? investigateResult.remediation_steps
    : [];

  const askCitations = Array.isArray(askResult?.citations) ? askResult.citations : [];
  const askLimitations = Array.isArray(askResult?.limitations) ? askResult.limitations : [];

  const digestTabContent = (
    <div className="space-y-5 pt-2">
      {/* Controls */}
      <AntCard variant="outlined" styles={{ body: { padding: '16px 20px' } }}>
        <div className="flex flex-wrap items-center gap-3">
          <Select
            allowClear
            showSearch
            placeholder="All modules"
            aria-label="Digest module filter"
            value={digestModule}
            options={MODULE_OPTIONS}
            onChange={(val) => setDigestModule(val || undefined)}
            className="w-full sm:w-[190px]"
          />

          <Select
            allowClear
            placeholder="All integrity statuses"
            aria-label="Digest verification status filter"
            value={digestStatus}
            options={STATUS_OPTIONS}
            onChange={(val) => setDigestStatus(val || undefined)}
            className="w-full sm:w-[190px]"
          />

          <DatePicker.RangePicker
            value={digestDateRange}
            onChange={(dates) => setDigestDateRange(dates)}
            placeholder={['From date', 'To date']}
            className="w-full sm:w-auto"
          />

          <div className="flex items-center gap-2">
            <span className="text-[12px] text-ink-2 whitespace-nowrap">Sample limit:</span>
            <InputNumber
              min={5}
              max={100}
              value={digestLimit}
              onChange={(val) => setDigestLimit(typeof val === 'number' ? val : 60)}
              aria-label="Digest sample limit"
              className="w-[88px]"
            />
          </div>

          <AntButton
            type="primary"
            icon={<FileTextOutlined />}
            loading={digestLoading}
            onClick={() => void handleRunDigest()}
            className="ml-auto"
          >
            Generate Digest
          </AntButton>
        </div>
      </AntCard>

      {digestError && (
        <Alert type="error" showIcon title="Digest generation failed" description={digestError} />
      )}

      {digestLoading && !digestResult && (
        <AntCard variant="outlined">
          <Skeleton active paragraph={{ rows: 6 }} />
        </AntCard>
      )}

      {!digestLoading && !digestResult && !digestError && (
        <AntCard variant="outlined">
          <Empty
            image={Empty.PRESENTED_IMAGE_SIMPLE}
            description={
              <div className="space-y-1">
                <div className="text-[14px] font-medium text-ink">
                  Executive Compliance Digest
                </div>
                <div className="text-[13px] text-ink-2 max-w-lg mx-auto">
                  Select an optional module, status, or date window and click Generate Digest to
                  produce an executive compliance summary with referenced immutable hashes.
                </div>
              </div>
            }
          />
        </AntCard>
      )}

      {digestResult && (
        <Spin spinning={digestLoading} description="Generating compliance digest…">
        <div className="space-y-5">
          {/* Stats snapshot strip */}
          {digestResult.stats_snapshot && (
            <div className="flex flex-wrap items-center gap-2">
              <Tag variant="outlined" className="font-mono tabular-nums !text-[12px] !m-0">
                Analyzed: {digestResult.stats_snapshot.analyzed_count} /{' '}
                {digestResult.stats_snapshot.total_matching} matching records
              </Tag>
              {(digestResult.stats_snapshot.date_from || digestResult.stats_snapshot.date_to) && (
                <Tag variant="outlined" className="font-mono tabular-nums !text-[12px] !m-0">
                  Window: {digestResult.stats_snapshot.date_from || 'Start'} →{' '}
                  {digestResult.stats_snapshot.date_to || 'Now'}
                </Tag>
              )}
            </div>
          )}

          {/* Executive Summary + Attendance Overview */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <AntCard variant="outlined" title="Executive Summary">
              <p className="text-[14px] leading-relaxed text-ink whitespace-pre-line m-0">
                {digestResult.executive_summary || 'No executive summary returned.'}
              </p>
            </AntCard>

            <AntCard variant="outlined" title="Attendance Activity Overview">
              <p className="text-[14px] leading-relaxed text-ink whitespace-pre-line m-0">
                {digestResult.attendance_overview || 'No attendance overview returned.'}
              </p>
            </AntCard>
          </div>

          {/* Highlights + Recommendations */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <AntCard variant="outlined" title="Key Highlights">
              {digestHighlights.length === 0 ? (
                <p className="text-[13px] text-ink-2 m-0">No highlights extracted.</p>
              ) : (
                <ul className="list-disc pl-5 m-0 space-y-2 text-[13px] text-ink">
                  {digestHighlights.map((item, idx) => (
                    <li key={idx}>{item}</li>
                  ))}
                </ul>
              )}
            </AntCard>

            <AntCard variant="outlined" title="Compliance Recommendations">
              {digestRecommendations.length === 0 ? (
                <p className="text-[13px] text-ink-2 m-0">No recommendations reported.</p>
              ) : (
                <ul className="list-none p-0 m-0 space-y-2 text-[13px] text-ink">
                  {digestRecommendations.map((item, idx) => (
                    <li key={idx} className="flex items-start gap-2">
                      <CheckCircleOutlined
                        className="mt-1 shrink-0"
                        style={{ color: 'var(--present)' }}
                      />
                      <span>{item}</span>
                    </li>
                  ))}
                </ul>
              )}
            </AntCard>
          </div>

          {/* Risk Signals */}
          <AntCard variant="outlined" title="Risk Signals">
            {digestRisks.length === 0 ? (
              <Alert
                type="success"
                showIcon
                title="No elevated risk signals detected"
                description="All sampled audit events appear consistent with expected ledger governance."
              />
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                {digestRisks.map((sig, idx) => (
                  <div
                    key={`${sig.title}-${idx}`}
                    className="rounded-lg border border-line bg-surface-2 p-3.5 space-y-2"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <span className="text-[14px] font-semibold text-ink">{sig.title}</span>
                      <Tag
                        variant="outlined"
                        color={getSeverityColor(sig.severity)}
                        className="!text-[12px] !m-0 uppercase"
                      >
                        {sig.severity}
                      </Tag>
                    </div>
                    <p className="text-[13px] text-ink-2 m-0 leading-relaxed">{sig.detail}</p>
                    {Array.isArray(sig.log_ids) && sig.log_ids.length > 0 && (
                      <div className="flex flex-wrap items-center gap-1.5 pt-1">
                        <span className="text-[12px] text-ink-3">Cited logs:</span>
                        {sig.log_ids.map((logId) => (
                          <Link key={logId} to={`/admin/ledger/${logId}`} className="no-underline">
                            <Tag
                              variant="outlined"
                              color="blue"
                              className="font-mono tabular-nums cursor-pointer !text-[12px] !m-0"
                            >
                              #{logId}
                            </Tag>
                          </Link>
                        ))}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </AntCard>

          {/* Referenced Immutable Hashes */}
          <AntCard
            variant="outlined"
            title="Referenced Immutable Hashes"
            styles={{ body: { padding: 0 } }}
            className="overflow-hidden"
          >
            <Table<AiHashReference>
              rowKey="log_id"
              size="small"
              columns={referencedHashColumns}
              dataSource={digestHashes}
              scroll={{ x: 860 }}
              pagination={digestHashes.length > 10 ? { pageSize: 10 } : false}
              locale={{
                emptyText: (
                  <Empty
                    image={Empty.PRESENTED_IMAGE_SIMPLE}
                    description="No immutable hashes referenced for this digest."
                  />
                ),
              }}
            />
          </AntCard>

          <ProvenanceStrip
            model_used={digestResult.model_used}
            thinking_level={digestResult.thinking_level}
            ai_provider={digestResult.ai_provider}
            generated_at={digestResult.generated_at}
            fallback_reason={digestResult.fallback_reason}
          />
        </div>
        </Spin>
      )}
    </div>
  );

  const investigateTabContent = (
    <div className="space-y-5 pt-2">
      {/* Controls */}
      <AntCard variant="outlined" styles={{ body: { padding: '16px 20px' } }}>
        <div className="space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <Segmented<InvestigateMode>
              value={investigateMode}
              onChange={(val) => {
                setInvestigateMode(val);
                setInvestigateError(null);
              }}
              options={[
                { label: 'Global Chain & Anomaly Scan', value: 'chain_scan' },
                { label: 'Single Log + Neighbor Chain', value: 'single_log' },
              ]}
            />

            <AntButton
              type="primary"
              icon={<SafetyCertificateOutlined />}
              loading={investigateLoading}
              onClick={() => void runInvestigate(investigateMode, investigateLogId, tier)}
            >
              Run Investigation
            </AntButton>
          </div>

          {investigateMode === 'single_log' ? (
            <div className="flex flex-wrap items-center gap-3 pt-1">
              <div className="flex items-center gap-2">
                <span className="text-[13px] text-ink-2">Target Log ID:</span>
                <InputNumber
                  min={1}
                  placeholder="Log ID (e.g. 42)"
                  value={investigateLogId}
                  onChange={(val) =>
                    setInvestigateLogId(typeof val === 'number' ? val : null)
                  }
                  onPressEnter={() =>
                    void runInvestigate('single_log', investigateLogId, tier)
                  }
                  className="w-[180px] font-mono"
                />
              </div>
              <span className="text-[12px] text-ink-2">
                Inspects the target record alongside immediate predecessor and successor hash links.
              </span>
            </div>
          ) : (
            <div className="flex flex-wrap items-center gap-3 pt-1">
              <Select
                allowClear
                showSearch
                placeholder="All modules"
                aria-label="Investigate module filter"
                value={investigateModule}
                options={MODULE_OPTIONS}
                onChange={(val) => setInvestigateModule(val || undefined)}
                className="w-full sm:w-[190px]"
              />
              <Select
                allowClear
                placeholder="All integrity statuses"
                aria-label="Investigate status filter"
                value={investigateStatus}
                options={STATUS_OPTIONS}
                onChange={(val) => setInvestigateStatus(val || undefined)}
                className="w-full sm:w-[190px]"
              />
              <DatePicker.RangePicker
                value={investigateDateRange}
                onChange={(dates) => setInvestigateDateRange(dates)}
                placeholder={['From date', 'To date']}
                className="w-full sm:w-auto"
              />
              <div className="flex items-center gap-2">
                <span className="text-[12px] text-ink-2 whitespace-nowrap">Sample limit:</span>
                <InputNumber
                  min={5}
                  max={100}
                  value={investigateLimit}
                  onChange={(val) => setInvestigateLimit(typeof val === 'number' ? val : 50)}
                  aria-label="Investigation sample limit"
                  className="w-[88px]"
                />
              </div>
            </div>
          )}
        </div>
      </AntCard>

      {investigateError && (
        <Alert
          type="error"
          showIcon
          title="Investigation failed"
          description={investigateError}
        />
      )}

      {investigateLoading && !investigateResult && (
        <AntCard variant="outlined">
          <Skeleton active paragraph={{ rows: 6 }} />
        </AntCard>
      )}

      {!investigateLoading && !investigateResult && !investigateError && (
        <AntCard variant="outlined">
          <Empty
            image={Empty.PRESENTED_IMAGE_SIMPLE}
            description={
              <div className="space-y-1">
                <div className="text-[14px] font-medium text-ink">
                  Tamper & Anomaly Investigator
                </div>
                <div className="text-[13px] text-ink-2 max-w-lg mx-auto">
                  Run a global chain scan or enter a specific Log ID to visualize SHA-256 neighbor
                  links, detect anomalies, and review remediation guidance.
                </div>
              </div>
            }
          />
        </AntCard>
      )}

      {investigateResult && (
        <Spin spinning={investigateLoading} description="Running forensic investigation…">
        <div className="space-y-5">
          {/* Overall Severity Alert */}
          <Alert
            type={getSeverityAlertType(investigateResult.overall_severity)}
            showIcon
            title={
              <div className="flex flex-wrap items-center gap-2">
                <span>
                  Overall Severity: {investigateResult.overall_severity.toUpperCase()}
                </span>
                <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                  {investigateResult.scope === 'single_log' && investigateResult.target_log_id
                    ? `Target #${investigateResult.target_log_id}`
                    : 'Global Chain Scan'}
                </Tag>
              </div>
            }
            description={investigateResult.summary}
          />

          {/* Visual Hash-Chain Segment Strip */}
          <AntCard
            variant="outlined"
            title="Visual Hash-Chain Segment"
            extra={
              <span className="font-mono text-[12px] tabular-nums text-ink-2">
                {chainSegment.length} block{chainSegment.length === 1 ? '' : 's'}
              </span>
            }
          >
            {chainSegment.length === 0 ? (
              <Empty
                image={Empty.PRESENTED_IMAGE_SIMPLE}
                description="No chain segment blocks returned for this scan."
              />
            ) : (
              <div className="flex items-stretch gap-2 overflow-x-auto pb-2">
                {chainSegment.map((node, index) => {
                  const statusMeta = getStatusTagMeta(node.verification_status);
                  const isTarget =
                    investigateResult.target_log_id !== null &&
                    node.log_id === investigateResult.target_log_id;
                  const linkIntact = node.chain_link_intact;
                  const linkColor =
                    linkIntact === true
                      ? 'var(--present)'
                      : linkIntact === false
                        ? 'var(--attention)'
                        : 'var(--ink-3)';
                  const linkTooltip =
                    linkIntact === true
                      ? 'Hash link to predecessor intact'
                      : linkIntact === false
                        ? 'Broken hash link detected'
                        : 'Link unverified / genesis block';

                  return (
                    <React.Fragment key={`${node.log_id}-${index}`}>
                      {index > 0 && (
                        <Tooltip title={linkTooltip}>
                          <div className="flex flex-col items-center justify-center px-1 shrink-0 select-none">
                            <div
                              className="flex items-center gap-1"
                              style={{ color: linkColor }}
                            >
                              {linkIntact === false ? (
                                <DisconnectOutlined className="text-[14px]" />
                              ) : (
                                <LinkOutlined className="text-[14px]" />
                              )}
                              <ArrowRightOutlined className="text-[12px]" />
                            </div>
                            <span
                              className="font-mono text-[12px] mt-1"
                              style={{ color: linkColor }}
                            >
                              {linkIntact === true
                                ? 'Intact'
                                : linkIntact === false
                                  ? 'Broken'
                                  : 'Genesis'}
                            </span>
                          </div>
                        </Tooltip>
                      )}

                      <Link
                        to={`/admin/ledger/${node.log_id}`}
                        className={`min-w-[215px] max-w-[240px] shrink-0 rounded-lg border p-3 bg-surface-2 hover:border-[var(--brand)] transition-colors no-underline flex flex-col justify-between gap-2 ${
                          isTarget
                            ? 'border-[var(--brand)] ring-1 ring-[var(--brand)]/35'
                            : 'border-line-strong'
                        }`}
                      >
                        <div className="flex items-center justify-between gap-2">
                          <span className="font-mono text-[13px] tabular-nums font-semibold text-ink">
                            #{node.log_id}
                            {isTarget && (
                              <span className="ml-1.5 text-[12px] font-sans font-medium text-[var(--brand)]">
                                (Target)
                              </span>
                            )}
                          </span>
                          <Tag
                            variant="outlined"
                            color={statusMeta.color}
                            icon={statusMeta.icon}
                            className="!text-[12px] !m-0"
                          >
                            {statusMeta.label}
                          </Tag>
                        </div>

                        <div className="space-y-1 min-w-0">
                          <div>
                            <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                              {node.module}
                            </Tag>
                          </div>
                          <div className="font-mono text-[12px] text-ink-2 truncate">
                            {node.event_type}
                          </div>
                        </div>

                        <div className="pt-1.5 border-t border-line space-y-0.5 font-mono text-[12px] tabular-nums text-ink-2">
                          <div className="truncate">
                            SHA: {node.payload_hash ? shortHash(node.payload_hash, 6, 4) : '—'}
                          </div>
                          {node.blockchain_tx_hash && (
                            <div className="truncate text-ink-3">
                              TX: {shortHash(node.blockchain_tx_hash, 6, 4)}
                            </div>
                          )}
                        </div>
                      </Link>
                    </React.Fragment>
                  );
                })}
              </div>
            )}
          </AntCard>

          {/* Detected Anomalies */}
          <AntCard
            variant="outlined"
            title="Detected Anomalies"
            styles={{ body: { padding: 0 } }}
            className="overflow-hidden"
          >
            <Table<AnomalyRow>
              rowKey="rowKey"
              size="small"
              columns={anomalyColumns}
              dataSource={anomalyRows}
              scroll={{ x: 860 }}
              pagination={anomalyRows.length > 10 ? { pageSize: 10 } : false}
              locale={{
                emptyText: (
                  <Empty
                    image={Empty.PRESENTED_IMAGE_SIMPLE}
                    description="No cryptographic or behavioral anomalies detected."
                  />
                ),
              }}
            />
          </AntCard>

          {/* Hypotheses & Remediation */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <AntCard variant="outlined" title="Root-Cause Hypotheses">
              {rootHypotheses.length === 0 ? (
                <p className="text-[13px] text-ink-2 m-0">No adverse root causes identified.</p>
              ) : (
                <ul className="list-disc pl-5 m-0 space-y-2 text-[13px] text-ink">
                  {rootHypotheses.map((item, idx) => (
                    <li key={idx}>{item}</li>
                  ))}
                </ul>
              )}
            </AntCard>

            <AntCard variant="outlined" title="Recommended Remediation Steps">
              {remediationSteps.length === 0 ? (
                <p className="text-[13px] text-ink-2 m-0">No remediation actions required.</p>
              ) : (
                <ul className="list-none p-0 m-0 space-y-2 text-[13px] text-ink">
                  {remediationSteps.map((step, idx) => (
                    <li key={idx} className="flex items-start gap-2">
                      <CheckCircleOutlined
                        className="mt-1 shrink-0"
                        style={{ color: 'var(--present)' }}
                      />
                      <span>{step}</span>
                    </li>
                  ))}
                </ul>
              )}
            </AntCard>
          </div>

          <ProvenanceStrip
            model_used={investigateResult.model_used}
            thinking_level={investigateResult.thinking_level}
            ai_provider={investigateResult.ai_provider}
            generated_at={investigateResult.generated_at}
            fallback_reason={investigateResult.fallback_reason}
          />
        </div>
        </Spin>
      )}
    </div>
  );

  const askTabContent = (
    <div className="space-y-5 pt-2">
      {/* Quick Prompts + Question Input */}
      <AntCard variant="outlined" styles={{ body: { padding: '16px 20px' } }}>
        <div className="space-y-4">
          <div className="space-y-2">
            <div className="flex items-center gap-1.5 text-[12px] font-medium text-ink-2">
              <BulbOutlined />
              <span>Quick forensic prompts:</span>
            </div>
            <div className="flex flex-wrap gap-2">
              {QUICK_PROMPTS.map((prompt) => (
                <Tag
                  key={prompt}
                  variant="outlined"
                  className="cursor-pointer !text-[12px] !py-1 !px-2.5 !m-0 hover:border-[var(--brand)] hover:text-[var(--brand)] transition-colors whitespace-normal"
                  onClick={() => {
                    setAskQuestion(prompt);
                    setAskError(null);
                  }}
                >
                  {prompt}
                </Tag>
              ))}
            </div>
          </div>

          <Input.TextArea
            rows={3}
            maxLength={500}
            showCount
            value={askQuestion}
            onChange={(e) => {
              setAskQuestion(e.target.value);
              if (askError) setAskError(null);
            }}
            onKeyDown={(e) => {
              if ((e.metaKey || e.ctrlKey) && e.key === 'Enter' && !askLoading) {
                e.preventDefault();
                void handleRunAsk();
              }
            }}
            placeholder="Ask a forensic question about redacted audit logs..."
            aria-label="Forensic question"
          />

          <div className="flex flex-wrap items-center gap-3 pt-1">
            <Select
              allowClear
              showSearch
              placeholder="All modules"
              aria-label="Ask AI module filter"
              value={askModule}
              options={MODULE_OPTIONS}
              onChange={(val) => setAskModule(val || undefined)}
              className="w-full sm:w-[190px]"
            />

            <DatePicker.RangePicker
              value={askDateRange}
              onChange={(dates) => setAskDateRange(dates)}
              placeholder={['From date', 'To date']}
              className="w-full sm:w-auto"
            />

            <div className="flex items-center gap-2">
              <span className="text-[12px] text-ink-2 whitespace-nowrap">Sample limit:</span>
              <InputNumber
                min={5}
                max={100}
                value={askLimit}
                onChange={(val) => setAskLimit(typeof val === 'number' ? val : 50)}
                aria-label="Ask AI sample limit"
                className="w-[88px]"
              />
            </div>

            <AntButton
              type="primary"
              icon={<QuestionCircleOutlined />}
              loading={askLoading}
              onClick={() => void handleRunAsk()}
              className="ml-auto"
            >
              Ask AI
            </AntButton>
          </div>
        </div>
      </AntCard>

      {askError && <Alert type="error" showIcon title="Query failed" description={askError} />}

      {askLoading && !askResult && (
        <AntCard variant="outlined">
          <Skeleton active paragraph={{ rows: 5 }} />
        </AntCard>
      )}

      {!askLoading && !askResult && !askError && (
        <AntCard variant="outlined">
          <Empty
            image={Empty.PRESENTED_IMAGE_SIMPLE}
            description={
              <div className="space-y-1">
                <div className="text-[14px] font-medium text-ink">Ask the Audit Log</div>
                <div className="text-[13px] text-ink-2 max-w-lg mx-auto">
                  Select a quick forensic prompt or type your own question to receive a grounded
                  answer with cited log IDs and immutable hashes.
                </div>
              </div>
            }
          />
        </AntCard>
      )}

      {askResult && (
        <Spin spinning={askLoading} description="Querying audit logs…">
        <div className="space-y-5">
          {/* Grounded Answer Card */}
          <AntCard
            variant="outlined"
            title="Forensic Answer"
            extra={
              <div className="flex flex-wrap items-center gap-2">
                <Tag
                  variant="outlined"
                  color={getConfidenceColor(askResult.confidence)}
                  className="!text-[12px] !m-0 uppercase"
                >
                  Confidence: {askResult.confidence}
                </Tag>
                <Tag variant="outlined" className="font-mono tabular-nums !text-[12px] !m-0">
                  {askResult.analyzed_count} logs analyzed
                </Tag>
              </div>
            }
          >
            <div className="space-y-4">
              <p className="text-[14px] leading-relaxed text-ink whitespace-pre-line m-0">
                {askResult.answer}
              </p>

              {askLimitations.length > 0 && (
                <Alert
                  type="info"
                  showIcon
                  title="Analysis Scope & Limitations"
                  description={
                    <ul className="list-disc pl-4 m-0 space-y-1 text-[13px]">
                      {askLimitations.map((lim, idx) => (
                        <li key={idx}>{lim}</li>
                      ))}
                    </ul>
                  }
                />
              )}
            </div>
          </AntCard>

          {/* Cited Evidence Cards */}
          <AntCard
            variant="outlined"
            title="Cited Evidence"
            extra={
              <span className="font-mono text-[12px] tabular-nums text-ink-2">
                {askCitations.length} citation{askCitations.length === 1 ? '' : 's'}
              </span>
            }
          >
            {askCitations.length === 0 ? (
              <Empty
                image={Empty.PRESENTED_IMAGE_SIMPLE}
                description="No specific audit log entries were cited for this answer."
              />
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {askCitations.map((citation) => {
                  const statusMeta = getStatusTagMeta(citation.verification_status);
                  return (
                    <div
                      key={citation.log_id}
                      className="rounded-lg border border-line bg-surface-2 p-4 space-y-2.5 flex flex-col justify-between"
                    >
                      <div className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <div className="flex items-center gap-2">
                            <Link
                              to={`/admin/ledger/${citation.log_id}`}
                              className="font-mono text-[13px] tabular-nums font-semibold text-[var(--brand)] hover:underline no-underline"
                            >
                              #{citation.log_id}
                            </Link>
                            <span className="font-mono text-[12px] tabular-nums text-ink-2">
                              {formatUtcTimestamp(citation.timestamp)}
                            </span>
                          </div>
                          <Tag
                            variant="outlined"
                            color={statusMeta.color}
                            icon={statusMeta.icon}
                            className="!text-[12px] !m-0"
                          >
                            {statusMeta.label}
                          </Tag>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                          <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                            {citation.module}
                          </Tag>
                          <span className="font-mono text-[12px] text-ink-2">
                            {citation.event_type}
                          </span>
                        </div>

                        <p className="text-[13px] text-ink leading-relaxed m-0">
                          {citation.summary || 'No summary snippet provided.'}
                        </p>
                      </div>

                      <div className="pt-2 border-t border-line flex flex-wrap items-center justify-between gap-2">
                        <CopyableHash value={citation.payload_hash} prefix="SHA:" />
                        <CopyableHash value={citation.blockchain_tx_hash} prefix="TX:" />
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </AntCard>

          <ProvenanceStrip
            model_used={askResult.model_used}
            thinking_level={askResult.thinking_level}
            ai_provider={askResult.ai_provider}
            generated_at={askResult.generated_at}
            fallback_reason={askResult.fallback_reason}
          />
        </div>
        </Spin>
      )}
    </div>
  );

  return (
    <AppLayout heading="AI Audit Forensics">
      <Page
        title="AI Forensic Console"
        description="Executive compliance digests, hash-chain tamper investigations, and grounded natural-language audit Q&A."
        back={{ to: '/admin/ledger', label: 'Blockchain Audit Ledger' }}
      >
        {/* Shared Model Tier Bar */}
        <AntCard variant="outlined" styles={{ body: { padding: '14px 20px' } }}>
          <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-3">
              <span className="text-[13px] font-medium text-ink">Reasoning Tier:</span>
              <Segmented<AiTier>
                value={tier}
                onChange={(val) => setTier(val)}
                options={[
                  {
                    value: 'fast',
                    icon: <ThunderboltOutlined />,
                    label: 'Fast · gemini-3.5-flash-lite (MINIMAL)',
                  },
                  {
                    value: 'deep',
                    icon: <ExperimentOutlined />,
                    label: 'Deep · gemma-4-31b-it (HIGH)',
                  },
                ]}
              />
            </div>

            <p className="text-[12px] text-ink-2 m-0">
              All payloads are PII-redacted before sending to Google AI Studio and fall back
              deterministically to <span className="font-mono">rule_based</span> if offline or
              unconfigured.
            </p>
          </div>
        </AntCard>

        {/* 3 Forensic Tabs */}
        <AntCard variant="outlined" styles={{ body: { padding: '12px 20px 20px' } }}>
          <Tabs
            activeKey={activeTab}
            onChange={handleTabChange}
            items={[
              {
                key: 'digest',
                label: (
                  <span className="inline-flex items-center gap-1.5">
                    <FileTextOutlined />
                    <span>Executive Compliance Digest</span>
                  </span>
                ),
                children: digestTabContent,
              },
              {
                key: 'investigate',
                label: (
                  <span className="inline-flex items-center gap-1.5">
                    <SafetyCertificateOutlined />
                    <span>Tamper & Anomaly Investigator</span>
                  </span>
                ),
                children: investigateTabContent,
              },
              {
                key: 'ask',
                label: (
                  <span className="inline-flex items-center gap-1.5">
                    <QuestionCircleOutlined />
                    <span>Ask the Audit Log</span>
                  </span>
                ),
                children: askTabContent,
              },
            ]}
          />
        </AntCard>
      </Page>
    </AppLayout>
  );
}
