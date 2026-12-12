import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Alert,
  App,
  Button,
  Card,
  Empty,
  Form,
  Input,
  Popconfirm,
  Select,
  Table,
  Tag,
  Typography,
} from 'antd';
import type { TableColumnsType } from 'antd';
import { LinkOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../components/layout/AppLayout';
import { Page } from '../components/layout/Page';
import {
  formatUtcTimestamp,
  userApi,
  type ParentInvitationItem,
  type ParentLinkedStudentRow,
} from '../services/auditUsers';

interface CreateInviteValues {
  parent_email?: string;
  ttl_minutes: number;
}

interface AcceptInviteValues {
  invite_code: string;
}

interface AcceptSuccessState {
  studentLabel: string;
}

const TTL_OPTIONS = [
  { value: 30, label: '30 minutes' },
  { value: 60, label: '1 hour (default)' },
  { value: 360, label: '6 hours' },
  { value: 1440, label: '24 hours' },
  { value: 10080, label: '7 days' },
];

export const ParentInvitationPage: React.FC<{ accept?: boolean }> = ({
  accept = false,
}) => {
  const { message } = App.useApp();

  // Student invite creation state
  const [inviteForm] = Form.useForm<CreateInviteValues>();
  const [creating, setCreating] = useState(false);
  const [createError, setCreateError] = useState<string | null>(null);
  const [createdResult, setCreatedResult] = useState<{
    invitation: ParentInvitationItem;
    invite_code: string;
  } | null>(null);

  // Parent redemption & monitoring state
  const [acceptForm] = Form.useForm<AcceptInviteValues>();
  const [accepting, setAccepting] = useState(false);
  const [acceptError, setAcceptError] = useState<string | null>(null);
  const [acceptSuccess, setAcceptSuccess] = useState<AcceptSuccessState | null>(null);

  const [incomingInvitations, setIncomingInvitations] = useState<ParentInvitationItem[]>([]);
  const [incomingLoading, setIncomingLoading] = useState(accept);
  const [incomingError, setIncomingError] = useState<string | null>(null);

  const [linkedStudents, setLinkedStudents] = useState<ParentLinkedStudentRow[]>([]);
  const [linkedLoading, setLinkedLoading] = useState(accept);
  const [linkedError, setLinkedError] = useState<string | null>(null);
  const [unlinkingStudentId, setUnlinkingStudentId] = useState<number | null>(null);

  const fetchIncomingInvitations = useCallback(async () => {
    setIncomingLoading(true);
    setIncomingError(null);
    try {
      const env = await userApi.listInvitations({
        status: 'pending',
        per_page: 10,
      });
      setIncomingInvitations(
        Array.isArray(env.data?.invitations) ? env.data.invitations : []
      );
    } catch (err) {
      setIncomingError(
        err instanceof Error
          ? err.message
          : 'Unable to load incoming invitations.'
      );
    } finally {
      setIncomingLoading(false);
    }
  }, []);

  const fetchLinkedStudents = useCallback(async () => {
    setLinkedLoading(true);
    setLinkedError(null);
    try {
      const env = await userApi.parentLinks();
      setLinkedStudents(
        Array.isArray(env.data?.linked_students) ? env.data.linked_students : []
      );
    } catch (err) {
      setLinkedError(
        err instanceof Error ? err.message : 'Unable to load linked students.'
      );
    } finally {
      setLinkedLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!accept) return;
    void fetchIncomingInvitations();
    void fetchLinkedStudents();
  }, [accept, fetchIncomingInvitations, fetchLinkedStudents]);

  const handleCreateInvitation = async (values: CreateInviteValues) => {
    if (creating) return;
    setCreating(true);
    setCreateError(null);
    const trimmedEmail = values.parent_email?.trim().toLowerCase() ?? '';
    try {
      const env = await userApi.createInvitation({
        ...(trimmedEmail ? { parent_email: trimmedEmail } : {}),
        ttl_minutes: values.ttl_minutes,
      });
      setCreatedResult(env.data);
      message.success('Single-use parent invitation code generated.');
    } catch (err) {
      setCreateError(
        err instanceof Error
          ? err.message
          : 'Unable to generate parent invitation code.'
      );
    } finally {
      setCreating(false);
    }
  };

  const handleAcceptInvitation = async (values: AcceptInviteValues) => {
    if (accepting) return;
    setAccepting(true);
    setAcceptError(null);
    setAcceptSuccess(null);
    try {
      const env = await userApi.acceptInvitation(values.invite_code);
      const rawStudent = env.data?.student as
        | { name?: string; student_number?: string }
        | undefined;
      const label =
        rawStudent?.name ||
        rawStudent?.student_number ||
        'the student profile';
      setAcceptSuccess({ studentLabel: label });
      acceptForm.resetFields();
      message.success(`Linked to ${label}.`);
      await Promise.all([fetchIncomingInvitations(), fetchLinkedStudents()]);
    } catch (err) {
      setAcceptError(
        err instanceof Error ? err.message : 'Unable to redeem invitation code.'
      );
    } finally {
      setAccepting(false);
    }
  };

  const handleUnlinkStudent = async (child: ParentLinkedStudentRow) => {
    setUnlinkingStudentId(child.student_id);
    try {
      await userApi.revokeLink(child.student_id);
      message.success(`Unlinked from ${child.name}.`);
      await fetchLinkedStudents();
    } catch (err) {
      message.error(
        err instanceof Error ? err.message : 'Unable to unlink student account.'
      );
    } finally {
      setUnlinkingStudentId(null);
    }
  };

  const incomingColumns: TableColumnsType<ParentInvitationItem> = [
    {
      title: 'Student',
      key: 'student',
      render: (_, row) => (
        <div>
          <div className="font-medium text-ink text-[14px]">
            {row.student_name || 'Student'}
          </div>
          {row.student_number && (
            <div className="font-mono text-[12px] text-ink-2 tabular-nums">
              {row.student_number}
            </div>
          )}
        </div>
      ),
    },
    {
      title: 'Created',
      dataIndex: 'created_at',
      key: 'created_at',
      width: 175,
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
      width: 175,
      render: (expiresAt: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {formatUtcTimestamp(expiresAt)}
        </span>
      ),
    },
    {
      title: 'Status',
      key: 'status',
      width: 100,
      render: () => (
        <Tag color="processing" variant="outlined" className="!m-0 !text-[12px]">
          Pending
        </Tag>
      ),
    },
  ];

  const linkedStudentColumns: TableColumnsType<ParentLinkedStudentRow> = [
    {
      title: 'Student ID',
      dataIndex: 'student_number',
      key: 'student_number',
      width: 140,
      render: (studentNumber: string) => (
        <span className="font-mono text-[12px] font-medium text-ink tabular-nums">
          {studentNumber}
        </span>
      ),
    },
    {
      title: 'Student',
      key: 'name',
      render: (_, row) => (
        <div>
          <div className="font-medium text-ink text-[14px]">{row.name}</div>
          {row.email && (
            <div className="font-mono text-[12px] text-ink-2 tabular-nums">
              {row.email}
            </div>
          )}
        </div>
      ),
    },
    {
      title: 'Programme / Faculty',
      key: 'academic',
      width: 180,
      render: (_, row) =>
        row.programme_code || row.faculty_code ? (
          <div className="flex flex-wrap items-center gap-1.5">
            {row.programme_code && (
              <Tag variant="outlined" className="font-mono !m-0 !text-[12px]">
                {row.programme_code}
              </Tag>
            )}
            {row.faculty_code && (
              <Tag variant="outlined" className="font-mono !m-0 !text-[12px]">
                {row.faculty_code}
              </Tag>
            )}
          </div>
        ) : (
          <span className="text-[12px] text-ink-3">—</span>
        ),
    },
    {
      title: 'Linked At',
      dataIndex: 'linked_at',
      key: 'linked_at',
      width: 190,
      render: (linkedAt: string | null) => (
        <span className="font-mono text-[12px] text-ink-2 tabular-nums">
          {formatUtcTimestamp(linkedAt)}
        </span>
      ),
    },
    {
      title: 'Action',
      key: 'action',
      width: 110,
      align: 'right',
      render: (_, child) => (
        <Popconfirm
          title={`Unlink ${child.name}?`}
          description={`You will stop receiving attendance updates and alerts for ${child.name} (${child.student_number}).`}
          okText="Unlink"
          okButtonProps={{ danger: true }}
          cancelText="Cancel"
          onConfirm={() => void handleUnlinkStudent(child)}
        >
          <Button
            danger
            size="small"
            loading={unlinkingStudentId === child.student_id}
            disabled={
              unlinkingStudentId !== null &&
              unlinkingStudentId !== child.student_id
            }
          >
            Unlink
          </Button>
        </Popconfirm>
      ),
    },
  ];

  if (!accept) {
    return (
      <AppLayout heading="Invite parent">
        <Page
          title="Parent access"
          description="Generate a single-use, time-limited invitation code for a parent or guardian."
        >
          <div className="max-w-2xl">
            <Card
              variant="outlined"
              title={
                <span className="text-[15px] font-semibold text-ink">
                  {createdResult
                    ? 'Invitation code ready'
                    : 'Generate parent invitation'}
                </span>
              }
            >
              {createdResult ? (
                <div className="space-y-4">
                  <Alert
                    type="success"
                    showIcon
                    title="Single-use invitation code generated"
                    description="Share this code securely with your parent or guardian. It is displayed only once."
                  />

                  <div className="rounded-lg border border-line bg-surface-2 p-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <div className="text-[12px] font-medium text-ink-2 mb-1">
                        Invitation code
                      </div>
                      <Typography.Text
                        copyable={{ text: createdResult.invite_code }}
                        className="font-mono !text-[22px] font-semibold tracking-wider text-ink tabular-nums"
                      >
                        {createdResult.invite_code}
                      </Typography.Text>
                    </div>
                    {createdResult.invitation.parent_email && (
                      <Tag
                        variant="outlined"
                        className="font-mono !m-0 !text-[12px]"
                      >
                        Restricted: {createdResult.invitation.parent_email}
                      </Tag>
                    )}
                  </div>

                  <div className="text-[13px] text-ink-2">
                    Expires at{' '}
                    <span className="font-mono tabular-nums font-medium text-ink">
                      {formatUtcTimestamp(createdResult.invitation.expires_at)}
                    </span>
                  </div>

                  <div className="flex flex-wrap items-center gap-2.5 pt-1">
                    <Link to="/student/parent">
                      <Button type="primary">View Linked Parents</Button>
                    </Link>
                    <Button
                      onClick={() => {
                        setCreatedResult(null);
                        setCreateError(null);
                        inviteForm.resetFields();
                      }}
                    >
                      Generate Another Code
                    </Button>
                  </div>
                </div>
              ) : (
                <Form<CreateInviteValues>
                  form={inviteForm}
                  layout="vertical"
                  initialValues={{ ttl_minutes: 60 }}
                  onFinish={(vals) => void handleCreateInvitation(vals)}
                >
                  <Form.Item
                    name="parent_email"
                    label={
                      <span className="text-[13px] font-medium text-ink">
                        Parent email (optional)
                      </span>
                    }
                    extra={
                      <span className="text-[12px] text-ink-3">
                        Restricting to a specific email lets that parent see the incoming invitation notification on their account.
                      </span>
                    }
                    rules={[
                      {
                        type: 'email',
                        message: 'Please enter a valid email address.',
                      },
                      {
                        max: 255,
                        message: 'Email cannot exceed 255 characters.',
                      },
                    ]}
                  >
                    <Input
                      type="email"
                      placeholder="parent@gmail.com (optional restriction)"
                      size="large"
                      autoComplete="off"
                    />
                  </Form.Item>

                  <Form.Item
                    name="ttl_minutes"
                    label={
                      <span className="text-[13px] font-medium text-ink">
                        Invitation expiry
                      </span>
                    }
                    rules={[
                      {
                        required: true,
                        message: 'Select an expiry duration.',
                      },
                    ]}
                  >
                    <Select size="large" options={TTL_OPTIONS} />
                  </Form.Item>

                  {createError && (
                    <Alert
                      type="error"
                      showIcon
                      title="Unable to create invitation"
                      description={createError}
                      className="mb-4"
                    />
                  )}

                  <Button
                    type="primary"
                    htmlType="submit"
                    size="large"
                    loading={creating}
                  >
                    Generate Invitation Code
                  </Button>
                </Form>
              )}
            </Card>
          </div>
        </Page>
      </AppLayout>
    );
  }

  return (
    <AppLayout heading="Link student">
      <Page
        title="Link student"
        description="Redeem a single-use invitation code from your child and manage linked student accounts."
      >
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
          {/* Card 1: Redeem Invitation Code */}
          <div className="lg:col-span-5">
            <Card
              variant="outlined"
              title={
                <span className="text-[15px] font-semibold text-ink">
                  Redeem invitation code
                </span>
              }
            >
              {acceptSuccess && (
                <Alert
                  type="success"
                  showIcon
                  title="Student account linked"
                  description={
                    <div className="space-y-2.5">
                      <div>
                        You can now monitor attendance and alerts for{' '}
                        <span className="font-medium text-ink">
                          {acceptSuccess.studentLabel}
                        </span>
                        .
                      </div>
                      <Link to="/parent">
                        <Button type="primary" size="small">
                          Go to Parent Overview
                        </Button>
                      </Link>
                    </div>
                  }
                  className="mb-4"
                />
              )}

              <Form<AcceptInviteValues>
                form={acceptForm}
                layout="vertical"
                onFinish={(vals) => void handleAcceptInvitation(vals)}
              >
                <Form.Item
                  name="invite_code"
                  label={
                    <span className="text-[13px] font-medium text-ink">
                      Invitation code
                    </span>
                  }
                  normalize={(val: string) => (val ?? '').toUpperCase()}
                  extra={
                    <span className="text-[12px] text-ink-3">
                      Enter the single-use code generated by your child (letters, numbers, and hyphens).
                    </span>
                  }
                  rules={[
                    {
                      required: true,
                      message: 'Enter the invitation code shared by your child.',
                    },
                    {
                      validator: (_, value: string) => {
                        const trimmed = (value ?? '').trim();
                        if (!trimmed) return Promise.resolve();
                        if (trimmed.length < 6) {
                          return Promise.reject(
                            new Error('Invitation code must be at least 6 characters.')
                          );
                        }
                        if (!/^[A-Z0-9-]+$/.test(trimmed)) {
                          return Promise.reject(
                            new Error('Use letters, numbers, and hyphens only.')
                          );
                        }
                        return Promise.resolve();
                      },
                    },
                  ]}
                >
                  <Input
                    placeholder="e.g. ATT-A1B2C3D4E5F6"
                    size="large"
                    autoComplete="off"
                    className="font-mono uppercase tracking-wider"
                  />
                </Form.Item>

                {acceptError && (
                  <Alert
                    type="error"
                    showIcon
                    title="Unable to redeem invitation code"
                    description={acceptError}
                    className="mb-4"
                  />
                )}

                <Button
                  type="primary"
                  htmlType="submit"
                  size="large"
                  icon={<LinkOutlined />}
                  loading={accepting}
                >
                  Link Student Account
                </Button>
              </Form>
            </Card>
          </div>

          {/* Card 2: Incoming Invitations for Your Email */}
          <div className="lg:col-span-7">
            <Card
              variant="outlined"
              title={
                <span className="text-[15px] font-semibold text-ink">
                  Incoming invitations for your email
                </span>
              }
              extra={
                <Button
                  size="small"
                  icon={<ReloadOutlined />}
                  loading={incomingLoading}
                  onClick={() => void fetchIncomingInvitations()}
                >
                  Refresh
                </Button>
              }
            >
              <div className="space-y-4">
                <Alert
                  type="info"
                  showIcon
                  title="Code security"
                  description="For security, invitation codes are never shown here — enter the one-time code shared by your child to accept."
                />

                {incomingError && (
                  <Alert
                    type="error"
                    showIcon
                    title="Unable to load incoming invitations"
                    description={incomingError}
                    action={
                      <Button
                        size="small"
                        onClick={() => void fetchIncomingInvitations()}
                      >
                        Retry
                      </Button>
                    }
                  />
                )}

                {!incomingLoading && incomingInvitations.length === 0 ? (
                  <Empty
                    description={
                      <span className="text-[13px] text-ink-2">
                        No pending invitations addressed to your email.
                      </span>
                    }
                  />
                ) : (
                  <Table<ParentInvitationItem>
                    rowKey="id"
                    columns={incomingColumns}
                    dataSource={incomingInvitations}
                    loading={incomingLoading}
                    pagination={false}
                    scroll={{ x: 520 }}
                  />
                )}
              </div>
            </Card>
          </div>

          {/* Card 3: Currently Linked Students */}
          <div className="lg:col-span-12">
            <Card
              variant="outlined"
              title={
                <div className="flex items-center gap-2.5 flex-wrap">
                  <span className="text-[15px] font-semibold text-ink">
                    Currently linked students
                  </span>
                  {!linkedLoading && (
                    <Tag
                      variant="outlined"
                      className="font-mono tabular-nums !m-0 !text-[12px]"
                    >
                      {linkedStudents.length} linked
                    </Tag>
                  )}
                </div>
              }
              extra={
                <Button
                  size="small"
                  icon={<ReloadOutlined />}
                  loading={linkedLoading}
                  onClick={() => void fetchLinkedStudents()}
                >
                  Refresh
                </Button>
              }
            >
              {linkedError && (
                <Alert
                  type="error"
                  showIcon
                  title="Unable to load linked students"
                  description={linkedError}
                  className="mb-4"
                  action={
                    <Button
                      size="small"
                      onClick={() => void fetchLinkedStudents()}
                    >
                      Retry
                    </Button>
                  }
                />
              )}

              {!linkedLoading && linkedStudents.length === 0 ? (
                <Empty
                  description={
                    <span className="text-[13px] text-ink-2">
                      No student accounts linked yet. Redeem a single-use invitation code above to link a student.
                    </span>
                  }
                />
              ) : (
                <Table<ParentLinkedStudentRow>
                  rowKey="student_id"
                  columns={linkedStudentColumns}
                  dataSource={linkedStudents}
                  loading={linkedLoading}
                  pagination={false}
                  scroll={{ x: 640 }}
                />
              )}
            </Card>
          </div>
        </div>
      </Page>
    </AppLayout>
  );
};
