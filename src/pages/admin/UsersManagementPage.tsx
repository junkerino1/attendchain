import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Alert,
  App,
  Avatar,
  Button as AntButton,
  Card,
  Form,
  Input,
  Modal,
  Popconfirm,
  Select,
  Space,
  Table,
  Tag,
  Tooltip,
  Upload,
} from 'antd';
import type { TagProps } from 'antd';
import type { ColumnsType } from 'antd/es/table';
import type { RcFile, UploadFile } from 'antd/es/upload/interface';
import {
  CheckCircleOutlined,
  ClearOutlined,
  ClockCircleOutlined,
  DownloadOutlined,
  EditOutlined,
  GoogleOutlined,
  KeyOutlined,
  ReloadOutlined,
  StopOutlined,
  UploadOutlined,
  UserAddOutlined,
  UserOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { StatCard } from '../../components/common/StatCard';
import { useAuth } from '../../context/AuthContext';
import {
  formatRoleLabel,
  formatUtcTimestamp,
  normalizeDisplayRole,
  userApi,
  type BackendUserStatus,
  type PaginationMeta,
  type UserListFilters,
  type UserProfileRecord,
  type UserProvisioningOptions,
  type UserStatsPayload,
} from '../../services/auditUsers';

const MAX_PROFILE_PHOTO_BYTES = 10 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);

const ROLE_FILTER_OPTIONS = [
  { value: 'admin', label: 'Faculty Admin' },
  { value: 'tutor', label: 'Tutor' },
  { value: 'student', label: 'Student' },
  { value: 'parent', label: 'Parent / Guardian' },
];

const STATUS_OPTIONS: Array<{ value: BackendUserStatus; label: string }> = [
  { value: 'active', label: 'Active' },
  { value: 'pending', label: 'Pending' },
  { value: 'suspended', label: 'Suspended' },
];

interface CreateUserFormValues {
  name: string;
  email: string;
  role: 'student' | 'tutor' | 'admin' | 'parent';
  status: BackendUserStatus;
  password?: string;
  student_number?: string;
  cohort_id?: number;
  staff_number?: string;
  faculty_id?: number;
  student_ids?: number[];
}

interface EditUserFormValues {
  name: string;
  profile_picture_url?: string;
}

interface BulkConfirmState {
  targetStatus: BackendUserStatus;
  ids: number[];
}

function getErrorMessage(err: unknown, fallback: string): string {
  if (err instanceof Error && err.message.trim()) return err.message.trim();
  return fallback;
}

function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'U';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function getRoleTagColor(role: string | null | undefined): TagProps['color'] {
  switch (normalizeDisplayRole(role)) {
    case 'admin':
      return 'blue';
    case 'tutor':
      return 'cyan';
    case 'student':
    case 'parent':
    default:
      return 'default';
  }
}

function getStatusTagProps(status: BackendUserStatus | null | undefined): {
  color: TagProps['color'];
  label: string;
} {
  switch (status) {
    case 'active':
      return { color: 'success', label: 'Active' };
    case 'pending':
      return { color: 'warning', label: 'Pending' };
    case 'suspended':
      return { color: 'error', label: 'Suspended' };
    default:
      return { color: 'default', label: 'Unknown' };
  }
}

function isValidPictureUrl(value: string): boolean {
  const trimmed = value.trim();
  if (!trimmed) return true;
  if (trimmed.startsWith('/')) return true;
  try {
    const parsed = new URL(trimmed);
    return parsed.protocol === 'http:' || parsed.protocol === 'https:';
  } catch {
    return false;
  }
}

