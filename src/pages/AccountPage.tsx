import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Alert,
  App,
  Avatar,
  Button,
  Card,
  Descriptions,
  Divider,
  Form,
  Input,
  Modal,
  Popconfirm,
  Skeleton,
  Tag,
  Typography,
  Upload,
} from 'antd';
import type { DescriptionsProps, UploadFile } from 'antd';
import {
  CheckCircleOutlined,
  DeleteOutlined,
  GoogleOutlined,
  KeyOutlined,
  LinkOutlined,
  ReloadOutlined,
  SafetyCertificateOutlined,
  SaveOutlined,
  SyncOutlined,
  UploadOutlined,
} from '@ant-design/icons';
import { AppLayout } from '../components/layout/AppLayout';
import { Page } from '../components/layout/Page';
import { LoadingOverlay } from '../components/common/LoadingIndicator';
import { useTheme } from '../context/ThemeContext';
import {
  AUTH_CHANGED,
  AUTH_USER_KEY,
  readSession,
} from '../services/session';
import {
  formatRoleLabel,
  formatUtcTimestamp,
  normalizeDisplayRole,
  userApi,
  type BackendUserStatus,
  type RotateTokenPayload,
  type UserProfileRecord,
} from '../services/auditUsers';

const MAX_AVATAR_BYTES = 10 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = new Set([
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/gif',
]);
const ALLOWED_IMAGE_EXT_RE = /\.(jpe?g|png|webp|gif)$/i;

interface ProfileFormValues {
  name: string;
}

function getInitials(name: string | null | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  return parts
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
}

