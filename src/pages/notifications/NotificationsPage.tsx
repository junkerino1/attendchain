import React, { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { Alert } from 'antd';
import { CheckOutlined, ReloadOutlined } from '@ant-design/icons';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { LoadingIndicator, LoadingOverlay } from '../../components/common/LoadingIndicator';
import { Code, EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { NotificationItem } from '../../types';
import { useToast } from '../../context/ToastContext';
import { useRole } from '../../context/RoleContext';
import { getInboxCategories, notificationDetailLink } from '../../services/notificationLinks';

export const NotificationsPage: React.FC = () => {
  const { currentRole } = useRole();
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [loadError, setLoadError] = useState('');
  const [filter, setFilter] = useState('all');
  const [scope, setScope] = useState<'mine' | 'all'>('mine');
  const [busyId, setBusyId] = useState<string | null>(null);
  const [markingAll, setMarkingAll] = useState(false);
  const { showToast } = useToast();

  const live = api.isExternalBackendEnabled();
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [revision, setRevision] = useState(0);
  const [existingCategories, setExistingCategories] = useState<string[]>([]);
  const categories = getInboxCategories(currentRole, scope)
    .filter(({ id }) => existingCategories.includes(id) || notifications.some((item) => item.event_type === id));

  useEffect(() => {
    if (!live) return;
    const controller = new AbortController();
    setExistingCategories([]);
    Promise.all(getInboxCategories(currentRole, scope).map(async ({ id }) => {
      try {
        const result = await api.getNotificationPage(1, scope, id, controller.signal, 1);
        return result.items.length ? id : null;
      } catch {
        return null;
      }
    })).then((items) => {
      if (!controller.signal.aborted) setExistingCategories(items.filter((item): item is NonNullable<typeof item> => item !== null));
    });
    return () => controller.abort();
  }, [scope, currentRole, live]);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setLoadError('');
    const request = live
      ? api.getNotificationPage(page, currentRole === 'admin' ? scope : 'mine', filter === 'all' ? undefined : filter, controller.signal)
      : api.getNotifications(filter).then(items => ({ items, lastPage: 1 }));
    request.then(result => {
      if (controller.signal.aborted) return;
      setNotifications(result.items);
      setLastPage(result.lastPage);
    }).catch(() => {
      if (controller.signal.aborted) return;
      setNotifications([]);
      setLoadError('Unable to load notifications. Please try again later.');
    }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [scope, currentRole, filter, page, revision, live]);

  const handleMarkAllRead = async () => {
    setMarkingAll(true);
    try {
      await api.markAllNotificationsRead();
      setRevision(n => n + 1);
      showToast('Marked your inbox notifications as read.');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to mark notifications read.', 'error');
    } finally {
      setMarkingAll(false);
    }
  };

  const handleMarkRead = async (item: NotificationItem) => {
    setBusyId(item.id);
    try {
      await api.markNotificationRead(item.id);
      setRevision(n => n + 1);
      showToast('Marked notification as read.');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to mark notification read.', 'error');
    } finally {
      setBusyId(null);
    }
  };

  const handleRetryEmail = async (item: NotificationItem) => {
    setBusyId(item.id);
    try {
      const updated = await api.retryNotification(item.id);
      setRevision(n => n + 1);
      showToast(
        updated.status === 'sent'
          ? `Resent notification #${item.id} successfully.`
          : `Retry attempted for #${item.id} (status: ${updated.status ?? 'updated'}).`,
        updated.status === 'failed' ? 'error' : 'success'
      );
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Email retry failed.', 'error');
    } finally {
      setBusyId(null);
    }
  };

  return (
    <AppLayout heading="Notifications">
      <Page
        title="Notifications"
        description={scope === 'all' ? 'Delivery status across the notification service.' : 'Updates sent to your account.'}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {currentRole === 'admin' && api.isExternalBackendEnabled() && (
              <div className="segmented-bar">
                <button
                  type="button"
                  onClick={() => { setPage(1); setFilter('all'); setScope('mine'); }}
                  className={`segmented-item ${scope === 'mine' ? 'segmented-item-active' : ''}`}
                >
                  My inbox
                </button>
                <button
                  type="button"
                  onClick={() => { setPage(1); setFilter('all'); setScope('all'); }}
                  className={`segmented-item ${scope === 'all' ? 'segmented-item-active' : ''}`}
                >
                  All deliveries
                </button>
              </div>
            )}
            <Button variant="secondary" size="sm" loading={markingAll} onClick={handleMarkAllRead}>
              {!markingAll && <CheckOutlined aria-hidden />}
              <span>Mark all read</span>
            </Button>
          </div>
        }
      >
        {(categories.length > 1 || filter !== 'all') && <div className="segmented-bar overflow-x-auto max-w-full" role="group" aria-label="Notification categories">
          {[{ id: 'all', label: 'All' }, ...categories].map((item) => (
            <button
              key={item.id}
              aria-pressed={filter === item.id}
              type="button"
              onClick={() => { setPage(1); setFilter(item.id); }}
              className={`segmented-item ${filter === item.id ? 'segmented-item-active' : ''}`}
            >
              {item.label}
            </button>
          ))}
        </div>}

        {loadError && (
          <Alert
            type="error"
            showIcon
            role="alert"
            title="Notifications unavailable"
            description={loadError}
            action={
              <Button variant="outline" size="sm" onClick={() => setRevision((n) => n + 1)}>
                <ReloadOutlined aria-hidden />
                <span>Retry</span>
              </Button>
            }
            className="!rounded-xl"
          />
        )}

        <Card padding="p-0">
          {loading && notifications.length === 0 ? (
            <LoadingIndicator compact label="Loading notifications…" />
          ) : notifications.length === 0 ? (
            <EmptyState
              title={loadError ? 'Notifications unavailable' : 'No notifications in this category'}
              message={loadError || (filter === 'all' ? 'Updates sent to your account will appear here.' : 'Select All to return to your inbox.')}
            />
          ) : (
            <LoadingOverlay spinning={loading} label="Loading notifications…">
            <div className="divide-y divide-line">
              {notifications.map((item) => {
                const isBusy = busyId === item.id;
                return (
                  <div
                    key={item.id}
                    className="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-fill transition-colors"
                  >
                    <div className="space-y-1 min-w-0">
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge
                          variant={
                            item.urgency === 'danger'
                              ? 'danger'
                              : item.urgency === 'warning'
                              ? 'warning'
                              : item.urgency === 'success'
                              ? 'success'
                              : 'neutral'
                          }
                          size="sm"
                        >
                          {item.category}
                        </Badge>
                        {item.status && (
                          <Badge
                            variant={
                              item.status === 'failed'
                                ? 'danger'
                                : item.status === 'sent'
                                ? 'success'
                                : 'warning'
                            }
                            size="sm"
                          >
                            {item.status}
                          </Badge>
                        )}
                        <span className="t-caption font-mono text-ink-3 tabular-nums">{item.timestamp}</span>
                        {item.recipient_email && scope === 'all' && (
                          <Code className="text-[12px] text-ink-3">→ {item.recipient_email}</Code>
                        )}
                        {!item.is_read && (
                          <span className="w-1.5 h-1.5 rounded-full bg-attention" aria-label="Unread" />
                        )}
                      </div>
                      <h2 className="t-headline text-ink">{item.title}</h2>
                      <p className="t-body text-ink-2">{item.message}</p>
                      {item.error_message && (
                        <p className="t-caption text-attention">
                          Email delivery could not be completed.
                        </p>
                      )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                      {currentRole === 'admin' && item.status === 'failed' && item.event_type !== 'low_attendance' && (
                        <Button
                          variant="danger"
                          size="sm"
                          loading={isBusy}
                          onClick={() => handleRetryEmail(item)}
                        >
                          {isBusy ? 'Retrying…' : 'Retry email'}
                        </Button>
                      )}
                      {!item.is_read && scope === 'mine' && (
                        <Button
                          variant="secondary"
                          size="sm"
                          loading={isBusy}
                          onClick={() => handleMarkRead(item)}
                        >
                          Mark read
                        </Button>
                      )}
                      <Link
                        to={notificationDetailLink(item, page, scope, filter === 'all' ? undefined : filter)}
                        aria-label={`Open ${item.title}`}
                        className="t-callout font-medium text-ink hover:underline py-1"
                      >
                        Open →
                      </Link>
                    </div>
                  </div>
                );
              })}
            </div>
            </LoadingOverlay>
          )}
        </Card>
        {live && !loadError && lastPage > 1 && (
          <nav aria-label="Notification pages" className="flex flex-wrap items-center justify-between sm:justify-end gap-3">
            <Button variant="secondary" disabled={loading || page === 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span aria-live="polite" className="t-caption font-mono tabular-nums text-ink-2">Page {page} of {lastPage}</span>
            <Button variant="secondary" disabled={loading || page >= lastPage} onClick={() => setPage(page + 1)}>Next</Button>
          </nav>
        )}
      </Page>
    </AppLayout>
  );
};
