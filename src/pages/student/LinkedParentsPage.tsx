import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Alert,
  App,
  Button,
  Card,
  Empty,
  Popconfirm,
  Segmented,
  Table,
  Tag,
} from 'antd';
import type { TableColumnsType } from 'antd';
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import {
  formatUtcTimestamp,
  userApi,
  type PaginationMeta,
  type ParentInvitationItem,
  type ParentInvitationStatus,
  type StudentLinkedParentRow,
} from '../../services/auditUsers';

type InvitationFilter = 'all' | ParentInvitationStatus;

function parentStatusTag(status: string | null | undefined): {
  color: 'success' | 'warning' | 'error' | 'default';
  label: string;
} {
  switch ((status ?? '').toLowerCase()) {
    case 'active':
      return { color: 'success', label: 'Active' };
    case 'pending':
      return { color: 'warning', label: 'Pending' };
    case 'suspended':
      return { color: 'error', label: 'Suspended' };
    default:
      return { color: 'default', label: status ? status : 'Linked' };
  }
}

function invitationStatusTag(status: ParentInvitationStatus | string): {
  color: 'blue' | 'success' | 'default' | 'warning';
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
      return { color: 'default', label: String(status || 'Unknown') };
  }
}

export const LinkedParentsPage: React.FC = () => {
  const { message } = App.useApp();

  const [studentId, setStudentId] = useState<number | null>(null);
  const [linkedParents, setLinkedParents] = useState<StudentLinkedParentRow[]>([]);
  const [linksLoading, setLinksLoading] = useState(true);
  const [linksError, setLinksError] = useState<string | null>(null);
  const [revokingParentId, setRevokingParentId] = useState<number | null>(null);

  const [statusFilter, setStatusFilter] = useState<InvitationFilter>('all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [invitations, setInvitations] = useState<ParentInvitationItem[]>([]);
  const [pagination, setPagination] = useState<PaginationMeta>({
    current_page: 1,
    per_page: 10,
    total: 0,
    last_page: 1,
  });
  const [invitationsLoading, setInvitationsLoading] = useState(true);
  const [invitationsError, setInvitationsError] = useState<string | null>(null);
  const [revokingInvitationId, setRevokingInvitationId] = useState<number | null>(null);

  const fetchParentLinks = useCallback(async () => {
    setLinksLoading(true);
    setLinksError(null);
    try {
      const env = await userApi.parentLinks();
      setStudentId(env.data?.student_id ?? null);
      setLinkedParents(
        Array.isArray(env.data?.linked_parents) ? env.data.linked_parents : []
      );
    } catch (err) {
      setLinksError(
        err instanceof Error ? err.message : 'Unable to load linked parents.'
      );
    } finally {
      setLinksLoading(false);
    }
  }, []);

  const fetchInvitations = useCallback(async () => {
    setInvitationsLoading(true);
    setInvitationsError(null);
    try {
      const env = await userApi.listInvitations({
        status: statusFilter === 'all' ? undefined : statusFilter,
        page,
        per_page: perPage,
      });
      setInvitations(
        Array.isArray(env.data?.invitations) ? env.data.invitations : []
      );
      setPagination(
        env.data?.pagination ?? {
          current_page: page,
          per_page: perPage,
          total: 0,
          last_page: 1,
        }
      );
    } catch (err) {
      setInvitationsError(
        err instanceof Error ? err.message : 'Unable to load parent invitations.'
      );
    } finally {
      setInvitationsLoading(false);
    }
  }, [statusFilter, page, perPage]);

  useEffect(() => {
    void fetchParentLinks();
  }, [fetchParentLinks]);

  useEffect(() => {
    void fetchInvitations();
  }, [fetchInvitations]);

  const handleRevokeParent = async (row: StudentLinkedParentRow) => {
    if (!studentId) {
      message.error('Student profile ID is unavailable.');
      return;
    }
    setRevokingParentId(row.parent_user_id);
    try {
      await userApi.revokeLink(studentId, row.parent_user_id);
      message.success(`Revoked parent access for ${row.name}.`);
      await fetchParentLinks();
    } catch (err) {
      message.error(
        err instanceof Error ? err.message : 'Unable to revoke parent access.'
      );
    } finally {
      setRevokingParentId(null);
    }
  };

  const handleRevokeInvitation = async (invitationId: number) => {
    setRevokingInvitationId(invitationId);
    try {
      await userApi.revokeInvitation(invitationId);
      message.success('Invitation cancelled.');
      await fetchInvitations();
    } catch (err) {
      message.error(
        err instanceof Error ? err.message : 'Unable to cancel invitation.'
      );
    } finally {
      setRevokingInvitationId(null);
    }
  };

  const parentColumns: TableColumnsType<StudentLinkedParentRow> = [
    {
      title: 'Parent / Guardian',
      dataIndex: 'name',
      key: 'name',
      render: (name: string) => (
        <span className="font-medium text-ink text-[14px]">{name}</span>
      ),
    },
    {
      title: 'Email',
      dataIndex: 'email',
      key: 'email',
      render: (email: string) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {email}
        </span>
      ),
    },
    {
      title: 'Status',
      dataIndex: 'status',
      key: 'status',
      width: 120,
      render: (status: string | null) => {
        const meta = parentStatusTag(status);
        return (
          <Tag variant="outlined" color={meta.color} className="!m-0 !text-[12px]">
            {meta.label}
          </Tag>
        );
      },
    },
    {
      title: 'Linked At',
      dataIndex: 'linked_at',
      key: 'linked_at',
      width: 200,
      render: (linkedAt: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {formatUtcTimestamp(linkedAt)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      width: 150,
      align: 'right',
      render: (_, row) => (
        <Popconfirm
          title={`Revoke access for ${row.name}?`}
          description={`${row.name} (${row.email}) will immediately lose access to your attendance summaries and notifications.`}
          okText="Revoke access"
          okButtonProps={{ danger: true }}
          cancelText="Cancel"
          onConfirm={() => void handleRevokeParent(row)}
        >
          <Button
            danger
            size="small"
            loading={revokingParentId === row.parent_user_id}
            disabled={
              revokingParentId !== null && revokingParentId !== row.parent_user_id
            }
          >
            Revoke access
          </Button>
        </Popconfirm>
      ),
    },
  ];

  const invitationColumns: TableColumnsType<ParentInvitationItem> = [
    {
      title: 'Invited Email',
      dataIndex: 'parent_email',
      key: 'parent_email',
      render: (email: string | null) =>
        email ? (
          <span className="font-mono text-[12px] text-ink tabular-nums">
            {email}
          </span>
        ) : (
          <span className="text-[13px] text-ink-2">Any guardian account</span>
        ),
    },
    {
      title: 'Status',
      dataIndex: 'status',
      key: 'status',
      width: 120,
      render: (status: ParentInvitationStatus) => {
        const meta = invitationStatusTag(status);
        return (
          <Tag variant="outlined" color={meta.color} className="!m-0 !text-[12px]">
            {meta.label}
          </Tag>
        );
      },
    },
    {
      title: 'Created',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 190,
      render: (createdAt: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {formatUtcTimestamp(createdAt)}
        </span>
      ),
    },
    {
      title: 'Expires',
      dataIndex: 'expires_at',
      key: 'expires_at',
      width: 190,
      render: (expiresAt: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {formatUtcTimestamp(expiresAt)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      width: 120,
      align: 'right',
      render: (_, row) =>
        row.status === 'pending' ? (
          <Popconfirm
            title="Cancel this invitation?"
            description="This single-use invitation code will immediately become invalid and cannot be redeemed."
            okText="Cancel invitation"
            okButtonProps={{ danger: true }}
            cancelText="Keep"
            onConfirm={() => void handleRevokeInvitation(row.id)}
          >
            <Button
              danger
              size="small"
              loading={revokingInvitationId === row.id}
              disabled={
                revokingInvitationId !== null && revokingInvitationId !== row.id
              }
            >
              Cancel
            </Button>
          </Popconfirm>
        ) : (
          <span className="text-[12px] text-ink-3">—</span>
        ),
    },
  ];

  return (
    <AppLayout heading="Parent access">
      <Page
        title="Parent access"
        description="Manage linked parent or guardian accounts and review single-use invitation history."
        actions={
          <Link to="/student/parent/invite">
            <Button type="primary" icon={<PlusOutlined />}>
              Invite Parent
            </Button>
          </Link>
        }
      >
        {/* Section 1: Linked Parents & Guardians */}
        <Card
          variant="outlined"
          title={
            <div className="flex items-center gap-2.5 flex-wrap">
              <span className="text-[15px] font-semibold text-ink">
                Linked parents &amp; guardians
              </span>
              {!linksLoading && (
                <Tag
                  variant="outlined"
                  className="font-mono tabular-nums !m-0 !text-[12px]"
                >
                  {linkedParents.length} linked
                </Tag>
              )}
            </div>
          }
          extra={
            <Button
              size="small"
              icon={<ReloadOutlined />}
              loading={linksLoading}
              onClick={() => void fetchParentLinks()}
            >
              Refresh
            </Button>
          }
        >
          {linksError && (
            <Alert
              type="error"
              showIcon
              title="Unable to load linked parents"
              description={linksError}
              className="mb-4"
              action={
                <Button size="small" onClick={() => void fetchParentLinks()}>
                  Retry
                </Button>
              }
            />
          )}

          {!linksLoading && linkedParents.length === 0 ? (
            <Empty
              description={
                <span className="text-[13px] text-ink-2">
                  No parent or guardian linked yet. Generate a single-use invitation code to grant view access to your attendance.
                </span>
              }
            >
              <Link to="/student/parent/invite">
                <Button type="primary" icon={<PlusOutlined />}>
                  Invite Parent
                </Button>
              </Link>
            </Empty>
          ) : (
            <Table<StudentLinkedParentRow>
              rowKey="parent_user_id"
              columns={parentColumns}
              dataSource={linkedParents}
              loading={linksLoading}
              pagination={false}
              scroll={{ x: 640 }}
            />
          )}
        </Card>

        {/* Section 2: Parent Invitations History */}
        <Card
          variant="outlined"
          title={
            <span className="text-[15px] font-semibold text-ink">
              Parent invitations history
            </span>
          }
          extra={
            <div className="flex flex-wrap items-center gap-2 max-w-full">
              <Segmented<InvitationFilter>
                value={statusFilter}
                className="max-w-full overflow-x-auto"
                onChange={(next) => {
                  setStatusFilter(next);
                  setPage(1);
                }}
                options={[
                  { label: 'All', value: 'all' },
                  { label: 'Pending', value: 'pending' },
                  { label: 'Accepted', value: 'accepted' },
                  { label: 'Revoked', value: 'revoked' },
                  { label: 'Expired', value: 'expired' },
                ]}
              />
              <Button
                size="small"
                icon={<ReloadOutlined />}
                loading={invitationsLoading}
                onClick={() => void fetchInvitations()}
              >
                Refresh
              </Button>
            </div>
          }
        >
          {invitationsError && (
            <Alert
              type="error"
              showIcon
              title="Unable to load parent invitations"
              description={invitationsError}
              className="mb-4"
              action={
                <Button size="small" onClick={() => void fetchInvitations()}>
                  Retry
                </Button>
              }
            />
          )}

          <Table<ParentInvitationItem>
            rowKey="id"
            columns={invitationColumns}
            dataSource={invitations}
            loading={invitationsLoading}
            scroll={{ x: 640 }}
            locale={{
              emptyText: (
                <Empty
                  description={
                    <span className="text-[13px] text-ink-2">
                      {statusFilter === 'all'
                        ? 'No parent invitations created yet.'
                        : `No ${statusFilter} parent invitations found.`}
                    </span>
                  }
                />
              ),
            }}
            pagination={{
              current: pagination.current_page,
              pageSize: pagination.per_page,
              total: pagination.total,
              showSizeChanger: true,
              pageSizeOptions: [10, 15, 25],
              showTotal: (total, range) => (
                <span className="text-[12px] text-ink-2 tabular-nums">
                  {range[0]}–{range[1]} of {total}
                </span>
              ),
              onChange: (nextPage, nextPageSize) => {
                setPage(nextPageSize !== perPage ? 1 : nextPage);
                setPerPage(nextPageSize);
              },
            }}
          />
        </Card>
      </Page>
    </AppLayout>
  );
};
