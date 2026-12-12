import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Alert,
  App,
  Button as AntButton,
  Card,
  Form,
  Input,
  Modal,
  Popconfirm,
  Segmented,
  Select,
  Space,
  Table,
  Tag,
} from 'antd';
import type { TagProps } from 'antd';
import type { ColumnsType } from 'antd/es/table';
import {
  ClearOutlined,
  DisconnectOutlined,
  LinkOutlined,
  ReloadOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import {
  formatUtcTimestamp,
  userApi,
  type AdminParentLinkRow,
  type PaginationMeta,
  type ParentInvitationItem,
  type ParentInvitationStatus,
  type ParentLinksResponse,
  type UserProvisioningOptions,
} from '../../services/auditUsers';

type InvitationStatusFilter = 'all' | ParentInvitationStatus;

interface DirectLinkFormValues {
  parent_user_id: number;
  student_id: number;
  note?: string;
}

function getErrorMessage(err: unknown, fallback: string): string {
  if (err instanceof Error && err.message.trim()) return err.message.trim();
  return fallback;
}

function getInvitationTagProps(status: ParentInvitationStatus): {
  color: TagProps['color'];
  label: string;
} {
  switch (status) {
    case 'pending':
      return { color: 'blue', label: 'Pending' };
    case 'accepted':
      return { color: 'success', label: 'Accepted' };
    case 'revoked':
      return { color: 'default', label: 'Revoked' };
    case 'expired':
      return { color: 'warning', label: 'Expired' };
    default:
      return { color: 'default', label: status };
  }
}

/**
 * Normalizes all 3 backend response shapes returned by `GET /users/parent-links`:
 * 1) `links[]` when neither or both filters are provided
 * 2) `linked_students[]` when filtering by `parent_user_id` only
 * 3) `linked_parents[]` when filtering by `student_id` only
 */
function normalizeParentLinksResponse(
  response: ParentLinksResponse | null,
  options: UserProvisioningOptions | null,
  parentFilter?: number,
  studentFilter?: number
): AdminParentLinkRow[] {
  if (!response) return [];

  const parentsById = new Map((options?.parents ?? []).map((p) => [p.id, p]));
  const studentsById = new Map((options?.students ?? []).map((s) => [s.id, s]));

  let rows: AdminParentLinkRow[] = [];

  if (Array.isArray(response.links)) {
    rows = response.links.map((item) => {
      const parentMeta = parentsById.get(item.parent_user_id);
      const studentMeta = studentsById.get(item.student_id);
      return {
        ...item,
        parent_name: item.parent_name || parentMeta?.name,
        parent_email: item.parent_email || parentMeta?.email,
        student_number: item.student_number || studentMeta?.student_number || '',
        student_name: item.student_name || studentMeta?.name || '',
      };
    });
  } else if (Array.isArray(response.linked_students)) {
    const resolvedParentId = response.parent_user_id ?? parentFilter ?? 0;
    const parentMeta = parentsById.get(resolvedParentId);
    rows = response.linked_students.map((student) => ({
      parent_user_id: resolvedParentId,
      parent_name: parentMeta?.name,
      parent_email: response.parent_email ?? parentMeta?.email,
      student_id: student.student_id,
      student_number: student.student_number,
      student_name: student.name,
      programme_code: student.programme_code ?? null,
      faculty_code: student.faculty_code ?? null,
      linked_at: student.linked_at ?? null,
    }));
  } else if (Array.isArray(response.linked_parents)) {
    const resolvedStudentId = response.student_id ?? studentFilter ?? 0;
    const studentMeta = studentsById.get(resolvedStudentId);
    rows = response.linked_parents.map((parent) => ({
      parent_user_id: parent.parent_user_id,
      parent_name: parent.name,
      parent_email: parent.email,
      student_id: resolvedStudentId,
      student_number: response.student_number ?? studentMeta?.student_number ?? '',
      student_name: response.student_name ?? studentMeta?.name ?? '',
      programme_code: null,
      faculty_code: null,
      linked_at: parent.linked_at ?? null,
    }));
  }

  return rows.filter(
    (row) =>
      (!parentFilter || row.parent_user_id === parentFilter) &&
      (!studentFilter || row.student_id === studentFilter)
  );
}

export const AdminParentLinksPage: React.FC = () => {
  const { message } = App.useApp();

  // Options for searchable selects
  const [options, setOptions] = useState<UserProvisioningOptions | null>(null);
  const [optionsLoading, setOptionsLoading] = useState(true);
  const [optionsError, setOptionsError] = useState<string | null>(null);

  // Section 1: Active Parent-Student Links
  const [linkParentFilter, setLinkParentFilter] = useState<number | undefined>(undefined);
  const [linkStudentFilter, setLinkStudentFilter] = useState<number | undefined>(undefined);
  const [linksResponse, setLinksResponse] = useState<ParentLinksResponse | null>(null);
  const [linksLoading, setLinksLoading] = useState(true);
  const [linksError, setLinksError] = useState<string | null>(null);
  const [linksReloadNonce, setLinksReloadNonce] = useState(0);
  const [revokingLinkKey, setRevokingLinkKey] = useState<string | null>(null);

  // Direct Link Modal
  const [directLinkOpen, setDirectLinkOpen] = useState(false);
  const [directLinkSubmitting, setDirectLinkSubmitting] = useState(false);
  const [directLinkError, setDirectLinkError] = useState<string | null>(null);
  const [directLinkForm] = Form.useForm<DirectLinkFormValues>();

  // Section 2: Global Parent Invitations Oversight
  const [invStatusFilter, setInvStatusFilter] = useState<InvitationStatusFilter>('all');
  const [invEmailInput, setInvEmailInput] = useState('');
  const [debouncedInvEmail, setDebouncedInvEmail] = useState('');
  const [invStudentFilter, setInvStudentFilter] = useState<number | undefined>(undefined);
  const [invPage, setInvPage] = useState(1);
  const [invPerPage, setInvPerPage] = useState(15);
  const [invitations, setInvitations] = useState<ParentInvitationItem[]>([]);
  const [invPagination, setInvPagination] = useState<PaginationMeta>({
    current_page: 1,
    per_page: 15,
    total: 0,
    last_page: 1,
  });
  const [invLoading, setInvLoading] = useState(true);
  const [invError, setInvError] = useState<string | null>(null);
  const [invReloadNonce, setInvReloadNonce] = useState(0);
  const [revokingInvId, setRevokingInvId] = useState<number | null>(null);

  const linksSeqRef = useRef(0);
  const invSeqRef = useRef(0);

  const loadOptions = useCallback(async () => {
    setOptionsLoading(true);
    setOptionsError(null);
    try {
      const res = await userApi.options();
      setOptions(res.data);
    } catch (err) {
      setOptionsError(getErrorMessage(err, 'Unable to load parent and student directories.'));
    } finally {
      setOptionsLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadOptions();
  }, [loadOptions]);

  // Debounce parent email filter (300ms)
  useEffect(() => {
    const trimmed = invEmailInput.trim();
    if (trimmed === debouncedInvEmail) return undefined;
    const timer = window.setTimeout(() => {
      setDebouncedInvEmail(trimmed);
      setInvPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [invEmailInput, debouncedInvEmail]);

  // Load Active Links
  useEffect(() => {
    const seq = ++linksSeqRef.current;
    let cancelled = false;
    setLinksLoading(true);
    setLinksError(null);

    userApi
      .parentLinks({
        parent_user_id: linkParentFilter,
        student_id: linkStudentFilter,
      })
      .then((res) => {
        if (cancelled || seq !== linksSeqRef.current) return;
        setLinksResponse(res.data ?? null);
      })
      .catch((err) => {
        if (cancelled || seq !== linksSeqRef.current) return;
        setLinksError(getErrorMessage(err, 'Unable to load active parent-student links.'));
      })
      .finally(() => {
        if (!cancelled && seq === linksSeqRef.current) {
          setLinksLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [linkParentFilter, linkStudentFilter, linksReloadNonce]);

  // Load Invitations Oversight
  useEffect(() => {
    const seq = ++invSeqRef.current;
    let cancelled = false;
    setInvLoading(true);
    setInvError(null);

    userApi
      .listInvitations({
        status: invStatusFilter === 'all' ? undefined : invStatusFilter,
        parent_email: debouncedInvEmail || undefined,
        student_id: invStudentFilter,
        page: invPage,
        per_page: invPerPage,
      })
      .then((res) => {
        if (cancelled || seq !== invSeqRef.current) return;
        setInvitations(res.data.invitations);
        setInvPagination(res.data.pagination);
      })
      .catch((err) => {
        if (cancelled || seq !== invSeqRef.current) return;
        setInvError(getErrorMessage(err, 'Unable to load parent invitations.'));
      })
      .finally(() => {
        if (!cancelled && seq === invSeqRef.current) {
          setInvLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [invStatusFilter, debouncedInvEmail, invStudentFilter, invPage, invPerPage, invReloadNonce]);

  useEffect(() => {
    if (directLinkOpen) {
      directLinkForm.resetFields();
    }
  }, [directLinkOpen, directLinkForm]);

  const normalizedLinks = useMemo(
    () =>
      normalizeParentLinksResponse(
        linksResponse,
        options,
        linkParentFilter,
        linkStudentFilter
      ),
    [linksResponse, options, linkParentFilter, linkStudentFilter]
  );

  const allParentSelectOptions = useMemo(
    () =>
      (options?.parents ?? []).map((p) => ({
        value: p.id,
        label:
          (p.status ?? '').toLowerCase() === 'active'
            ? `${p.name} (${p.email})`
            : `${p.name} (${p.email}) [${p.status}]`,
      })),
    [options?.parents]
  );

  const activeParentSelectOptions = useMemo(
    () =>
      (options?.parents ?? [])
        .filter((p) => (p.status ?? '').toLowerCase() === 'active')
        .map((p) => ({
          value: p.id,
          label: `${p.name} (${p.email})`,
        })),
    [options?.parents]
  );

  const studentSelectOptions = useMemo(
    () =>
      (options?.students ?? []).map((s) => ({
        value: s.id,
        label: `${s.student_number} · ${s.name}`,
      })),
    [options?.students]
  );

  const openDirectLinkModal = () => {
    setDirectLinkError(null);
    setDirectLinkOpen(true);
    if (!options || optionsError) {
      void loadOptions();
    }
  };

  const handleDirectLinkSubmit = async (values: DirectLinkFormValues) => {
    setDirectLinkSubmitting(true);
    setDirectLinkError(null);
    try {
      await userApi.createDirectLink({
        parent_user_id: values.parent_user_id,
        student_id: values.student_id,
        ...(values.note?.trim() ? { note: values.note.trim() } : {}),
      });
      message.success('Parent-student link created.');
      setDirectLinkOpen(false);
      setLinksReloadNonce((n) => n + 1);
    } catch (err) {
      setDirectLinkError(getErrorMessage(err, 'Unable to create parent-student link.'));
    } finally {
      setDirectLinkSubmitting(false);
    }
  };

  const handleRevokeLink = async (row: AdminParentLinkRow) => {
    const key = `${row.parent_user_id}-${row.student_id}`;
    setRevokingLinkKey(key);
    try {
      await userApi.revokeLink(row.student_id, row.parent_user_id);
      message.success(
        `Revoked link between ${row.parent_name ?? row.parent_email ?? 'parent'} and ${row.student_number}.`
      );
      setLinksReloadNonce((n) => n + 1);
    } catch (err) {
      message.error(getErrorMessage(err, 'Unable to revoke parent-student link.'));
    } finally {
      setRevokingLinkKey(null);
    }
  };

  const handleRevokeInvitation = async (inv: ParentInvitationItem) => {
    setRevokingInvId(inv.id);
    try {
      await userApi.revokeInvitation(inv.id);
      message.success(`Invitation #${inv.id} cancelled.`);
      setInvReloadNonce((n) => n + 1);
      setLinksReloadNonce((n) => n + 1);
    } catch (err) {
      message.error(getErrorMessage(err, 'Unable to cancel invitation.'));
    } finally {
      setRevokingInvId(null);
    }
  };

  const linkColumns: ColumnsType<AdminParentLinkRow> = [
    {
      title: 'Parent',
      key: 'parent',
      width: 240,
      render: (_, row) => (
        <div className="min-w-0">
          <div className="text-[14px] font-medium text-ink truncate">
            {row.parent_name || `Parent #${row.parent_user_id}`}
          </div>
          <div className="font-mono text-[12px] text-ink-2 tabular-nums truncate">
            {row.parent_email || '—'}
          </div>
        </div>
      ),
    },
    {
      title: 'Student',
      key: 'student',
      width: 240,
      render: (_, row) => (
        <div className="min-w-0">
          <div className="font-mono text-[12px] font-medium text-ink tabular-nums">
            {row.student_number || `#${row.student_id}`}
          </div>
          <div className="text-[13px] text-ink-2 truncate">{row.student_name || '—'}</div>
        </div>
      ),
    },
    {
      title: 'Programme / Faculty',
      key: 'programme_faculty',
      width: 190,
      render: (_, row) => {
        const label = [row.programme_code, row.faculty_code].filter(Boolean).join(' · ');
        return label ? (
          <span className="font-mono text-[12px] text-ink tabular-nums">{label}</span>
        ) : (
          <span className="font-mono text-[12px] text-ink-3">—</span>
        );
      },
    },
    {
      title: 'Linked At',
      dataIndex: 'linked_at',
      key: 'linked_at',
      width: 185,
      render: (value: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums whitespace-nowrap">
          {formatUtcTimestamp(value)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      width: 120,
      render: (_, row) => {
        const key = `${row.parent_user_id}-${row.student_id}`;
        return (
          <Popconfirm
            title="Revoke parent-student link?"
            description={`${row.parent_name ?? row.parent_email ?? 'This parent'} will immediately lose access to ${row.student_number}'s attendance records.`}
            okText="Revoke"
            okButtonProps={{ danger: true }}
            cancelText="Cancel"
            onConfirm={() => void handleRevokeLink(row)}
          >
            <AntButton
              size="small"
              danger
              icon={<DisconnectOutlined />}
              loading={revokingLinkKey === key}
            >
              Revoke
            </AntButton>
          </Popconfirm>
        );
      },
    },
  ];

  const invitationColumns: ColumnsType<ParentInvitationItem> = [
    {
      title: '#ID',
      dataIndex: 'id',
      key: 'id',
      width: 85,
      render: (id: number) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">#{id}</span>
      ),
    },
    {
      title: 'Student',
      key: 'student',
      width: 230,
      render: (_, inv) => (
        <div className="min-w-0">
          <div className="font-mono text-[12px] font-medium text-ink tabular-nums">
            {inv.student_number || `#${inv.student_id}`}
          </div>
          <div className="text-[13px] text-ink-2 truncate">
            {inv.student_name || 'Unknown student'}
          </div>
        </div>
      ),
    },
    {
      title: 'Invited Parent Email',
      dataIndex: 'parent_email',
      key: 'parent_email',
      width: 230,
      render: (email: string | null) =>
        email ? (
          <span className="font-mono text-[12px] text-ink tabular-nums">{email}</span>
        ) : (
          <span className="text-[13px] text-ink-2 italic">Any parent account</span>
        ),
    },
    {
      title: 'Status',
      dataIndex: 'status',
      key: 'status',
      width: 115,
      render: (status: ParentInvitationStatus) => {
        const { color, label } = getInvitationTagProps(status);
        return (
          <Tag variant="outlined" color={color} className="!m-0">
            {label}
          </Tag>
        );
      },
    },
    {
      title: 'Created',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 185,
      render: (value: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums whitespace-nowrap">
          {formatUtcTimestamp(value)}
        </span>
      ),
    },
    {
      title: 'Expires',
      dataIndex: 'expires_at',
      key: 'expires_at',
      width: 185,
      render: (value: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums whitespace-nowrap">
          {formatUtcTimestamp(value)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      width: 110,
      render: (_, inv) =>
        inv.status === 'pending' ? (
          <Popconfirm
            title={`Cancel invitation #${inv.id}?`}
            description="The invitation code will immediately become invalid and cannot be redeemed."
            okText="Cancel Invite"
            okButtonProps={{ danger: true }}
            cancelText="Keep"
            onConfirm={() => void handleRevokeInvitation(inv)}
          >
            <AntButton
              size="small"
              danger
              loading={revokingInvId === inv.id}
            >
              Cancel
            </AntButton>
          </Popconfirm>
        ) : (
          <span className="font-mono text-[12px] text-ink-3">—</span>
        ),
    },
  ];

  const hasLinkFilters = Boolean(linkParentFilter || linkStudentFilter);
  const hasInvitationFilters = Boolean(
    invStatusFilter !== 'all' || invEmailInput.trim() || invStudentFilter
  );

  return (
    <AppLayout heading="Parent Links">
      <Page
        title="Parent-Student Links"
        description="Manage verified guardian relationships and oversee parent invitation codes across all students."
      >
        {optionsError && (
          <Alert
            type="warning"
            showIcon
            title="Picker options could not be loaded"
            description={optionsError}
            action={
              <AntButton size="small" loading={optionsLoading} onClick={() => void loadOptions()}>
                Retry
              </AntButton>
            }
          />
        )}

        {/* Section 1: Active Parent-Student Links */}
        <Card
          variant="outlined"
          title={
            <div className="flex flex-wrap items-center gap-2.5">
              <span className="text-[16px] font-semibold text-ink">
                Active Parent-Student Links
              </span>
              <Tag variant="outlined" className="!m-0 font-mono tabular-nums">
                {normalizedLinks.length.toLocaleString()} shown
              </Tag>
            </div>
          }
          extra={
            <Space wrap size={8}>
              <AntButton
                icon={<ReloadOutlined />}
                loading={linksLoading}
                onClick={() => setLinksReloadNonce((n) => n + 1)}
              >
                Refresh
              </AntButton>
              <AntButton
                type="primary"
                icon={<LinkOutlined />}
                onClick={openDirectLinkModal}
              >
                Direct Link
              </AntButton>
            </Space>
          }
          styles={{ body: { padding: 0 } }}
          className="overflow-hidden"
        >
          <div className="px-5 py-4 border-b border-line bg-surface-2 flex flex-wrap items-center gap-3">
            <Select
              showSearch
              allowClear
              optionFilterProp="label"
              loading={optionsLoading}
              placeholder="Filter by parent"
              value={linkParentFilter}
              options={allParentSelectOptions}
              onChange={(val) => setLinkParentFilter(val)}
              className="w-full sm:w-72"
            />
            <Select
              showSearch
              allowClear
              optionFilterProp="label"
              loading={optionsLoading}
              placeholder="Filter by student"
              value={linkStudentFilter}
              options={studentSelectOptions}
              onChange={(val) => setLinkStudentFilter(val)}
              className="w-full sm:w-72"
            />
            {hasLinkFilters && (
              <AntButton
                icon={<ClearOutlined />}
                onClick={() => {
                  setLinkParentFilter(undefined);
                  setLinkStudentFilter(undefined);
                }}
              >
                Reset
              </AntButton>
            )}
          </div>

          {linksError && (
            <div className="p-4 border-b border-line">
              <Alert
                type="error"
                showIcon
                title="Unable to load active links"
                description={linksError}
                action={
                  <AntButton
                    size="small"
                    loading={linksLoading}
                    onClick={() => setLinksReloadNonce((n) => n + 1)}
                  >
                    Retry
                  </AntButton>
                }
              />
            </div>
          )}

          <Table<AdminParentLinkRow>
            rowKey={(row) => `${row.parent_user_id}-${row.student_id}`}
            size="middle"
            loading={linksLoading}
            columns={linkColumns}
            dataSource={normalizedLinks}
            scroll={{ x: 860 }}
            pagination={{
              pageSize: 10,
              showSizeChanger: true,
              pageSizeOptions: ['10', '20', '50'],
              showTotal: (total, range) => (
                <span className="font-mono text-[12px] text-ink-2 tabular-nums">
                  {range[0]}–{range[1]} of {total.toLocaleString()} links
                </span>
              ),
            }}
          />
        </Card>

        {/* Section 2: Global Parent Invitations Oversight */}
        <Card
          variant="outlined"
          title={
            <div className="flex flex-wrap items-center gap-2.5">
              <span className="text-[16px] font-semibold text-ink">
                Global Parent Invitations Oversight
              </span>
              <Tag variant="outlined" className="!m-0 font-mono tabular-nums">
                {invPagination.total.toLocaleString()} total
              </Tag>
            </div>
          }
          extra={
            <AntButton
              icon={<ReloadOutlined />}
              loading={invLoading}
              onClick={() => setInvReloadNonce((n) => n + 1)}
            >
              Refresh
            </AntButton>
          }
          styles={{ body: { padding: 0 } }}
          className="overflow-hidden"
        >
          <div className="px-5 py-4 border-b border-line bg-surface-2 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <Segmented<InvitationStatusFilter>
              value={invStatusFilter}
              onChange={(val) => {
                setInvStatusFilter(val);
                setInvPage(1);
              }}
              options={[
                { label: 'All', value: 'all' },
                { label: 'Pending', value: 'pending' },
                { label: 'Accepted', value: 'accepted' },
                { label: 'Revoked', value: 'revoked' },
                { label: 'Expired', value: 'expired' },
              ]}
            />

            <div className="flex flex-wrap items-center gap-2.5">
              <Input.Search
                allowClear
                placeholder="Filter by parent email..."
                value={invEmailInput}
                onChange={(e) => {
                  const next = e.target.value;
                  setInvEmailInput(next);
                  if (next === '') {
                    setDebouncedInvEmail('');
                    setInvPage(1);
                  }
                }}
                onSearch={(value) => {
                  setDebouncedInvEmail(value.trim());
                  setInvPage(1);
                }}
                className="w-full sm:w-64"
              />
              <Select
                showSearch
                allowClear
                optionFilterProp="label"
                loading={optionsLoading}
                placeholder="Filter by student"
                value={invStudentFilter}
                options={studentSelectOptions}
                onChange={(val) => {
                  setInvStudentFilter(val);
                  setInvPage(1);
                }}
                className="w-full sm:w-64"
              />
              {hasInvitationFilters && (
                <AntButton
                  icon={<ClearOutlined />}
                  onClick={() => {
                    setInvStatusFilter('all');
                    setInvEmailInput('');
                    setDebouncedInvEmail('');
                    setInvStudentFilter(undefined);
                    setInvPage(1);
                  }}
                >
                  Reset
                </AntButton>
              )}
            </div>
          </div>

          {invError && (
            <div className="p-4 border-b border-line">
              <Alert
                type="error"
                showIcon
                title="Unable to load parent invitations"
                description={invError}
                action={
                  <AntButton
                    size="small"
                    loading={invLoading}
                    onClick={() => setInvReloadNonce((n) => n + 1)}
                  >
                    Retry
                  </AntButton>
                }
              />
            </div>
          )}

          <Table<ParentInvitationItem>
            rowKey="id"
            size="middle"
            loading={invLoading}
            columns={invitationColumns}
            dataSource={invitations}
            scroll={{ x: 960 }}
            pagination={{
              current: invPagination.current_page,
              pageSize: invPagination.per_page,
              total: invPagination.total,
              pageSizeOptions: ['10', '15', '25', '50'],
              showSizeChanger: true,
              showTotal: (total, range) => (
                <span className="font-mono text-[12px] text-ink-2 tabular-nums">
                  {range[0]}–{range[1]} of {total.toLocaleString()} invitations
                </span>
              ),
              onChange: (nextPage, nextPageSize) => {
                if (nextPageSize !== invPerPage) {
                  setInvPerPage(nextPageSize);
                  setInvPage(1);
                } else {
                  setInvPage(nextPage);
                }
              },
            }}
          />
        </Card>
      </Page>

      {/* Direct Link Modal */}
      <Modal
        destroyOnHidden
        width={520}
        open={directLinkOpen}
        title="Create Direct Parent-Student Link"
        okText="Create Link"
        okButtonProps={{ loading: directLinkSubmitting }}
        cancelButtonProps={{ disabled: directLinkSubmitting }}
        onCancel={() => {
          if (!directLinkSubmitting) {
            setDirectLinkOpen(false);
            setDirectLinkError(null);
          }
        }}
        onOk={() => directLinkForm.submit()}
      >
        <div className="space-y-4 pt-2">
          {directLinkError && (
            <Alert
              type="error"
              showIcon
              title="Unable to create parent link"
              description={directLinkError}
            />
          )}

          {!optionsLoading && activeParentSelectOptions.length === 0 && (
            <Alert
              type="info"
              showIcon
              title="No active parent accounts found"
              description="Provision or activate a parent account before creating a direct link."
            />
          )}

          <Form<DirectLinkFormValues>
            form={directLinkForm}
            layout="vertical"
            onFinish={(values) => void handleDirectLinkSubmit(values)}
          >
            <Form.Item
              label="Parent / Guardian (Active Accounts)"
              name="parent_user_id"
              rules={[{ required: true, message: 'Please select an active parent account' }]}
            >
              <Select
                showSearch
                optionFilterProp="label"
                loading={optionsLoading}
                options={activeParentSelectOptions}
                placeholder="Search active parent by name or email..."
              />
            </Form.Item>

            <Form.Item
              label="Student"
              name="student_id"
              rules={[{ required: true, message: 'Please select a student' }]}
            >
              <Select
                showSearch
                optionFilterProp="label"
                loading={optionsLoading}
                options={studentSelectOptions}
                placeholder="Search student by number or name..."
              />
            </Form.Item>

            <Form.Item
              label="Audit Note (Optional)"
              name="note"
              className="!mb-0"
              rules={[{ max: 255, message: 'Note cannot exceed 255 characters' }]}
            >
              <Input
                maxLength={255}
                showCount
                allowClear
                placeholder="e.g. Verified guardian identity at faculty office"
              />
            </Form.Item>
          </Form>
        </div>
      </Modal>
    </AppLayout>
  );
};