function statusTagProps(status: BackendUserStatus | null | undefined): {
  color: 'success' | 'warning' | 'error' | 'default';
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

function syncSessionDisplayName(updatedName: string): void {
  try {
    const current = readSession();
    if (!current) return;
    const cleanName = updatedName.trim();
    if (!cleanName) return;
    const nextAvatar = getInitials(cleanName) || current.avatar;
    localStorage.setItem(
      AUTH_USER_KEY,
      JSON.stringify({
        ...current,
        name: cleanName,
        avatar: nextAvatar,
      })
    );
    window.dispatchEvent(new Event(AUTH_CHANGED));
  } catch {
    // Ignore storage access errors
  }
}

export const AccountPage: React.FC = () => {
  const { message } = App.useApp();
  const { isDark } = useTheme();
  const [form] = Form.useForm<ProfileFormValues>();

  const [profile, setProfile] = useState<UserProfileRecord | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);

  const [savingProfile, setSavingProfile] = useState(false);
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [fileList, setFileList] = useState<UploadFile[]>([]);
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  const previewUrlRef = useRef<string | null>(null);

  const [rotatingToken, setRotatingToken] = useState(false);
  const [revokingToken, setRevokingToken] = useState(false);
  const [revealedToken, setRevealedToken] = useState<RotateTokenPayload | null>(null);

  const setManagedPreviewUrl = useCallback((nextUrl: string | null) => {
    if (previewUrlRef.current && previewUrlRef.current !== nextUrl) {
      URL.revokeObjectURL(previewUrlRef.current);
    }
    previewUrlRef.current = nextUrl;
    setPreviewUrl(nextUrl);
  }, []);

  const clearSelectedUpload = useCallback(() => {
    setSelectedFile(null);
    setFileList([]);
    setManagedPreviewUrl(null);
  }, [setManagedPreviewUrl]);

  useEffect(() => {
    return () => {
      if (previewUrlRef.current) {
        URL.revokeObjectURL(previewUrlRef.current);
        previewUrlRef.current = null;
      }
    };
  }, []);

  const loadProfile = useCallback(async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const env = await userApi.me();
      setProfile(env.data);
      form.setFieldsValue({ name: env.data.name });
    } catch (err) {
      setLoadError(err instanceof Error ? err.message : 'Unable to load account profile.');
    } finally {
      setLoading(false);
    }
  }, [form]);

  useEffect(() => {
    void loadProfile();
  }, [loadProfile]);

  const handleSaveProfile = async (values: ProfileFormValues) => {
    if (!profile || savingProfile) return;
    const trimmedName = values.name.trim();
    setSavingProfile(true);
    try {
      let updatedEnv;
      if (selectedFile) {
        const formData = new FormData();
        formData.append('name', trimmedName);
        formData.append('profile_picture', selectedFile);
        updatedEnv = await userApi.update(profile.id, formData);
      } else {
        updatedEnv = await userApi.update(profile.id, { name: trimmedName });
      }

      const updated = updatedEnv.data;
      setProfile(updated);
      form.setFieldsValue({ name: updated.name });
      clearSelectedUpload();
      syncSessionDisplayName(updated.name);
      message.success('Profile updated successfully.');
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to update profile.');
    } finally {
      setSavingProfile(false);
    }
  };

  const handleRotateToken = async () => {
    if (rotatingToken || revokingToken) return;
    setRotatingToken(true);
    try {
      const env = await userApi.rotateToken();
      setRevealedToken(env.data);
      setProfile((prev) => (prev ? { ...prev, has_api_token: true } : prev));
      message.success(
        profile?.has_api_token
          ? 'Personal API token rotated. Save the new token now.'
          : 'Personal API token generated. Save it now.'
      );
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to issue personal API token.');
    } finally {
      setRotatingToken(false);
    }
  };

  const handleRevokeToken = async () => {
    if (!profile?.has_api_token || rotatingToken || revokingToken) return;
    setRevokingToken(true);
    try {
      await userApi.revokeToken();
      setProfile((prev) => (prev ? { ...prev, has_api_token: false } : prev));
      setRevealedToken(null);
      message.success('Personal API token revoked.');
    } catch (err) {
      message.error(err instanceof Error ? err.message : 'Unable to revoke personal API token.');
    } finally {
      setRevokingToken(false);
    }
  };

  const handleCloseTokenModal = () => {
    setRevealedToken(null);
  };

  const canonicalRole = normalizeDisplayRole(profile?.role || profile?.raw_role);
  const statusMeta = statusTagProps(profile?.status);

  const institutionalItems: DescriptionsProps['items'] = [];
  if (profile) {
    if (canonicalRole === 'student' && profile.student_profile) {
      const sp = profile.student_profile;
      institutionalItems.push(
        {
          key: 'student_number',
          label: 'Student number',
          children: (
            <span className="font-mono tabular-nums text-[13px] font-medium text-ink">
              {sp.student_number || '—'}
            </span>
          ),
        },
        {
          key: 'programme_code',
          label: 'Programme',
          children: (
            <span className="font-mono tabular-nums text-[13px] text-ink">
              {sp.programme_code || '—'}
              {sp.programme_name ? (
                <span className="font-sans text-ink-2"> · {sp.programme_name}</span>
              ) : null}
            </span>
          ),
        },
        {
          key: 'intake_code',
          label: 'Intake',
          children: (
            <span className="font-mono tabular-nums text-[13px] text-ink">
              {sp.intake_code || '—'}
            </span>
          ),
        },
        {
          key: 'faculty_code',
          label: 'Faculty',
          children: (
            <span className="font-mono tabular-nums text-[13px] text-ink">
              {sp.faculty_code || '—'}
              {sp.faculty_name ? (
                <span className="font-sans text-ink-2"> · {sp.faculty_name}</span>
              ) : null}
            </span>
          ),
        }
      );
    } else if (canonicalRole === 'tutor' || canonicalRole === 'admin') {
      const staff =
        canonicalRole === 'tutor'
          ? profile.tutor_profile ?? profile.admin_profile
          : profile.admin_profile ?? profile.tutor_profile;
      institutionalItems.push(
        {
          key: 'staff_number',
          label: 'Staff number',
          children: (
            <span className="font-mono tabular-nums text-[13px] font-medium text-ink">
              {staff?.staff_number || '—'}
            </span>
          ),
        },
        {
          key: 'faculty_code',
          label: 'Faculty code',
          children: (
            <span className="font-mono tabular-nums text-[13px] text-ink">
              {staff?.faculty_code || '—'}
            </span>
          ),
        },
        {
          key: 'faculty_name',
          label: 'Faculty name',
          span: { xs: 1, sm: 2 },
          children: (
            <span className="text-[13px] text-ink">{staff?.faculty_name || '—'}</span>
          ),
        }
      );
    } else if (canonicalRole === 'parent') {
      const childrenCount = Array.isArray(profile.linked_children)
        ? profile.linked_children.length
        : 0;
      institutionalItems.push({
        key: 'linked_children',
        label: 'Linked children',
        span: { xs: 1, sm: 2 },
        children: (
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="font-mono tabular-nums text-[13px] font-medium text-ink">
              {childrenCount} {childrenCount === 1 ? 'student' : 'students'}
            </span>
            <Link
              to="/parent/link"
              className="inline-flex items-center gap-1 text-[13px] font-medium text-brand hover:underline"
            >
              <LinkOutlined className="text-[12px]" aria-hidden />
              <span>Manage student links</span>
            </Link>
          </div>
        ),
      });
    }

    institutionalItems.push(
      {
        key: 'last_login_at',
        label: 'Last sign-in',
        children: (
          <span className="font-mono tabular-nums text-[12px] text-ink-2">
            {formatUtcTimestamp(profile.last_login_at)}
          </span>
        ),
      },
      {
        key: 'created_at',
        label: 'Account created',
        children: (
          <span className="font-mono tabular-nums text-[12px] text-ink-2">
            {formatUtcTimestamp(profile.created_at)}
          </span>
        ),
      }
    );
  }

  return (
    <AppLayout heading="My account">
      <Page
        title="My account"
        description="Manage your institutional profile details, avatar, and personal API access token."
        actions={
          <Button
            icon={<ReloadOutlined />}
            onClick={() => void loadProfile()}
            loading={loading}
          >
            Refresh
          </Button>
        }
      >
        {loadError && !loading && (
          <Alert
            type="error"
            showIcon
            title="Unable to load account profile"
            description={loadError}
            action={
              <Button size="small" onClick={() => void loadProfile()}>
                Retry
              </Button>
            }
          />
        )}

        {loading && !profile ? (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div className="lg:col-span-7">
              <Card variant="outlined">
                <Skeleton active avatar={{ size: 64 }} paragraph={{ rows: 6 }} />
              </Card>
            </div>
            <div className="lg:col-span-5">
              <Card variant="outlined">
                <Skeleton active paragraph={{ rows: 5 }} />
              </Card>
            </div>
          </div>
        ) : profile ? (
          <LoadingOverlay spinning={loading} label="Refreshing profile…">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            {/* Left column: Profile & Institutional Identity */}
            <div className="lg:col-span-7">
              <Card
                variant="outlined"
                title={
                  <span className="text-[15px] font-semibold text-ink">
                    Profile &amp; institutional identity
                  </span>
                }
              >
                <div className="flex flex-col sm:flex-row sm:items-center gap-4">
                  <Avatar
                    size={64}
                    src={previewUrl || profile.profile_picture_url || undefined}
                    className="shrink-0"
                    style={{
                      backgroundColor: isDark ? '#111a2c' : '#e6f4ff',
                      color: isDark ? '#4096ff' : '#1677ff',
                      fontWeight: 600,
                      fontSize: 22,
                    }}
                  >
                    {getInitials(profile.name)}
                  </Avatar>

                  <div className="min-w-0 flex-1">
                    <Typography.Title
                      level={4}
                      style={{ margin: 0 }}
                      className="!text-ink !font-semibold break-words"
                    >
                      {profile.name}
                    </Typography.Title>
                    <div className="font-mono text-[12px] text-ink-2 tabular-nums break-all mt-0.5">
                      {profile.email}
                    </div>
                    <div className="flex flex-wrap items-center gap-2 mt-2.5">
                      <Tag variant="outlined" className="!m-0 !text-[12px]">
                        {formatRoleLabel(profile.role || profile.raw_role)}
                      </Tag>
                      <Tag
                        variant="outlined"
                        color={statusMeta.color}
                        className="!m-0 !text-[12px]"
                      >
                        {statusMeta.label}
                      </Tag>
                      {profile.google_linked ? (
                        <Tag
                          variant="outlined"
                          color="blue"
                          icon={<GoogleOutlined />}
                          className="!m-0 !text-[12px]"
                        >
                          Google Linked
                        </Tag>
                      ) : (
                        <Tag variant="outlined" className="!m-0 !text-[12px]">
                          Not linked to Google
                        </Tag>
                      )}
                    </div>
                  </div>
                </div>

                <Divider className="!my-5" />

                <Form<ProfileFormValues>
                  form={form}
                  layout="vertical"
                  initialValues={{ name: profile.name }}
                  onFinish={(vals) => void handleSaveProfile(vals)}
                >
                  <Form.Item
                    name="name"
                    label={<span className="text-[13px] font-medium text-ink">Display name</span>}
                    rules={[
                      { required: true, message: 'Display name is required.' },
                      {
                        validator: (_, value: string) => {
                          const trimmed = (value ?? '').trim();
                          if (trimmed.length < 2) {
                            return Promise.reject(
                              new Error('Display name must be at least 2 characters.')
                            );
                          }
                          if (trimmed.length > 255) {
                            return Promise.reject(
                              new Error('Display name cannot exceed 255 characters.')
                            );
                          }
                          return Promise.resolve();
                        },
                      },
                    ]}
                  >
                    <Input
                      placeholder="Enter your display name"
                      maxLength={255}
                      size="large"
                    />
                  </Form.Item>

                  <Form.Item
                    label={
                      <span className="text-[13px] font-medium text-ink">Profile picture</span>
                    }
                    extra={
                      <span className="text-[12px] text-ink-3">
                        JPG, PNG, WebP, or GIF up to 10 MB. Stored securely via institutional media storage.
                      </span>
                    }
                  >
                    <Upload
                      maxCount={1}
                      accept="image/jpeg,image/png,image/webp,image/gif"
                      listType="picture"
                      fileList={fileList}
                      beforeUpload={(file) => {
                        const mimeOk = file.type
                          ? ALLOWED_IMAGE_TYPES.has(file.type)
                          : ALLOWED_IMAGE_EXT_RE.test(file.name);
                        if (!mimeOk) {
                          message.error('Please select a JPG, PNG, WebP, or GIF image.');
                          return Upload.LIST_IGNORE;
                        }
                        if (file.size > MAX_AVATAR_BYTES) {
                          message.error('Profile picture must be 10 MB or smaller.');
                          return Upload.LIST_IGNORE;
                        }
                        const objectUrl = URL.createObjectURL(file);
                        setManagedPreviewUrl(objectUrl);
                        setSelectedFile(file);
                        setFileList([
                          {
                            uid: file.uid,
                            name: file.name,
                            size: file.size,
                            status: 'done',
                            url: objectUrl,
                          },
                        ]);
                        return false;
                      }}
                      onRemove={() => {
                        clearSelectedUpload();
                      }}
                    >
                      <Button icon={<UploadOutlined />}>
                        {selectedFile ? 'Replace image' : 'Select image'}
                      </Button>
                    </Upload>
                  </Form.Item>

                  <div className="flex flex-wrap items-center gap-2 pt-1">
                    <Button
                      type="primary"
                      htmlType="submit"
                      icon={<SaveOutlined />}
                      loading={savingProfile}
                    >
                      Save changes
                    </Button>
                    {selectedFile && (
                      <Button
                        disabled={savingProfile}
                        onClick={clearSelectedUpload}
                      >
                        Discard photo
                      </Button>
                    )}
                  </div>
                </Form>

                <Divider className="!my-5" />

                <div className="space-y-3">
                  <div className="text-[13px] font-semibold text-ink">
                    Institutional details
                  </div>
                  <Descriptions
                    bordered
                    size="small"
                    column={{ xs: 1, sm: 2 }}
                    items={institutionalItems}
                  />
                </div>
              </Card>
            </div>

            {/* Right column: Personal API Token & Security */}
            <div className="lg:col-span-5">
              <Card
                variant="outlined"
                title={
                  <span className="text-[15px] font-semibold text-ink">
                    Personal API token &amp; security
                  </span>
                }
              >
                <div className="space-y-4">
                  <p className="text-[13px] leading-5 text-ink-2 m-0">
                    Personal API bearer tokens are hashed with SHA-256 on the server and intended
                    for authorized CLI tools or API integration scripts using{' '}
                    <code className="font-mono text-[12px] px-1.5 py-0.5 rounded bg-surface-2 border border-line text-ink">
                      Authorization: Bearer &lt;token&gt;
                    </code>
                    .
                  </p>

                  <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-surface-2 px-3.5 py-2.5">
                    <span className="text-[13px] font-medium text-ink">Token status</span>
                    {profile.has_api_token ? (
                      <Tag
                        color="success"
                        variant="outlined"
                        icon={<CheckCircleOutlined />}
                        className="!m-0 !text-[12px]"
                      >
                        Active token issued
                      </Tag>
                    ) : (
                      <Tag variant="outlined" className="!m-0 !text-[12px]">
                        No personal token
                      </Tag>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-2.5">
                    {profile.has_api_token ? (
                      <Popconfirm
                        title="Rotate personal API token?"
                        description="Your previous token will stop working immediately."
                        okText="Rotate token"
                        cancelText="Cancel"
                        onConfirm={() => void handleRotateToken()}
                      >
                        <Button
                          type="primary"
                          icon={<SyncOutlined />}
                          loading={rotatingToken}
                          disabled={revokingToken}
                        >
                          Rotate Token
                        </Button>
                      </Popconfirm>
                    ) : (
                      <Button
                        type="primary"
                        icon={<KeyOutlined />}
                        loading={rotatingToken}
                        disabled={revokingToken}
                        onClick={() => void handleRotateToken()}
                      >
                        Generate Token
                      </Button>
                    )}

                    <Popconfirm
                      title="Revoke personal API token?"
                      description="Any scripts or CLI integrations using your current token will lose access immediately."
                      okText="Revoke token"
                      okButtonProps={{ danger: true }}
                      cancelText="Keep token"
                      disabled={!profile.has_api_token || rotatingToken || revokingToken}
                      onConfirm={() => void handleRevokeToken()}
                    >
                      <Button
                        danger
                        icon={<DeleteOutlined />}
                        loading={revokingToken}
                        disabled={!profile.has_api_token || rotatingToken}
                      >
                        Revoke Token
                      </Button>
                    </Popconfirm>
                  </div>

                  <Alert
                    type="info"
                    variant="outlined"
                    showIcon
                    icon={<SafetyCertificateOutlined />}
                    title="Audit ledger protection"
                    description="Profile updates, token rotations, and token revocations are automatically anchored to the immutable institutional audit ledger."
                  />
                </div>
              </Card>
            </div>
          </div>
          </LoadingOverlay>
        ) : null}

        <Modal
          open={revealedToken !== null}
          title="Personal API bearer token"
          destroyOnHidden
          mask={{ closable: false }}
          keyboard={false}
          onCancel={handleCloseTokenModal}
          footer={[
            <Button key="done" type="primary" onClick={handleCloseTokenModal}>
              I have saved this token
            </Button>,
          ]}
        >
          {revealedToken && (
            <div className="space-y-4 pt-1">
              <Alert
                type="warning"
                showIcon
                title="Copy your token now"
                description="For your security, this raw bearer token is stored only as a SHA-256 hash and will never be displayed again."
              />

              <div className="rounded-lg border border-line bg-surface-2 p-3.5">
                <div className="text-[12px] font-medium text-ink-2 mb-1.5">
                  Bearer access token
                </div>
                <Typography.Text
                  copyable={{ text: revealedToken.access_token }}
                  code
                  className="font-mono !text-[12px] break-all block"
                >
                  {revealedToken.access_token}
                </Typography.Text>
              </div>

              <Descriptions
                bordered
                size="small"
                column={1}
                items={[
                  {
                    key: 'prefix',
                    label: 'Token prefix',
                    children: (
                      <span className="font-mono tabular-nums text-[12px] text-ink">
                        {revealedToken.token_prefix}
                      </span>
                    ),
                  },
                  {
                    key: 'rotated',
                    label: 'Issued at',
                    children: (
                      <span className="font-mono tabular-nums text-[12px] text-ink-2">
                        {formatUtcTimestamp(revealedToken.rotated_at)}
                      </span>
                    ),
                  },
                  {
                    key: 'audit',
                    label: 'Audit log ID',
                    children: (
                      <span className="font-mono tabular-nums text-[12px] text-ink">
                        #{revealedToken.audit_log_id}
                      </span>
                    ),
                  },
                ]}
              />
            </div>
          )}
        </Modal>
      </Page>
    </AppLayout>
  );
};