export const UsersManagementPage: React.FC = () => {
  const { message } = App.useApp();
  const { user: currentUser } = useAuth();

  // Directory table & stats state
  const [users, setUsers] = useState<UserProfileRecord[]>([]);
  const [pagination, setPagination] = useState<PaginationMeta>({
    current_page: 1,
    per_page: 20,
    total: 0,
    last_page: 1,
  });
  const [stats, setStats] = useState<UserStatsPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [statsLoading, setStatsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);

  // Filters
  const [searchInput, setSearchInput] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState<string | undefined>(undefined);
  const [statusFilter, setStatusFilter] = useState<BackendUserStatus | undefined>(undefined);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [reloadNonce, setReloadNonce] = useState(0);

  // Selection & bulk status modal
  const [selectedRowKeys, setSelectedRowKeys] = useState<React.Key[]>([]);
  const [bulkConfirm, setBulkConfirm] = useState<BulkConfirmState | null>(null);
  const [bulkReason, setBulkReason] = useState('');
  const [bulkSubmitting, setBulkSubmitting] = useState(false);
  const [bulkError, setBulkError] = useState<string | null>(null);
  const [rowStatusBusyId, setRowStatusBusyId] = useState<number | null>(null);

  // Provisioning options & Create modal
  const [options, setOptions] = useState<UserProvisioningOptions | null>(null);
  const [optionsLoading, setOptionsLoading] = useState(false);
  const [optionsError, setOptionsError] = useState<string | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [createSubmitting, setCreateSubmitting] = useState(false);
  const [createError, setCreateError] = useState<string | null>(null);
  const [createFileList, setCreateFileList] = useState<UploadFile[]>([]);
  const [createForm] = Form.useForm<CreateUserFormValues>();
  const watchedRole = Form.useWatch('role', createForm);

  // Edit modal
  const [editingUser, setEditingUser] = useState<UserProfileRecord | null>(null);
  const [editSubmitting, setEditSubmitting] = useState(false);
  const [editError, setEditError] = useState<string | null>(null);
  const [editFileList, setEditFileList] = useState<UploadFile[]>([]);
  const [editForm] = Form.useForm<EditUserFormValues>();

  const listFetchSeqRef = useRef(0);

  const isSelfUser = useCallback(
    (record: UserProfileRecord): boolean => {
      if (currentUser?.id !== undefined && currentUser?.id !== null) {
        return Number(record.id) === Number(currentUser.id);
      }
      return Boolean(
        currentUser?.email && record.email.toLowerCase() === currentUser.email.toLowerCase()
      );
    },
    [currentUser?.email, currentUser?.id]
  );

  // 300ms debounced search
  useEffect(() => {
    const trimmed = searchInput.trim();
    if (trimmed === debouncedSearch) return undefined;
    const timer = window.setTimeout(() => {
      setDebouncedSearch(trimmed);
      setPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, debouncedSearch]);

  const activeFilters = useMemo<UserListFilters>(
    () => ({
      search: debouncedSearch || undefined,
      role: roleFilter,
      status: statusFilter,
    }),
    [debouncedSearch, roleFilter, statusFilter]
  );

  const hasActiveFilters = Boolean(searchInput.trim() || roleFilter || statusFilter);

  const fetchStats = useCallback(async () => {
    setStatsLoading(true);
    try {
      const res = await userApi.stats();
      if (res.data) setStats(res.data);
    } catch {
      // Keep previous stats or fallback placeholder without blocking table load
    } finally {
      setStatsLoading(false);
    }
  }, []);

  useEffect(() => {
    void fetchStats();
  }, [fetchStats, reloadNonce]);

  useEffect(() => {
    const seq = ++listFetchSeqRef.current;
    let cancelled = false;
    setLoading(true);
    setLoadError(null);

    userApi
      .list({
        ...activeFilters,
        page,
        per_page: perPage,
      })
      .then((res) => {
        if (cancelled || seq !== listFetchSeqRef.current) return;
        setUsers(res.data.users);
        setPagination(res.data.pagination);
      })
      .catch((err) => {
        if (cancelled || seq !== listFetchSeqRef.current) return;
        setLoadError(getErrorMessage(err, 'Unable to load user directory.'));
      })
      .finally(() => {
        if (!cancelled && seq === listFetchSeqRef.current) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [activeFilters, page, perPage, reloadNonce]);

  const loadProvisioningOptions = useCallback(async () => {
    setOptionsLoading(true);
    setOptionsError(null);
    try {
      const res = await userApi.options();
      setOptions(res.data);
    } catch (err) {
      setOptionsError(getErrorMessage(err, 'Unable to load cohorts, faculties, and student options.'));
    } finally {
      setOptionsLoading(false);
    }
  }, []);

  // Populate forms cleanly after modal mount
  useEffect(() => {
    if (createOpen) {
      createForm.resetFields();
      createForm.setFieldsValue({ role: 'student', status: 'active' });
    }
  }, [createOpen, createForm]);

  useEffect(() => {
    if (editingUser) {
      editForm.setFieldsValue({
        name: editingUser.name,
        profile_picture_url: editingUser.profile_picture_url ?? '',
      });
    }
  }, [editingUser, editForm]);

  const handleRefresh = () => {
    setReloadNonce((n) => n + 1);
  };

  const handleResetFilters = () => {
    setSearchInput('');
    setDebouncedSearch('');
    setRoleFilter(undefined);
    setStatusFilter(undefined);
    setPage(1);
    setSelectedRowKeys([]);
  };

  const handleExportCsv = async () => {
    setExporting(true);
    try {
      await userApi.exportCsv(activeFilters);
      message.success('User directory CSV exported.');
    } catch (err) {
      message.error(getErrorMessage(err, 'Failed to export CSV.'));
    } finally {
      setExporting(false);
    }
  };

  const openCreateModal = () => {
    setCreateError(null);
    setCreateFileList([]);
    setCreateOpen(true);
    void loadProvisioningOptions();
  };

  const openEditModal = (record: UserProfileRecord) => {
    setEditError(null);
    setEditFileList([]);
    setEditingUser(record);
  };

  const validateAndHoldPhoto = (file: RcFile): boolean | string => {
    if (file.type && !ALLOWED_IMAGE_TYPES.has(file.type)) {
      message.error('Unsupported image format. Please choose JPG, PNG, WebP, or GIF.');
      return Upload.LIST_IGNORE;
    }
    if (file.size > MAX_PROFILE_PHOTO_BYTES) {
      message.error('Profile photo exceeds the 10 MB limit.');
      return Upload.LIST_IGNORE;
    }
    return false;
  };

  const handleCreateSubmit = async (values: CreateUserFormValues) => {
    setCreateSubmitting(true);
    setCreateError(null);

    try {
      const attachedFile = createFileList[0]?.originFileObj;
      const normalizedStudentNo = values.student_number?.trim().toUpperCase();
      const normalizedStaffNo = values.staff_number?.trim();
      const trimmedPassword = values.password?.trim();

      let payload: FormData | Record<string, unknown>;

      if (attachedFile) {
        const fd = new FormData();
        fd.append('name', values.name.trim());
        fd.append('email', values.email.trim());
        fd.append('role', values.role);
        fd.append('status', values.status);
        if (trimmedPassword) {
          fd.append('password', trimmedPassword);
        }
        if (values.role === 'student') {
          if (normalizedStudentNo) fd.append('student_number', normalizedStudentNo);
          if (values.cohort_id !== undefined) fd.append('cohort_id', String(values.cohort_id));
        } else if (values.role === 'tutor') {
          if (normalizedStaffNo) fd.append('staff_number', normalizedStaffNo);
          if (values.faculty_id !== undefined) fd.append('faculty_id', String(values.faculty_id));
        } else if (values.role === 'admin') {
          if (normalizedStaffNo) fd.append('staff_number', normalizedStaffNo);
          if (values.faculty_id !== undefined) fd.append('faculty_id', String(values.faculty_id));
        } else if (values.role === 'parent' && Array.isArray(values.student_ids)) {
          for (const studentId of values.student_ids) {
            fd.append('student_ids[]', String(studentId));
          }
        }
        fd.append('profile_picture', attachedFile);
        payload = fd;
      } else {
        const json: Record<string, unknown> = {
          name: values.name.trim(),
          email: values.email.trim(),
          role: values.role,
          status: values.status,
        };
        if (trimmedPassword) json.password = trimmedPassword;
        if (values.role === 'student') {
          json.student_number = normalizedStudentNo;
          json.cohort_id = values.cohort_id;
        } else if (values.role === 'tutor') {
          json.staff_number = normalizedStaffNo;
          json.faculty_id = values.faculty_id;
        } else if (values.role === 'admin') {
          json.staff_number = normalizedStaffNo;
          if (values.faculty_id !== undefined) json.faculty_id = values.faculty_id;
        } else if (values.role === 'parent' && values.student_ids?.length) {
          json.student_ids = values.student_ids;
        }
        payload = json;
      }

      const res = await userApi.create(payload);
      message.success(`Provisioned ${res.data?.name ?? values.name} (${formatRoleLabel(values.role)}).`);
      setCreateOpen(false);
      setCreateFileList([]);
      setReloadNonce((n) => n + 1);
    } catch (err) {
      setCreateError(getErrorMessage(err, 'Unable to provision user. Please verify all fields.'));
    } finally {
      setCreateSubmitting(false);
    }
  };

  const handleEditSubmit = async (values: EditUserFormValues) => {
    if (!editingUser) return;
    setEditSubmitting(true);
    setEditError(null);

    try {
      const attachedFile = editFileList[0]?.originFileObj;
      let payload: FormData | Record<string, unknown>;

      if (attachedFile) {
        const fd = new FormData();
        fd.append('name', values.name.trim());
        fd.append('profile_picture', attachedFile);
        payload = fd;
      } else {
        const trimmedUrl = values.profile_picture_url?.trim() ?? '';
        payload = {
          name: values.name.trim(),
          profile_picture_url: trimmedUrl || null,
        };
      }

      const res = await userApi.update(editingUser.id, payload);
      message.success(`Updated profile for ${res.data?.name ?? values.name}.`);
      setEditingUser(null);
      setEditFileList([]);
      setReloadNonce((n) => n + 1);
    } catch (err) {
      setEditError(getErrorMessage(err, 'Unable to update user profile.'));
    } finally {
      setEditSubmitting(false);
    }
  };

  const handleQuickStatusChange = async (
    record: UserProfileRecord,
    targetStatus: BackendUserStatus
  ) => {
    if (isSelfUser(record)) return;
    setRowStatusBusyId(record.id);
    try {
      await userApi.updateStatus(record.id, targetStatus);
      const verb = targetStatus === 'suspended' ? 'suspended' : 'activated';
      message.success(`${record.name} has been ${verb}.`);
      setReloadNonce((n) => n + 1);
    } catch (err) {
      message.error(getErrorMessage(err, 'Unable to update account status.'));
    } finally {
      setRowStatusBusyId(null);
    }
  };

  const openBulkConfirmModal = (targetStatus: BackendUserStatus) => {
    const safeIds = selectedRowKeys
      .map(Number)
      .filter((id) => Number.isFinite(id) && id !== Number(currentUser?.id));
    if (safeIds.length === 0) {
      message.warning('Select at least one other user account.');
      return;
    }
    setBulkReason('');
    setBulkError(null);
    setBulkConfirm({ targetStatus, ids: safeIds });
  };

  const handleBulkStatusConfirm = async () => {
    if (!bulkConfirm) return;
    setBulkSubmitting(true);
    setBulkError(null);
    try {
      const res = await userApi.bulkStatus(bulkConfirm.ids, bulkConfirm.targetStatus, bulkReason);
      const updated = res.data?.updated_count ?? 0;
      const unchanged = res.data?.unchanged_count ?? 0;
      message.success(
        `Bulk update complete: ${updated} updated, ${unchanged} unchanged.`
      );
      setBulkConfirm(null);
      setBulkReason('');
      setSelectedRowKeys([]);
      setReloadNonce((n) => n + 1);
    } catch (err) {
      setBulkError(getErrorMessage(err, 'Bulk status update failed.'));
    } finally {
      setBulkSubmitting(false);
    }
  };

  const roleBreakdownHint = stats
    ? `A: ${stats.by_role.admin} · T: ${stats.by_role.tutor} · S: ${stats.by_role.student} · P: ${stats.by_role.parent}`
    : !statsLoading
      ? 'Role counts unavailable'
      : undefined;

  const cohortSelectOptions = useMemo(
    () =>
      (options?.cohorts ?? []).map((c) => ({
        value: c.id,
        label: c.label,
      })),
    [options?.cohorts]
  );

  const facultySelectOptions = useMemo(
    () =>
      (options?.faculties ?? []).map((f) => ({
        value: f.id,
        label: `${f.code} — ${f.name}`,
      })),
    [options?.faculties]
  );

  const studentSelectOptions = useMemo(
    () =>
      (options?.students ?? []).map((s) => ({
        value: s.id,
        label: `${s.student_number} · ${s.name}`,
      })),
    [options?.students]
  );

  const roleSelectOptions = useMemo(() => {
    const rawRoles = options?.roles?.length ? options.roles : ['student', 'tutor', 'admin', 'parent'];
    const seen = new Set<string>();
    const normalized: Array<{ value: string; label: string }> = [];
    for (const r of rawRoles) {
      const val = normalizeDisplayRole(r);
      if (val !== 'unknown' && !seen.has(val)) {
        seen.add(val);
        normalized.push({ value: val, label: formatRoleLabel(val) });
      }
    }
    return normalized.length > 0 ? normalized : ROLE_FILTER_OPTIONS;
  }, [options?.roles]);

  const columns: ColumnsType<UserProfileRecord> = [
    {
      title: 'User',
      key: 'user',
      fixed: 'left',
      width: 280,
      render: (_, record) => {
        const self = isSelfUser(record);
        return (
          <div className="flex items-center gap-3 min-w-0">
            <Avatar
              size={36}
              src={record.profile_picture_url || undefined}
              className="!shrink-0 !bg-surface-2 !text-ink !border !border-line-strong font-medium"
            >
              {getInitials(record.name)}
            </Avatar>
            <div className="min-w-0">
              <div className="flex items-center gap-1.5 flex-wrap">
                <span className="font-medium text-ink text-[14px] truncate">{record.name}</span>
                {self && (
                  <Tag variant="outlined" color="blue" className="!m-0 !text-[12px]">
                    You
                  </Tag>
                )}
              </div>
              <div className="font-mono text-[12px] text-ink-2 tabular-nums truncate">
                {record.email}
              </div>
            </div>
          </div>
        );
      },
    },
    {
      title: 'Role',
      key: 'role',
      width: 155,
      render: (_, record) => {
        const roleKey = record.raw_role ?? record.role;
        return (
          <Tag variant="outlined" color={getRoleTagColor(roleKey)} className="!m-0">
            {formatRoleLabel(roleKey)}
          </Tag>
        );
      },
    },
    {
      title: 'Institutional ID',
      key: 'institutional_id',
      width: 220,
      render: (_, record) => {
        if (record.student_profile) {
          const meta = [
            record.student_profile.programme_code,
            record.student_profile.intake_code,
            record.student_profile.faculty_code,
          ]
            .filter(Boolean)
            .join(' · ');
          return (
            <div className="min-w-0">
              <div className="font-mono text-[12px] font-medium text-ink tabular-nums">
                {record.student_profile.student_number}
              </div>
              {meta && <div className="text-[12px] text-ink-2 truncate">{meta}</div>}
            </div>
          );
        }
        if (record.tutor_profile) {
          const meta = [record.tutor_profile.faculty_code, record.tutor_profile.faculty_name]
            .filter(Boolean)
            .join(' — ');
          return (
            <div className="min-w-0">
              <div className="font-mono text-[12px] font-medium text-ink tabular-nums">
                {record.tutor_profile.staff_number}
              </div>
              {meta && <div className="text-[12px] text-ink-2 truncate">{meta}</div>}
            </div>
          );
        }
        if (record.admin_profile) {
          const meta = [record.admin_profile.faculty_code, record.admin_profile.faculty_name]
            .filter(Boolean)
            .join(' — ');
          return (
            <div className="min-w-0">
              <div className="font-mono text-[12px] font-medium text-ink tabular-nums">
                {record.admin_profile.staff_number}
              </div>
              {meta && <div className="text-[12px] text-ink-2 truncate">{meta}</div>}
            </div>
          );
        }
        if (normalizeDisplayRole(record.raw_role ?? record.role) === 'parent') {
          const linked = record.linked_children ?? [];
          return (
            <div className="min-w-0">
              <div className="font-mono text-[12px] text-ink tabular-nums">
                {linked.length > 0
                  ? `${linked.length} linked student${linked.length > 1 ? 's' : ''}`
                  : 'No linked students'}
              </div>
              {linked.length > 0 && (
                <div className="font-mono text-[12px] text-ink-2 tabular-nums truncate">
                  {linked.map((child) => child.student_number).join(', ')}
                </div>
              )}
            </div>
          );
        }
        return <span className="font-mono text-[12px] text-ink-3">—</span>;
      },
    },
    {
      title: 'Status',
      dataIndex: 'status',
      key: 'status',
      width: 120,
      render: (status: BackendUserStatus | null) => {
        const { color, label } = getStatusTagProps(status);
        return (
          <Tag variant="outlined" color={color} className="!m-0">
            {label}
          </Tag>
        );
      },
    },
    {
      title: 'Security',
      key: 'security',
      width: 120,
      render: (_, record) => (
        <Space size={6}>
          <Tooltip title={record.google_linked ? 'Google SSO linked' : 'Google SSO not linked'}>
            <span
              aria-label={record.google_linked ? 'Google SSO linked' : 'Google SSO not linked'}
              className={`inline-flex items-center justify-center w-7 h-7 rounded-md border text-[13px] ${
                record.google_linked
                  ? 'border-brand/40 bg-brand-tint text-brand'
                  : 'border-line bg-surface-2 text-ink-3 opacity-55'
              }`}
            >
              <GoogleOutlined />
            </span>
          </Tooltip>
          <Tooltip title={record.has_api_token ? 'API access token active' : 'No active API token'}>
            <span
              aria-label={record.has_api_token ? 'API access token active' : 'No active API token'}
              className={`inline-flex items-center justify-center w-7 h-7 rounded-md border text-[13px] ${
                record.has_api_token
                  ? 'border-present/40 bg-present-tint text-present'
                  : 'border-line bg-surface-2 text-ink-3 opacity-55'
              }`}
            >
              <KeyOutlined />
            </span>
          </Tooltip>
        </Space>
      ),
    },
    {
      title: 'Last Login',
      dataIndex: 'last_login_at',
      key: 'last_login_at',
      width: 185,
      render: (value: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums whitespace-nowrap">
          {formatUtcTimestamp(value)}
        </span>
      ),
    },
    {
      title: 'Actions',
      key: 'actions',
      width: 185,
      render: (_, record) => {
        const self = isSelfUser(record);
        const isActive = record.status === 'active';
        const targetStatus: BackendUserStatus = isActive ? 'suspended' : 'active';
        const actionLabel = isActive ? 'Suspend' : 'Activate';

        return (
          <Space size={8}>
            <AntButton
              size="small"
              icon={<EditOutlined />}
              onClick={() => openEditModal(record)}
            >
              Edit
            </AntButton>

            {self ? (
              <Tooltip title="You cannot suspend or alter your own account status">
                <span className="inline-block">
                  <AntButton size="small" danger={isActive} disabled>
                    {actionLabel}
                  </AntButton>
                </span>
              </Tooltip>
            ) : (
              <Popconfirm
                title={`${actionLabel} ${record.name}?`}
                description={
                  isActive
                    ? 'The user will lose portal access until reactivated.'
                    : 'This restores active portal access for the account.'
                }
                okText={actionLabel}
                okButtonProps={{ danger: isActive }}
                cancelText="Cancel"
                onConfirm={() => void handleQuickStatusChange(record, targetStatus)}
              >
                <AntButton
                  size="small"
                  danger={isActive}
                  loading={rowStatusBusyId === record.id}
                >
                  {actionLabel}
                </AntButton>
              </Popconfirm>
            )}
          </Space>
        );
      },
    },
  ];

  const bulkActionLabel =
    bulkConfirm?.targetStatus === 'active'
      ? 'Activate'
      : bulkConfirm?.targetStatus === 'pending'
        ? 'Set Pending'
        : 'Suspend';

  return (
    <AppLayout heading="User Management">
      <Page
        title="User Management"
        description="Provision institutional accounts, review access credentials, and manage user status across TAR UMT."
        actions={
          <Space wrap size={8}>
            <AntButton
              icon={<DownloadOutlined />}
              loading={exporting}
              onClick={() => void handleExportCsv()}
            >
              Export CSV
            </AntButton>
            <AntButton
              type="primary"
              icon={<UserAddOutlined />}
              onClick={openCreateModal}
            >
              Provision User
            </AntButton>
          </Space>
        }
      >
        {/* KPI Row */}
        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
          <StatCard
            label="Total Users"
            value={stats ? stats.total_users.toLocaleString() : '—'}
            loading={statsLoading && !stats}
            hint={roleBreakdownHint}
          />
          <StatCard
            label="Active Accounts"
            value={stats ? stats.by_status.active.toLocaleString() : '—'}
            loading={statsLoading && !stats}
            hint={
              stats
                ? `${stats.active_last_7_days_count.toLocaleString()} signed in (7d)`
                : 'Recent sign-in activity'
            }
          />
          <StatCard
            label="Pending / Suspended"
            value={
              stats
                ? (stats.by_status.pending + stats.by_status.suspended).toLocaleString()
                : '—'
            }
            loading={statsLoading && !stats}
            trend={stats && stats.by_status.suspended > 0 ? 'down' : 'neutral'}
            change={
              stats && stats.by_status.suspended > 0
                ? `${stats.by_status.suspended} suspended`
                : undefined
            }
            hint={
              stats
                ? `${stats.by_status.pending.toLocaleString()} pending · ${stats.by_status.suspended.toLocaleString()} suspended`
                : 'Awaiting activation or suspended'
            }
          />
          <StatCard
            label="Parent-Student Links"
            value={stats ? stats.parent_student_links_count.toLocaleString() : '—'}
            loading={statsLoading && !stats}
            hint={
              stats
                ? `${stats.pending_parent_invitations_count.toLocaleString()} pending invites · ${stats.google_linked_count.toLocaleString()} Google`
                : 'Linked guardian accounts'
            }
            to="/admin/users/parent-links"
          />
        </div>

        {/* Filter Toolbar */}
        <Card variant="outlined" styles={{ body: { padding: '16px 20px' } }}>
          <div className="flex flex-col lg:flex-row lg:items-center gap-3">
            <div className="flex-1 min-w-0">
              <Input.Search
                allowClear
                placeholder="Search name or email..."
                value={searchInput}
                onChange={(e) => {
                  const next = e.target.value;
                  setSearchInput(next);
                  if (next === '') {
                    setDebouncedSearch('');
                    setPage(1);
                  }
                }}
                onSearch={(value) => {
                  setDebouncedSearch(value.trim());
                  setPage(1);
                }}
                className="w-full"
              />
            </div>

            <div className="flex flex-wrap items-center gap-2.5">
              <Select
                allowClear
                placeholder="Role"
                value={roleFilter}
                options={ROLE_FILTER_OPTIONS}
                onChange={(val) => {
                  setRoleFilter(val);
                  setPage(1);
                  setSelectedRowKeys([]);
                }}
                className="w-44"
              />
              <Select
                allowClear
                placeholder="Status"
                value={statusFilter}
                options={STATUS_OPTIONS}
                onChange={(val) => {
                  setStatusFilter(val);
                  setPage(1);
                  setSelectedRowKeys([]);
                }}
                className="w-36"
              />
              <AntButton
                icon={<ReloadOutlined />}
                loading={loading}
                onClick={handleRefresh}
              >
                Refresh
              </AntButton>
              {hasActiveFilters && (
                <AntButton icon={<ClearOutlined />} onClick={handleResetFilters}>
                  Reset
                </AntButton>
              )}
            </div>
          </div>
        </Card>

        {loadError && (
          <Alert
            type="error"
            showIcon
            title="Unable to load user directory"
            description={loadError}
            action={
              <AntButton size="small" loading={loading} onClick={handleRefresh}>
                Retry
              </AntButton>
            }
          />
        )}

        {/* Contextual Bulk Action Bar */}
        {selectedRowKeys.length > 0 && (
          <Card
            variant="outlined"
            styles={{
              root: {
                borderColor: 'var(--brand)',
                backgroundColor: 'var(--brand-tint)',
              },
              body: { padding: '12px 16px' },
            }}
          >
            <div className="flex flex-wrap items-center justify-between gap-3">
              <span className="text-[14px] font-medium text-ink font-mono tabular-nums">
                {selectedRowKeys.length} user(s) selected
              </span>
              <Space wrap size={8}>
                <AntButton
                  size="small"
                  icon={<CheckCircleOutlined />}
                  onClick={() => openBulkConfirmModal('active')}
                >
                  Activate
                </AntButton>
                <AntButton
                  size="small"
                  icon={<ClockCircleOutlined />}
                  onClick={() => openBulkConfirmModal('pending')}
                >
                  Set Pending
                </AntButton>
                <AntButton
                  size="small"
                  danger
                  icon={<StopOutlined />}
                  onClick={() => openBulkConfirmModal('suspended')}
                >
                  Suspend
                </AntButton>
                <AntButton size="small" onClick={() => setSelectedRowKeys([])}>
                  Clear
                </AntButton>
              </Space>
            </div>
          </Card>
        )}

        {/* Directory Table */}
        <Card
          variant="outlined"
          styles={{ body: { padding: 0 } }}
          className="overflow-hidden"
        >
          <Table<UserProfileRecord>
            rowKey="id"
            size="middle"
            loading={loading}
            columns={columns}
            dataSource={users}
            scroll={{ x: 1000 }}
            rowSelection={{
              selectedRowKeys,
              onChange: (keys) => setSelectedRowKeys(keys),
              getCheckboxProps: (record) => ({
                disabled: isSelfUser(record),
              }),
            }}
            pagination={{
              current: pagination.current_page,
              pageSize: pagination.per_page,
              total: pagination.total,
              pageSizeOptions: ['10', '20', '50'],
              showSizeChanger: true,
              showTotal: (total, range) => (
                <span className="font-mono text-[12px] text-ink-2 tabular-nums">
                  {range[0]}–{range[1]} of {total.toLocaleString()} users
                </span>
              ),
              onChange: (nextPage, nextPageSize) => {
                if (nextPageSize !== perPage) {
                  setPerPage(nextPageSize);
                  setPage(1);
                } else {
                  setPage(nextPage);
                }
                setSelectedRowKeys([]);
              },
            }}
          />
        </Card>
      </Page>

      {/* Bulk Status Confirm Modal */}
      <Modal
        destroyOnHidden
        open={Boolean(bulkConfirm)}
        title={`${bulkActionLabel} ${bulkConfirm?.ids.length ?? 0} selected user(s)?`}
        okText={`Confirm ${bulkActionLabel}`}
        okButtonProps={{
          danger: bulkConfirm?.targetStatus === 'suspended',
          loading: bulkSubmitting,
        }}
        cancelButtonProps={{ disabled: bulkSubmitting }}
        onCancel={() => {
          if (!bulkSubmitting) setBulkConfirm(null);
        }}
        onOk={() => void handleBulkStatusConfirm()}
      >
        <div className="space-y-4 pt-2">
          {bulkError && (
            <Alert
              type="error"
              showIcon
              title="Bulk status update failed"
              description={bulkError}
            />
          )}

          {bulkConfirm?.targetStatus === 'suspended' ? (
            <Alert
              type="warning"
              showIcon
              title="Access will be suspended immediately"
              description={`Suspended users (${bulkConfirm.ids.length}) cannot sign in or use API tokens until reactivated.`}
            />
          ) : (
            <p className="text-[14px] text-ink-2 m-0">
              Update <span className="font-mono tabular-nums font-medium text-ink">{bulkConfirm?.ids.length ?? 0}</span>{' '}
              account(s) to status <strong className="text-ink">{bulkConfirm?.targetStatus}</strong>.
            </p>
          )}

          <div>
            <label
              htmlFor="bulk-status-reason"
              className="block text-[13px] font-medium text-ink mb-1.5"
            >
              Audit reason (optional)
            </label>
            <Input
              id="bulk-status-reason"
              maxLength={255}
              showCount
              allowClear
              value={bulkReason}
              onChange={(e) => setBulkReason(e.target.value)}
              placeholder="Optional audit reason..."
            />
          </div>
        </div>
      </Modal>

      {/* Provision (Create) User Modal */}
      <Modal
        destroyOnHidden
        width={600}
        open={createOpen}
        title="Provision User Account"
        okText="Provision User"
        okButtonProps={{ loading: createSubmitting }}
        cancelButtonProps={{ disabled: createSubmitting }}
        onCancel={() => {
          if (!createSubmitting) {
            setCreateOpen(false);
            setCreateError(null);
            setCreateFileList([]);
          }
        }}
        onOk={() => createForm.submit()}
      >
        <div className="space-y-4 pt-2">
          {createError && (
            <Alert
              type="error"
              showIcon
              title="Unable to provision user"
              description={createError}
            />
          )}

          {optionsError && (
            <Alert
              type="warning"
              showIcon
              title="Directory options could not be loaded"
              description={optionsError}
              action={
                <AntButton size="small" loading={optionsLoading} onClick={() => void loadProvisioningOptions()}>
                  Retry
                </AntButton>
              }
            />
          )}

          <Form<CreateUserFormValues>
            form={createForm}
            layout="vertical"
            initialValues={{ role: 'student', status: 'active' }}
            onValuesChange={(changed) => {
              if ('role' in changed) {
                createForm.setFieldsValue({
                  student_number: undefined,
                  cohort_id: undefined,
                  staff_number: undefined,
                  faculty_id: undefined,
                  student_ids: undefined,
                });
              }
            }}
            onFinish={(values) => void handleCreateSubmit(values)}
          >
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
              <Form.Item
                label="Full Name"
                name="name"
                rules={[
                  { required: true, message: 'Name is required' },
                  { min: 2, message: 'Name must be at least 2 characters' },
                  { max: 255, message: 'Name cannot exceed 255 characters' },
                ]}
              >
                <Input placeholder="e.g. Tan Wei Jie" />
              </Form.Item>

              <Form.Item
                label="Institutional Email"
                name="email"
                rules={[
                  { required: true, message: 'Email is required' },
                  { type: 'email', message: 'Enter a valid email address' },
                ]}
              >
                <Input
                  placeholder="e.g. tanwj@tarc.edu.my"
                  className="font-mono"
                />
              </Form.Item>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
              <Form.Item
                label="Role"
                name="role"
                rules={[{ required: true, message: 'Role is required' }]}
              >
                <Select
                  loading={optionsLoading}
                  options={roleSelectOptions}
                  placeholder="Select role"
                />
              </Form.Item>

              <Form.Item
                label="Initial Status"
                name="status"
                rules={[{ required: true, message: 'Status is required' }]}
              >
                <Select options={STATUS_OPTIONS} />
              </Form.Item>
            </div>

            {/* Dynamic Role-Specific Fields */}
            {watchedRole === 'student' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 rounded-lg border border-line bg-surface-2 p-3.5 mb-4">
                <Form.Item
                  label="Student Number"
                  name="student_number"
                  className="!mb-2 sm:!mb-0"
                  rules={[
                    { required: true, message: 'Student number is required' },
                    {
                      pattern: /^[A-Z0-9\-_]+$/,
                      message: 'Use uppercase letters, numbers, hyphens, or underscores',
                    },
                  ]}
                >
                  <Input
                    placeholder="e.g. 25WMR00123"
                    className="font-mono uppercase"
                    onBlur={(e) => {
                      const upper = e.target.value.trim().toUpperCase();
                      if (upper !== e.target.value) {
                        createForm.setFieldValue('student_number', upper);
                      }
                    }}
                  />
                </Form.Item>

                <Form.Item
                  label="Cohort"
                  name="cohort_id"
                  className="!mb-0"
                  rules={[{ required: true, message: 'Cohort is required' }]}
                >
                  <Select
                    showSearch
                    optionFilterProp="label"
                    loading={optionsLoading}
                    options={cohortSelectOptions}
                    placeholder="Select cohort..."
                  />
                </Form.Item>
              </div>
            )}

            {watchedRole === 'tutor' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 rounded-lg border border-line bg-surface-2 p-3.5 mb-4">
                <Form.Item
                  label="Staff Number"
                  name="staff_number"
                  className="!mb-2 sm:!mb-0"
                  rules={[{ required: true, message: 'Staff number is required' }]}
                >
                  <Input placeholder="e.g. T-1042" className="font-mono" />
                </Form.Item>

                <Form.Item
                  label="Faculty"
                  name="faculty_id"
                  className="!mb-0"
                  rules={[{ required: true, message: 'Faculty is required' }]}
                >
                  <Select
                    showSearch
                    optionFilterProp="label"
                    loading={optionsLoading}
                    options={facultySelectOptions}
                    placeholder="Select faculty..."
                  />
                </Form.Item>
              </div>
            )}

            {watchedRole === 'admin' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 rounded-lg border border-line bg-surface-2 p-3.5 mb-4">
                <Form.Item
                  label="Staff Number"
                  name="staff_number"
                  className="!mb-2 sm:!mb-0"
                  rules={[{ required: true, message: 'Staff number is required' }]}
                >
                  <Input placeholder="e.g. A-0018" className="font-mono" />
                </Form.Item>

                <Form.Item
                  label="Faculty Scope (Optional)"
                  name="faculty_id"
                  className="!mb-0"
                >
                  <Select
                    allowClear
                    showSearch
                    optionFilterProp="label"
                    loading={optionsLoading}
                    options={facultySelectOptions}
                    placeholder="All faculties / optional..."
                  />
                </Form.Item>
              </div>
            )}

            {watchedRole === 'parent' && (
              <div className="rounded-lg border border-line bg-surface-2 p-3.5 mb-4">
                <Form.Item
                  label="Link Students (Optional)"
                  name="student_ids"
                  className="!mb-0"
                >
                  <Select
                    mode="multiple"
                    allowClear
                    showSearch
                    optionFilterProp="label"
                    loading={optionsLoading}
                    options={studentSelectOptions}
                    placeholder="Search students by ID or name..."
                  />
                </Form.Item>
              </div>
            )}

            <Form.Item
              label="Password (Optional)"
              name="password"
              extra={
                <span className="text-[12px] text-ink-2">
                  Leave blank to provision for Google SSO sign-in only.
                </span>
              }
              rules={[
                {
                  validator: async (_, value: string | undefined) => {
                    if (value && value.trim().length > 0 && value.trim().length < 8) {
                      throw new Error('Password must be at least 8 characters');
                    }
                  },
                },
              ]}
            >
              <Input.Password
                autoComplete="new-password"
                placeholder="Minimum 8 characters (optional)"
              />
            </Form.Item>

            <Form.Item
              label="Profile Photo (Optional)"
              extra={
                <span className="text-[12px] text-ink-2">
                  JPG, PNG, WebP, or GIF up to 10 MB.
                </span>
              }
              className="!mb-0"
            >
              <Upload
                accept="image/jpeg,image/png,image/webp,image/gif"
                listType="picture"
                maxCount={1}
                fileList={createFileList}
                beforeUpload={validateAndHoldPhoto}
                onChange={({ fileList }) => setCreateFileList(fileList.slice(-1))}
              >
                <AntButton icon={<UploadOutlined />}>Select Image</AntButton>
              </Upload>
            </Form.Item>
          </Form>
        </div>
      </Modal>

      {/* Edit User Profile Modal */}
      <Modal
        destroyOnHidden
        width={500}
        open={Boolean(editingUser)}
        title="Edit User Profile"
        okText="Save Changes"
        okButtonProps={{ loading: editSubmitting }}
        cancelButtonProps={{ disabled: editSubmitting }}
        onCancel={() => {
          if (!editSubmitting) {
            setEditingUser(null);
            setEditError(null);
            setEditFileList([]);
          }
        }}
        onOk={() => editForm.submit()}
      >
        {editingUser && (
          <div className="space-y-4 pt-2">
            <div className="flex items-center gap-3 rounded-lg border border-line bg-surface-2 p-3">
              <Avatar
                size={44}
                icon={<UserOutlined />}
                src={editingUser.profile_picture_url || undefined}
                className="!shrink-0 !bg-surface !text-ink !border !border-line-strong"
              >
                {getInitials(editingUser.name)}
              </Avatar>
              <div className="min-w-0">
                <div className="flex items-center gap-2 flex-wrap">
                  <span className="text-[14px] font-medium text-ink truncate">
                    {editingUser.name}
                  </span>
                  <Tag
                    variant="outlined"
                    color={getRoleTagColor(editingUser.raw_role ?? editingUser.role)}
                    className="!m-0"
                  >
                    {formatRoleLabel(editingUser.raw_role ?? editingUser.role)}
                  </Tag>
                </div>
                <div className="font-mono text-[12px] text-ink-2 tabular-nums truncate">
                  {editingUser.email}
                </div>
              </div>
            </div>

            {editError && (
              <Alert
                type="error"
                showIcon
                title="Unable to save profile changes"
                description={editError}
              />
            )}

            <Form<EditUserFormValues>
              key={editingUser.id}
              form={editForm}
              layout="vertical"
              initialValues={{
                name: editingUser.name,
                profile_picture_url: editingUser.profile_picture_url ?? '',
              }}
              onFinish={(values) => void handleEditSubmit(values)}
            >
              <Form.Item
                label="Full Name"
                name="name"
                rules={[
                  { required: true, message: 'Name is required' },
                  { min: 2, message: 'Name must be at least 2 characters' },
                  { max: 255, message: 'Name cannot exceed 255 characters' },
                ]}
              >
                <Input placeholder="Full name" />
              </Form.Item>

              <Form.Item
                label="Profile Picture URL"
                name="profile_picture_url"
                extra={
                  <span className="text-[12px] text-ink-2">
                    {editFileList.length > 0
                      ? 'Uploaded file below will replace the image URL.'
                      : 'Optional HTTP(S) image URL, or upload a photo below.'}
                  </span>
                }
                rules={[
                  {
                    validator: async (_, value: string | undefined) => {
                      if (editFileList.length > 0) return;
                      if (value && !isValidPictureUrl(value)) {
                        throw new Error('Enter a valid http:// or https:// image URL');
                      }
                    },
                  },
                ]}
              >
                <Input
                  allowClear
                  disabled={editFileList.length > 0}
                  placeholder="https://..."
                  className="font-mono"
                />
              </Form.Item>

              <Form.Item
                label="Upload New Profile Photo"
                extra={
                  <span className="text-[12px] text-ink-2">
                    JPG, PNG, WebP, or GIF up to 10 MB.
                  </span>
                }
                className="!mb-0"
              >
                <Upload
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  listType="picture"
                  maxCount={1}
                  fileList={editFileList}
                  beforeUpload={validateAndHoldPhoto}
                  onChange={({ fileList }) => setEditFileList(fileList.slice(-1))}
                >
                  <AntButton icon={<UploadOutlined />}>Upload Photo</AntButton>
                </Upload>
              </Form.Item>
            </Form>
          </div>
        )}
      </Modal>
    </AppLayout>
  );
};
