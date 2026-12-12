import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  Alert,
  App as AntApp,
  Badge as AntBadge,
  Button as AntButton,
  Card as AntCard,
  Collapse,
  DatePicker,
  Descriptions,
  Drawer,
  Empty,
  Input,
  Select,
  Skeleton,
  Space,
  Spin,
  Table,
  Tag,
  Timeline,
  Tooltip,
  Typography,
} from 'antd';
import type { TableColumnsType, TagProps } from 'antd';
import {
  CheckCircleOutlined,
  ClearOutlined,
  ClockCircleOutlined,
  CloseCircleOutlined,
  DownloadOutlined,
  ExperimentOutlined,
  EyeOutlined,
  ReloadOutlined,
  RobotOutlined,
  SafetyCertificateOutlined,
  ThunderboltOutlined,
  WarningOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { shortHash } from '../../components/common/Primitives';
import {
  auditApi,
  formatRoleLabel,
  formatUtcTimestamp,
  type AiTier,
  type AuditListFilters,
  type AuditLogItem,
  type AuditStatsPayload,
  type AuditVerificationEntry,
  type AuditVerificationStatus,
  type ChainHealthPayload,
  type PaginationMeta,
  type VerifyChainPayload,
  type VerifyLogPayload,
} from '../../services/auditUsers';

type RangePickerValue = React.ComponentProps<typeof DatePicker.RangePicker>['value'];

const PRESET_MODULES = [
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
];

const VERIFICATION_STATUS_OPTIONS: Array<{ value: AuditVerificationStatus; label: string }> = [
  { value: 'verified', label: 'Verified' },
  { value: 'unanchored', label: 'Unanchored' },
  { value: 'pending', label: 'Pending' },
  { value: 'tampered', label: 'Tampered' },
  { value: 'failed', label: 'Failed' },
];

const DEFAULT_PAGINATION: PaginationMeta = {
  current_page: 1,
  per_page: 20,
  total: 0,
  last_page: 1,
};

function getIntegrityMeta(status: string | null | undefined): {
  color: TagProps['color'];
  label: string;
  icon: React.ReactNode;
  alertType: 'success' | 'warning' | 'error' | 'info';
} {
  switch ((status ?? '').trim().toLowerCase()) {
    case 'verified':
      return {
        color: 'success',
        label: 'Verified',
        icon: <CheckCircleOutlined />,
        alertType: 'success',
      };
    case 'unanchored':
      return {
        color: 'warning',
        label: 'Unanchored',
        icon: <ClockCircleOutlined />,
        alertType: 'warning',
      };
    case 'pending':
      return {
        color: 'warning',
        label: 'Pending',
        icon: <ClockCircleOutlined />,
        alertType: 'warning',
      };
    case 'tampered':
      return {
        color: 'error',
        label: 'Tampered',
        icon: <CloseCircleOutlined />,
        alertType: 'error',
      };
    case 'failed':
      return {
        color: 'error',
        label: 'Failed',
        icon: <WarningOutlined />,
        alertType: 'error',
      };
    default:
      return {
        color: 'default',
        label: status ? status.toUpperCase() : 'Recorded',
        icon: <ClockCircleOutlined />,
        alertType: 'info',
      };
  }
}

function getAiProviderBadge(
  aiProvider: string | null | undefined,
  aiSummaryStatus: string | null | undefined
): { label: string; color: TagProps['color'] } {
  const provider = (aiProvider ?? '').toLowerCase();
  const status = (aiSummaryStatus ?? '').toLowerCase();

  if (status.includes('fallback') || provider === 'fallback') {
    return { label: 'Fallback', color: 'warning' };
  }
  if (provider.includes('rule') || status.includes('rule')) {
    return { label: 'Rule', color: 'default' };
  }
  if (
    provider.includes('gemini') ||
    provider.includes('gemma') ||
    provider.includes('google') ||
    provider.includes('ai')
  ) {
    return { label: 'Gemini', color: 'blue' };
  }
  if (status.includes('fail') || status.includes('error')) {
    return { label: 'Fallback', color: 'warning' };
  }
  return { label: 'Rule', color: 'default' };
}

function formatActorRole(actorRole: string | null | undefined, fallbackRole?: string | null): string {
  const role = actorRole ?? fallbackRole;
  if (!role) return 'System';
  if (role.toLowerCase() === 'internal_service') return 'Service';
  return formatRoleLabel(role);
}

function getBlockHeight(
  health: ChainHealthPayload | null,
  stats: AuditStatsPayload | null
): number | undefined {
  const nodeVal =
    health?.node_health?.block_count ??
    health?.node_health?.blocks ??
    health?.node_health?.total_blocks;
  if (typeof nodeVal === 'number') return nodeVal;

  const ledgerBlock = health?.ledger?.total_blocks ?? health?.ledger?.block_count;
  if (typeof ledgerBlock === 'number') return ledgerBlock;

  const statsBlock = stats?.ledger_integrity?.total_blocks ?? stats?.ledger_integrity?.block_count;
  if (typeof statsBlock === 'number') return statsBlock;

  return undefined;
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

export function LiveAuditPage() {
  const { id } = useParams<{ id?: string }>();
  const navigate = useNavigate();
  const { message } = AntApp.useApp();

  const parsedSelectedId = useMemo(() => {
    if (!id) return null;
    const numeric = Number(id);
    return Number.isInteger(numeric) && numeric > 0 ? numeric : null;
  }, [id]);
  const isInvalidIdParam = Boolean(id && parsedSelectedId === null);

  // Filters & pagination state
  const [searchInput, setSearchInput] = useState('');
  const [dateRange, setDateRange] = useState<RangePickerValue>(null);
  const [filters, setFilters] = useState<AuditListFilters>({
    page: 1,
    per_page: 20,
  });

  // Ledger list + KPI + health state
  const [rows, setRows] = useState<AuditLogItem[]>([]);
  const [pagination, setPagination] = useState<PaginationMeta>(DEFAULT_PAGINATION);
  const [stats, setStats] = useState<AuditStatsPayload | null>(null);
  const [health, setHealth] = useState<ChainHealthPayload | null>(null);
  const [healthError, setHealthError] = useState<string | null>(null);
  const [loadingList, setLoadingList] = useState(true);
  const [loadingHealth, setLoadingHealth] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  // Header actions state
  const [verifyingChain, setVerifyingChain] = useState(false);
  const [chainVerifyResult, setChainVerifyResult] = useState<VerifyChainPayload | null>(null);
  const [exporting, setExporting] = useState(false);

  // Drawer state
  const [detail, setDetail] = useState<AuditLogItem | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState<string | null>(null);
  const [verifyingLog, setVerifyingLog] = useState(false);
  const [anchoringLog, setAnchoringLog] = useState(false);
  const [summarizingTier, setSummarizingTier] = useState<AiTier | null>(null);
  const [verifyLogResult, setVerifyLogResult] = useState<VerifyLogPayload | null>(null);

  const listReqRef = useRef(0);
  const detailReqRef = useRef(0);

  // Debounce search input -> filters.search (300ms)
  useEffect(() => {
    const trimmed = searchInput.trim();
    if (trimmed === (filters.search ?? '')) return;

    const timer = window.setTimeout(() => {
      setFilters((prev) => ({
        ...prev,
        search: trimmed || undefined,
        page: 1,
      }));
    }, 300);

    return () => window.clearTimeout(timer);
  }, [searchInput, filters.search]);

  const fetchList = useCallback(async (activeFilters: AuditListFilters) => {
    const reqId = ++listReqRef.current;
    setLoadingList(true);
    setListError(null);
    try {
      const env = await auditApi.list(activeFilters);
      if (reqId !== listReqRef.current) return;
      setRows(Array.isArray(env.data?.items) ? env.data.items : []);
      setPagination(env.data?.pagination ?? DEFAULT_PAGINATION);
    } catch (err) {
      if (reqId !== listReqRef.current) return;
      setListError(err instanceof Error ? err.message : 'Unable to load audit ledger.');
    } finally {
      if (reqId === listReqRef.current) {
        setLoadingList(false);
      }
    }
  }, []);

  const fetchStatsAndHealth = useCallback(async () => {
    setLoadingHealth(true);
    setHealthError(null);
    const [statsRes, healthRes] = await Promise.allSettled([
      auditApi.stats(),
      auditApi.chainHealth(),
    ]);

    if (statsRes.status === 'fulfilled' && statsRes.value?.data) {
      setStats(statsRes.value.data);
    }

    if (healthRes.status === 'fulfilled' && healthRes.value?.data) {
      setHealth(healthRes.value.data);
    } else if (healthRes.status === 'rejected') {
      setHealthError(
        healthRes.reason instanceof Error ? healthRes.reason.message : 'Unable to reach node health endpoint.'
      );
    }
    setLoadingHealth(false);
  }, []);

  useEffect(() => {
    void fetchList(filters);
  }, [fetchList, filters]);

  useEffect(() => {
    void fetchStatsAndHealth();
  }, [fetchStatsAndHealth]);

  const fetchDetail = useCallback(async (logId: number) => {
    const reqId = ++detailReqRef.current;
    setDetailLoading(true);
    setDetailError(null);
    setVerifyLogResult(null);
    try {
      const env = await auditApi.show(logId);
      if (reqId !== detailReqRef.current) return;
      setDetail(env.data ?? null);
    } catch (err) {
      if (reqId !== detailReqRef.current) return;
      setDetail(null);
      setDetailError(err instanceof Error ? err.message : 'Unable to load audit record.');
    } finally {
      if (reqId === detailReqRef.current) {
        setDetailLoading(false);
      }
    }
  }, []);

  useEffect(() => {
    if (parsedSelectedId !== null) {
      void fetchDetail(parsedSelectedId);
    } else {
      detailReqRef.current += 1;
      setDetail(null);
      setDetailError(null);
      setVerifyLogResult(null);
    }
  }, [parsedSelectedId, fetchDetail]);

  const refreshAll = useCallback(() => {
    void fetchList(filters);
    void fetchStatsAndHealth();
    if (parsedSelectedId !== null) {
      void fetchDetail(parsedSelectedId);
    }
  }, [fetchList, fetchStatsAndHealth, fetchDetail, filters, parsedSelectedId]);

  const syncRowInTable = useCallback((updated: AuditLogItem) => {
    setRows((prev) => prev.map((row) => (row.id === updated.id ? { ...row, ...updated } : row)));
  }, []);

  const handleSearchEnter = (value: string) => {
    const trimmed = value.trim();
    setSearchInput(value);
    setFilters((prev) => ({
      ...prev,
      search: trimmed || undefined,
      page: 1,
    }));
  };

  const handleDateRangeChange = (dates: RangePickerValue) => {
    setDateRange(dates);
    setFilters((prev) => ({
      ...prev,
      date_from: dates?.[0]?.format('YYYY-MM-DD') || undefined,
      date_to: dates?.[1]?.format('YYYY-MM-DD') || undefined,
      page: 1,
    }));
  };

  const hasActiveFilters = Boolean(
    searchInput.trim() ||
      filters.search ||
      filters.module ||
      filters.verification_status ||
      filters.date_from ||
      filters.date_to
  );

  const handleResetFilters = () => {
    setSearchInput('');
    setDateRange(null);
    setFilters((prev) => ({
      page: 1,
      per_page: prev.per_page ?? 20,
    }));
  };

  const handleVerifyFullChain = async () => {
    setVerifyingChain(true);
    try {
      const env = await auditApi.verifyChain();
      const payload = env.data;
      setChainVerifyResult(payload);
      const tampered = Number(payload?.tampered_logs_count ?? 0);
      const unanchored = Number(payload?.unanchored_logs_count ?? 0);

      if (payload?.is_valid && tampered === 0 && unanchored === 0) {
        message.success('Full blockchain audit chain verified intact.');
      } else if (tampered > 0 || !payload?.is_valid) {
        message.error(`Chain verification flagged ${tampered} tampered record(s).`);
      } else {
        message.warning(`Chain links valid; ${unanchored} record(s) awaiting anchor.`);
      }

      void fetchList(filters);
      void fetchStatsAndHealth();
      if (parsedSelectedId !== null) {
        void fetchDetail(parsedSelectedId);
      }
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to verify full chain.');
    } finally {
      setVerifyingChain(false);
    }
  };

  const handleExportCsv = async () => {
    setExporting(true);
    try {
      const { page: _page, per_page: _perPage, ...exportFilters } = filters;
      await auditApi.exportCsv(exportFilters);
      message.success('Audit log CSV download started.');
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to export CSV.');
    } finally {
      setExporting(false);
    }
  };

  const handleVerifySingle = async () => {
    if (!detail) return;
    setVerifyingLog(true);
    try {
      const env = await auditApi.verify(detail.id);
      const res = env.data;
      setVerifyLogResult(res);
      if (res?.audit_log) {
        setDetail(res.audit_log);
        syncRowInTable(res.audit_log);
      }
      if (res?.is_valid) {
        message.success(`Record #${detail.id} cryptographic integrity verified.`);
      } else {
        message.warning(
          res?.verification?.discrepancy_reason ||
            `Record #${detail.id} verification status: ${res?.audit_log?.verification_status ?? 'flagged'}.`
        );
      }
      void fetchStatsAndHealth();
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to verify record.');
    } finally {
      setVerifyingLog(false);
    }
  };

  const handleAnchorSingle = async () => {
    if (!detail) return;
    setAnchoringLog(true);
    try {
      const env = await auditApi.anchor(detail.id);
      if (env.data) {
        setDetail(env.data);
        syncRowInTable(env.data);
      }
      message.success(`Record #${detail.id} anchored to ledger.`);
      void fetchStatsAndHealth();
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to re-anchor record.');
    } finally {
      setAnchoringLog(false);
    }
  };

  const handleSummarizeSingle = async (tier: AiTier) => {
    if (!detail) return;
    setSummarizingTier(tier);
    try {
      const env = await auditApi.summarize(detail.id, tier);
      if (env.data) {
        setDetail(env.data);
        syncRowInTable(env.data);
      }
      message.success(
        tier === 'deep'
          ? `Deep explanation regenerated for #${detail.id}.`
          : `Quick summary regenerated for #${detail.id}.`
      );
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to regenerate AI summary.');
    } finally {
      setSummarizingTier(null);
    }
  };

  // Module options merging presets + live stats.by_module keys
  const moduleOptions = useMemo(() => {
    const counts = stats?.by_module ?? {};
    const seen = new Set<string>();
    const orderedKeys: string[] = [];

    for (const mod of PRESET_MODULES) {
      if (!seen.has(mod)) {
        seen.add(mod);
        orderedKeys.push(mod);
      }
    }
    for (const mod of Object.keys(counts)) {
      if (mod && !seen.has(mod)) {
        seen.add(mod);
        orderedKeys.push(mod);
      }
    }

    return orderedKeys.map((mod) => ({
      value: mod,
      label: typeof counts[mod] === 'number' ? `${mod} (${counts[mod]})` : mod,
    }));
  }, [stats]);

  // KPI calculations
  const hasSummaryCounts = Boolean(stats || health?.db_summary);
  const totalRecords = stats?.total_logs ?? health?.db_summary?.total_logs ?? 0;
  const verifiedRecords =
    stats?.by_verification_status?.verified ?? health?.db_summary?.verified_logs ?? 0;
  const unanchoredRecords =
    (stats?.by_verification_status?.unanchored ?? health?.db_summary?.unanchored_logs ?? 0) +
    (stats?.by_verification_status?.pending ?? health?.db_summary?.pending_logs ?? 0);
  const flaggedRecords =
    (stats?.by_verification_status?.tampered ?? health?.db_summary?.tampered_logs ?? 0) +
    (stats?.by_verification_status?.failed ?? health?.db_summary?.failed_logs ?? 0);

  // Chain health badge metadata
  const blockHeight = getBlockHeight(health, stats);
  const driverLabel =
    health?.driver === 'http'
      ? 'HTTP Node'
      : health
        ? 'Embedded Ledger'
        : loadingHealth
          ? 'Checking Node…'
          : 'Node Offline';

  const healthTooltipContent = health ? (
    <div className="space-y-1 text-[12px]">
      <div>
        <span className="opacity-75">Provider:</span>{' '}
        <span className="font-mono">{health.provider || '—'}</span>
      </div>
      {blockHeight !== undefined && (
        <div>
          <span className="opacity-75">Block Height:</span>{' '}
          <span className="font-mono tabular-nums">#{blockHeight.toLocaleString()}</span>
        </div>
      )}
      <div>
        <span className="opacity-75">Anchored / Unanchored:</span>{' '}
        <span className="font-mono tabular-nums">
          {health.db_summary?.anchored_logs ?? 0} / {health.db_summary?.unanchored_logs ?? 0}
        </span>
      </div>
      {health.base_url && (
        <div>
          <span className="opacity-75">Endpoint:</span>{' '}
          <span className="font-mono break-all">{health.base_url}</span>
        </div>
      )}
      {!health.reachable && health.error && (
        <div className="text-[var(--attention)]">Error: {health.error}</div>
      )}
    </div>
  ) : (
    <span className="text-[12px]">
      {healthError || (loadingHealth ? 'Checking blockchain node health…' : 'Node status unavailable')}
    </span>
  );

  // Table columns
  const columns: TableColumnsType<AuditLogItem> = [
    {
      title: '#ID',
      dataIndex: 'id',
      key: 'id',
      width: 90,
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
      width: 175,
      render: (ts: string | null) => (
        <Tooltip title={ts || 'No UTC timestamp'}>
          <span className="font-mono text-[12px] tabular-nums text-ink-2 whitespace-nowrap">
            {formatUtcTimestamp(ts)}
          </span>
        </Tooltip>
      ),
    },
    {
      title: 'Actor',
      key: 'actor',
      width: 185,
      render: (_, record) => {
        const actorName =
          record.actor?.name ||
          (record.actor_role === 'internal_service' ? 'Internal Service' : 'System');
        const roleText = formatActorRole(record.actor_role, record.actor?.role);
        return (
          <div className="min-w-0 space-y-1">
            <div className="text-[13px] font-medium text-ink truncate max-w-[165px]">{actorName}</div>
            <Tag variant="outlined" color="default" className="!text-[12px] !m-0">
              {roleText}
            </Tag>
          </div>
        );
      },
    },
    {
      title: 'Module & Event',
      key: 'module_event',
      width: 210,
      render: (_, record) => (
        <div className="min-w-0 space-y-1">
          <div>
            <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
              {record.module || 'system'}
            </Tag>
          </div>
          <div className="font-mono text-[12px] text-ink-2 truncate max-w-[195px]">
            {record.event_type || record.action || '—'}
          </div>
        </div>
      ),
    },
    {
      title: 'AI Narrative',
      key: 'ai_narrative',
      width: 270,
      render: (_, record) => {
        const aiBadge = getAiProviderBadge(record.ai_provider, record.ai_summary_status);
        const narrative = record.summarize_message || record.action || 'No narrative recorded.';
        return (
          <div className="min-w-0 space-y-1">
            <p className="text-[13px] leading-[18px] text-ink line-clamp-2 m-0" title={narrative}>
              {narrative}
            </p>
            <Tag variant="outlined" color={aiBadge.color} className="!text-[12px] !m-0">
              {aiBadge.label}
            </Tag>
          </div>
        );
      },
    },
    {
      title: 'Hash Proof',
      key: 'hash_proof',
      width: 195,
      render: (_, record) => (
        <div className="flex flex-col gap-1">
          <CopyableHash value={record.payload_hash} prefix="SHA:" />
          <CopyableHash value={record.blockchain_tx_hash} prefix="TX: " />
        </div>
      ),
    },
    {
      title: 'Integrity',
      dataIndex: 'verification_status',
      key: 'verification_status',
      width: 135,
      render: (status: string) => {
        const meta = getIntegrityMeta(status);
        return (
          <Tag variant="outlined" color={meta.color} icon={meta.icon} className="!text-[12px] !m-0">
            {meta.label}
          </Tag>
        );
      },
    },
    {
      title: 'Action',
      key: 'action',
      width: 105,
      fixed: 'right',
      render: (_, record) => (
        <AntButton
          size="small"
          icon={<EyeOutlined />}
          onClick={() => navigate(`/admin/ledger/${record.id}`)}
        >
          Inspect
        </AntButton>
      ),
    },
  ];

  // Drawer helpers
  const detailStatusMeta = getIntegrityMeta(detail?.verification_status);
  const canReAnchor = Boolean(
    detail && ['unanchored', 'pending', 'failed'].includes((detail.verification_status ?? '').trim().toLowerCase())
  );
  const detailAiBadge = getAiProviderBadge(detail?.ai_provider, detail?.ai_summary_status);
  const verificationsList: AuditVerificationEntry[] = Array.isArray(detail?.verifications)
    ? detail.verifications
    : [];

  const chainAlertProps = useMemo(() => {
    if (!chainVerifyResult) return null;
    const tampered = Number(chainVerifyResult.tampered_logs_count ?? 0);
    const unanchored = Number(chainVerifyResult.unanchored_logs_count ?? 0);
    const verified = Number(chainVerifyResult.verified_logs_count ?? 0);
    const discrepancies = Array.isArray(chainVerifyResult.discrepancies)
      ? chainVerifyResult.discrepancies
      : [];

    const type: 'success' | 'warning' | 'error' =
      chainVerifyResult.is_valid && tampered === 0 && unanchored === 0
        ? 'success'
        : tampered > 0 || !chainVerifyResult.is_valid
          ? 'error'
          : 'warning';

    const title =
      type === 'success'
        ? 'Full Chain Verification Passed'
        : type === 'error'
          ? 'Chain Verification Found Integrity Issues'
          : 'Chain Links Verified (Unanchored Records Pending)';

    return { type, title, tampered, unanchored, verified, discrepancies };
  }, [chainVerifyResult]);

  return (
    <AppLayout heading="Blockchain Audit Ledger">
      <Page
        title="Blockchain Audit Ledger"
        description="Immutable SHA-256 hash chain, node anchoring health, cryptographic proof inspection, and AI forensic intelligence."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Tooltip title={healthTooltipContent}>
              <Tag
                variant="outlined"
                className="!inline-flex !items-center !gap-2 !px-2.5 !py-1 !text-[12px] !m-0 bg-surface"
              >
                {loadingHealth && !health ? (
                  <Spin size="small" />
                ) : (
                  <AntBadge
                    status={
                      health
                        ? health.reachable
                          ? 'success'
                          : 'error'
                        : 'error'
                    }
                  />
                )}
                <span className="font-medium text-ink">{driverLabel}</span>
                {blockHeight !== undefined && (
                  <span className="font-mono tabular-nums text-ink-2">
                    #{blockHeight.toLocaleString()}
                  </span>
                )}
              </Tag>
            </Tooltip>

            <AntButton
              icon={<SafetyCertificateOutlined />}
              loading={verifyingChain}
              onClick={() => void handleVerifyFullChain()}
            >
              Verify Full Chain
            </AntButton>

            <AntButton
              icon={<DownloadOutlined />}
              loading={exporting}
              onClick={() => void handleExportCsv()}
            >
              Export CSV
            </AntButton>

            <AntButton
              type="primary"
              icon={<RobotOutlined />}
              onClick={() => navigate('/admin/ledger/ai')}
            >
              AI Forensics
            </AntButton>
          </div>
        }
      >
        {chainAlertProps && (
          <Alert
            type={chainAlertProps.type}
            showIcon
            closable={{ onClose: () => setChainVerifyResult(null) }}
            title={chainAlertProps.title}
            description={
              <div className="space-y-2">
                <div className="flex flex-wrap items-center gap-3 font-mono text-[12px] tabular-nums">
                  <span>Verified: {chainAlertProps.verified.toLocaleString()}</span>
                  <span>Unanchored: {chainAlertProps.unanchored.toLocaleString()}</span>
                  <span>Tampered: {chainAlertProps.tampered.toLocaleString()}</span>
                  {chainVerifyResult?.ledger_integrity?.message && (
                    <span className="font-sans text-ink-2">
                      · {String(chainVerifyResult.ledger_integrity.message)}
                    </span>
                  )}
                </div>
                {chainAlertProps.discrepancies.length > 0 && (
                  <div className="flex flex-wrap items-center gap-1.5">
                    <span className="text-[12px] text-ink-2">Discrepancies:</span>
                    {chainAlertProps.discrepancies.map((d) => (
                      <Tooltip key={d.log_id} title={d.reason || d.status || 'Inspect discrepancy'}>
                        <Link to={`/admin/ledger/${d.log_id}`} className="no-underline">
                          <Tag
                            variant="outlined"
                            color="error"
                            className="cursor-pointer font-mono tabular-nums !text-[12px] !m-0"
                          >
                            #{d.log_id}
                          </Tag>
                        </Link>
                      </Tooltip>
                    ))}
                  </div>
                )}
              </div>
            }
          />
        )}

        {listError && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Unable to load audit records"
            description={listError}
            action={
              <AntButton size="small" onClick={refreshAll}>
                Retry
              </AntButton>
            }
          />
        )}

        {/* 4 KPI StatCards: 2x2 on mobile, 4 columns on desktop */}
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <StatCard
            label="Total Audit Records"
            value={hasSummaryCounts ? totalRecords.toLocaleString() : '—'}
            loading={loadingHealth && !hasSummaryCounts}
            hint={
              stats?.total_verifications !== undefined
                ? `${stats.total_verifications.toLocaleString()} verification checks`
                : undefined
            }
          />
          <StatCard
            label="Verified on Chain"
            value={hasSummaryCounts ? verifiedRecords.toLocaleString() : '—'}
            loading={loadingHealth && !hasSummaryCounts}
            change={
              hasSummaryCounts && totalRecords > 0
                ? `${Math.round((verifiedRecords / totalRecords) * 100)}%`
                : undefined
            }
            trend={verifiedRecords > 0 ? 'up' : 'neutral'}
            hint={stats?.active_blockchain_provider ? `Provider: ${stats.active_blockchain_provider}` : undefined}
          />
          <StatCard
            label="Unanchored / Pending"
            value={hasSummaryCounts ? unanchoredRecords.toLocaleString() : '—'}
            loading={loadingHealth && !hasSummaryCounts}
            change={unanchoredRecords > 0 ? 'Awaiting anchor' : undefined}
            trend="neutral"
            hint="Queued or unconfirmed entries"
          />
          <StatCard
            label="Tampered / Flagged"
            value={hasSummaryCounts ? flaggedRecords.toLocaleString() : '—'}
            loading={loadingHealth && !hasSummaryCounts}
            change={flaggedRecords > 0 ? 'Attention' : hasSummaryCounts ? 'Intact' : undefined}
            trend={flaggedRecords > 0 ? 'down' : 'up'}
            hint={flaggedRecords > 0 ? 'Requires immediate forensic review' : 'No hash discrepancies'}
            className={flaggedRecords > 0 ? 'border-[var(--attention)]/50' : ''}
          />
        </div>

        {/* Filter Bar */}
        <AntCard variant="outlined" styles={{ body: { padding: '16px 20px' } }}>
          <div className="flex flex-wrap items-center gap-3">
            <div className="w-full md:flex-1 md:min-w-[260px]">
              <Input.Search
                allowClear
                value={searchInput}
                placeholder="Search action, summary, hash, request ID..."
                aria-label="Search audit logs"
                onChange={(e) => {
                  const val = e.target.value;
                  setSearchInput(val);
                  if (!val) {
                    setFilters((prev) => ({ ...prev, search: undefined, page: 1 }));
                  }
                }}
                onSearch={handleSearchEnter}
              />
            </div>

            <Select
              allowClear
              showSearch
              placeholder="Module"
              aria-label="Filter by module"
              value={filters.module}
              options={moduleOptions}
              onChange={(val) =>
                setFilters((prev) => ({ ...prev, module: val || undefined, page: 1 }))
              }
              className="w-full sm:w-[190px]"
            />

            <Select
              allowClear
              placeholder="Integrity status"
              aria-label="Filter by integrity status"
              value={filters.verification_status}
              options={VERIFICATION_STATUS_OPTIONS}
              onChange={(val) =>
                setFilters((prev) => ({
                  ...prev,
                  verification_status: val || undefined,
                  page: 1,
                }))
              }
              className="w-full sm:w-[175px]"
            />

            <DatePicker.RangePicker
              value={dateRange}
              onChange={handleDateRangeChange}
              placeholder={['From date', 'To date']}
              className="w-full sm:w-auto"
            />

            <div className="flex items-center gap-2 ml-auto">
              {hasActiveFilters && (
                <AntButton icon={<ClearOutlined />} onClick={handleResetFilters}>
                  Reset
                </AntButton>
              )}
              <AntButton
                icon={<ReloadOutlined />}
                loading={loadingList || loadingHealth}
                onClick={refreshAll}
              >
                Refresh
              </AntButton>
            </div>
          </div>
        </AntCard>

        {/* Audit Log Table */}
        <AntCard
          variant="outlined"
          styles={{ body: { padding: 0 } }}
          className="overflow-hidden"
        >
          <Table<AuditLogItem>
            rowKey="id"
            size="middle"
            columns={columns}
            dataSource={rows}
            loading={loadingList}
            scroll={{ x: 1080 }}
            locale={{
              emptyText: (
                <Empty
                  image={Empty.PRESENTED_IMAGE_SIMPLE}
                  description={
                    <div className="space-y-1">
                      <div className="text-[14px] font-medium text-ink">
                        {hasActiveFilters ? 'No matching audit records' : 'No audit records recorded'}
                      </div>
                      <div className="text-[13px] text-ink-2">
                        {hasActiveFilters
                          ? 'Try adjusting your module, date range, or search filters.'
                          : 'Cryptographic activity entries will appear here automatically.'}
                      </div>
                    </div>
                  }
                >
                  {hasActiveFilters && (
                    <AntButton size="small" onClick={handleResetFilters}>
                      Reset filters
                    </AntButton>
                  )}
                </Empty>
              ),
            }}
            pagination={{
              current: pagination.current_page,
              pageSize: pagination.per_page,
              total: pagination.total,
              pageSizeOptions: ['10', '20', '50'],
              showSizeChanger: true,
              showTotal: (total, range) => (
                <span className="font-mono text-[12px] tabular-nums text-ink-2">
                  {range[0]}–{range[1]} of {total.toLocaleString()} records
                </span>
              ),
              onChange: (nextPage, nextPageSize) => {
                setFilters((prev) => ({
                  ...prev,
                  page: nextPageSize !== prev.per_page ? 1 : nextPage,
                  per_page: nextPageSize,
                }));
              },
            }}
          />
        </AntCard>
      </Page>

      {/* Log Detail & Cryptographic Proof Drawer */}
      <Drawer
        open={Boolean(id)}
        size="large"
        destroyOnHidden
        onClose={() => navigate('/admin/ledger')}
        title={
          <div className="flex flex-wrap items-center gap-2">
            <span className="font-mono tabular-nums">
              {parsedSelectedId !== null ? `Audit Record #${parsedSelectedId}` : 'Audit Record'}
            </span>
            {detail && (
              <Tag
                variant="outlined"
                color={detailStatusMeta.color}
                icon={detailStatusMeta.icon}
                className="!text-[12px] !m-0"
              >
                {detailStatusMeta.label}
              </Tag>
            )}
          </div>
        }
      >
        {isInvalidIdParam ? (
          <Alert
            type="error"
            showIcon
            title="Invalid audit log ID"
            description={`"${id}" is not a valid numeric audit record identifier.`}
            action={
              <AntButton size="small" onClick={() => navigate('/admin/ledger')}>
                Back to Ledger
              </AntButton>
            }
          />
        ) : detailLoading ? (
          <div className="space-y-4">
            <Skeleton active paragraph={{ rows: 4 }} />
            <Skeleton active paragraph={{ rows: 6 }} />
          </div>
        ) : detailError ? (
          <Alert
            type="error"
            showIcon
            title="Unable to load audit record"
            description={detailError}
            action={
              parsedSelectedId !== null ? (
                <AntButton size="small" onClick={() => void fetchDetail(parsedSelectedId)}>
                  Retry
                </AntButton>
              ) : undefined
            }
          />
        ) : detail ? (
          <div className="space-y-5">
            {/* Integrity Status Banner */}
            <Alert
              type={detailStatusMeta.alertType}
              showIcon
              title={`Integrity Status: ${detailStatusMeta.label}`}
              description={
                detail.latest_verification?.discrepancy_reason
                  ? detail.latest_verification.discrepancy_reason
                  : (detail.verification_status ?? '').trim().toLowerCase() === 'verified'
                    ? 'Computed SHA-256 payload hash, previous chain link, and ledger anchor match.'
                    : canReAnchor
                      ? 'Record hash is stored locally and awaiting blockchain anchor confirmation.'
                      : 'Review cryptographic proof and verification history below.'
              }
            />

            {/* Verification action result banner */}
            {verifyLogResult && (
              <Alert
                type={verifyLogResult.is_valid ? 'success' : 'error'}
                showIcon
                closable={{ onClose: () => setVerifyLogResult(null) }}
                title={
                  verifyLogResult.is_valid
                    ? 'Cryptographic verification succeeded'
                    : 'Verification reported discrepancy'
                }
                description={
                  <div className="space-y-1 text-[12px] font-mono tabular-nums">
                    <div>
                      previous_hash_valid: {String(verifyLogResult.verification?.previous_hash_valid)} ·
                      blockchain_match: {String(verifyLogResult.verification?.blockchain_match)}
                    </div>
                    {verifyLogResult.verification?.discrepancy_reason && (
                      <div className="font-sans text-[13px]">
                        {verifyLogResult.verification.discrepancy_reason}
                      </div>
                    )}
                  </div>
                }
              />
            )}

            {/* Action Toolbar */}
            <Space wrap>
              <AntButton
                type="primary"
                icon={<SafetyCertificateOutlined />}
                loading={verifyingLog}
                onClick={() => void handleVerifySingle()}
              >
                Verify Now
              </AntButton>

              {canReAnchor && (
                <AntButton
                  icon={<ReloadOutlined />}
                  loading={anchoringLog}
                  onClick={() => void handleAnchorSingle()}
                >
                  Re-Anchor
                </AntButton>
              )}

              <AntButton
                icon={<RobotOutlined />}
                onClick={() =>
                  navigate(`/admin/ledger/ai?tab=investigate&log_id=${detail.id}`)
                }
              >
                Investigate in AI
              </AntButton>
            </Space>

            {/* AI Summary Card */}
            <AntCard
              variant="outlined"
              size="small"
              title="AI Narrative Summary"
              extra={
                <div className="flex items-center gap-1.5">
                  <Tag variant="outlined" color={detailAiBadge.color} className="!text-[12px] !m-0">
                    {detailAiBadge.label}
                  </Tag>
                  {detail.ai_summary_status && (
                    <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                      {detail.ai_summary_status}
                    </Tag>
                  )}
                </div>
              }
            >
              <div className="space-y-3">
                <p className="text-[14px] leading-relaxed text-ink m-0">
                  {detail.summarize_message || 'No narrative summary recorded yet.'}
                </p>
                <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-line">
                  <AntButton
                    size="small"
                    icon={<ThunderboltOutlined />}
                    loading={summarizingTier === 'fast'}
                    disabled={summarizingTier !== null && summarizingTier !== 'fast'}
                    onClick={() => void handleSummarizeSingle('fast')}
                  >
                    Quick Summary (Fast)
                  </AntButton>
                  <AntButton
                    size="small"
                    icon={<ExperimentOutlined />}
                    loading={summarizingTier === 'deep'}
                    disabled={summarizingTier !== null && summarizingTier !== 'deep'}
                    onClick={() => void handleSummarizeSingle('deep')}
                  >
                    Deep Explain
                  </AntButton>
                </div>
              </div>
            </AntCard>

            {/* Cryptographic Proof */}
            <AntCard variant="outlined" size="small" title="Cryptographic Proof & Metadata">
              <Descriptions
                bordered
                size="small"
                column={1}
                styles={{
                  label: { width: 170, fontSize: 13 },
                  content: { fontSize: 13 },
                }}
                items={[
                  {
                    key: 'actor',
                    label: 'Actor & Role',
                    children: (
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium text-ink">
                          {detail.actor?.name ||
                            (detail.actor_role === 'internal_service'
                              ? 'Internal Service'
                              : 'System')}
                        </span>
                        <Tag variant="outlined" className="!text-[12px] !m-0">
                          {formatActorRole(detail.actor_role, detail.actor?.role)}
                        </Tag>
                      </div>
                    ),
                  },
                  {
                    key: 'event',
                    label: 'Module & Event',
                    children: (
                      <div className="flex flex-wrap items-center gap-2">
                        <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                          {detail.module}
                        </Tag>
                        <span className="font-mono text-[12px] text-ink-2">
                          {detail.event_type} · {detail.action}
                        </span>
                      </div>
                    ),
                  },
                  {
                    key: 'payload_hash',
                    label: 'payload_hash',
                    children: detail.payload_hash ? (
                      <Typography.Text
                        copyable={{ text: detail.payload_hash }}
                        code
                        className="font-mono !text-[12px] tabular-nums break-all !m-0"
                      >
                        {detail.payload_hash}
                      </Typography.Text>
                    ) : (
                      <span className="font-mono text-[12px] text-ink-3">—</span>
                    ),
                  },
                  {
                    key: 'previous_hash',
                    label: 'previous_hash',
                    children: detail.previous_hash ? (
                      <Typography.Text
                        copyable={{ text: detail.previous_hash }}
                        code
                        className="font-mono !text-[12px] tabular-nums break-all !m-0"
                      >
                        {detail.previous_hash}
                      </Typography.Text>
                    ) : (
                      <span className="font-mono text-[12px] text-ink-3">—</span>
                    ),
                  },
                  {
                    key: 'blockchain_tx_hash',
                    label: 'blockchain_tx_hash',
                    children: detail.blockchain_tx_hash ? (
                      <Typography.Text
                        copyable={{ text: detail.blockchain_tx_hash }}
                        code
                        className="font-mono !text-[12px] tabular-nums break-all !m-0"
                      >
                        {detail.blockchain_tx_hash}
                      </Typography.Text>
                    ) : (
                      <span className="font-mono text-[12px] text-ink-3">—</span>
                    ),
                  },
                  {
                    key: 'block_provider',
                    label: 'Block & Provider',
                    children: (
                      <div className="flex flex-wrap items-center gap-2 font-mono text-[12px] tabular-nums">
                        <span>
                          Block:{' '}
                          {detail.blockchain_block_index !== null &&
                          detail.blockchain_block_index !== undefined
                            ? `#${detail.blockchain_block_index}`
                            : '—'}
                        </span>
                        <span>·</span>
                        <span>Provider: {detail.blockchain_provider || '—'}</span>
                      </div>
                    ),
                  },
                  {
                    key: 'request_id',
                    label: 'request_id',
                    children: detail.request_id ? (
                      <Typography.Text
                        copyable={{ text: detail.request_id }}
                        code
                        className="font-mono !text-[12px] tabular-nums break-all !m-0"
                      >
                        {detail.request_id}
                      </Typography.Text>
                    ) : (
                      <span className="font-mono text-[12px] text-ink-3">—</span>
                    ),
                  },
                  {
                    key: 'ip',
                    label: 'Source IP',
                    children: (
                      <span className="font-mono text-[12px] tabular-nums">
                        {detail.ip || '—'}
                      </span>
                    ),
                  },
                  {
                    key: 'verified_at',
                    label: 'verified_at',
                    children: (
                      <span className="font-mono text-[12px] tabular-nums">
                        {formatUtcTimestamp(detail.verified_at)}
                      </span>
                    ),
                  },
                  {
                    key: 'timestamp',
                    label: 'timestamp',
                    children: (
                      <div className="font-mono text-[12px] tabular-nums space-y-0.5">
                        <div>{formatUtcTimestamp(detail.timestamp)}</div>
                        {detail.timestamp && (
                          <div className="text-ink-3">{detail.timestamp}</div>
                        )}
                      </div>
                    ),
                  },
                ]}
              />
            </AntCard>

            {/* Raw Redacted JSON Payload */}
            <Collapse
              items={[
                {
                  key: 'raw-payload',
                  label: 'Raw Redacted JSON Payload',
                  children: (
                    <pre className="font-mono text-[12px] bg-surface-2 border border-line rounded-md p-3 overflow-x-auto max-h-80 m-0 text-ink">
                      {JSON.stringify(detail.action_payload ?? {}, null, 2)}
                    </pre>
                  ),
                },
              ]}
            />

            {/* Verification History Timeline */}
            <AntCard variant="outlined" size="small" title="Verification History">
              {verificationsList.length === 0 ? (
                <Empty
                  image={Empty.PRESENTED_IMAGE_SIMPLE}
                  description="No verification checks recorded for this entry yet."
                />
              ) : (
                <Timeline
                  items={verificationsList.map((entry) => ({
                    key: entry.id,
                    color: entry.is_valid ? 'green' : 'red',
                    content: (
                      <div className="space-y-1.5 pb-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <Tag
                            variant="outlined"
                            color={entry.is_valid ? 'success' : 'error'}
                            className="!text-[12px] !m-0"
                          >
                            {entry.is_valid ? 'Valid' : 'Discrepancy'}
                          </Tag>
                          <span className="font-mono text-[12px] tabular-nums text-ink-2">
                            {formatUtcTimestamp(entry.verified_at ?? entry.created_at)}
                          </span>
                          {entry.provider && (
                            <Tag variant="outlined" className="font-mono !text-[12px] !m-0">
                              {entry.provider}
                            </Tag>
                          )}
                        </div>
                        <div className="text-[13px] text-ink-2">
                          Verified by:{' '}
                          <span className="text-ink font-medium">
                            {entry.verified_by?.name || 'System'}
                          </span>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                          <Tag
                            variant="outlined"
                            color={entry.previous_hash_valid ? 'success' : 'error'}
                            className="font-mono !text-[12px] !m-0"
                          >
                            prev_hash: {entry.previous_hash_valid ? 'match' : 'mismatch'}
                          </Tag>
                          <Tag
                            variant="outlined"
                            color={entry.blockchain_match ? 'success' : 'error'}
                            className="font-mono !text-[12px] !m-0"
                          >
                            chain_match: {entry.blockchain_match ? 'match' : 'mismatch'}
                          </Tag>
                        </div>
                        {entry.discrepancy_reason && (
                          <div className="text-[12px] text-[var(--attention)]">
                            {entry.discrepancy_reason}
                          </div>
                        )}
                      </div>
                    ),
                  }))}
                />
              )}
            </AntCard>
          </div>
        ) : null}
      </Drawer>
    </AppLayout>
  );
}
