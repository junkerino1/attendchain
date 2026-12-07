import React, { useEffect, useMemo, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Badge } from '../../components/common/Badge';
import { Button } from '../../components/common/Button';
import { EmptyState } from '../../components/common/Primitives';
import { api } from '../../services/api';
import { NotificationItem } from '../../types';
import { useMonitoredStudent } from './ParentDashboard';
import { useToast } from '../../context/ToastContext';

export const ParentAlertsPage: React.FC = () => {
  const { current, overview } = useMonitoredStudent();
  const [inboxAlerts, setInboxAlerts] = useState<NotificationItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [readIds, setReadIds] = useState<Set<string>>(new Set());
  const [loadError, setLoadError] = useState('');
  const { showToast } = useToast();

  useEffect(() => {
    let active = true;
    api.getNotifications('parent').then(items => { if (active) setInboxAlerts(items); })
      .catch(() => { if (active) setLoadError('Unable to load the account inbox.'); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  const notifications = useMemo(() => {
    const merged = new Map<string, NotificationItem>();
    (overview?.recent_alerts ?? []).forEach((item) => merged.set(item.id, item));
    inboxAlerts.forEach((item) => {
      if (item.student_id == null || item.student_id === overview?.student.id) merged.set(item.id, item);
    });
    return Array.from(merged.values()).map(item => readIds.has(item.id) ? { ...item, is_read: true } : item);
  }, [overview, inboxAlerts, readIds]);

  const handleMarkRead = async (notif: NotificationItem) => {
    try {
      await api.markNotificationRead(notif.id);
      setReadIds(prev => new Set(prev).add(notif.id));
      showToast('Marked alert as read.');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to mark alert as read.', 'error');
    }
  };

  return (
    <AppLayout heading="Parent Alerts">
      <Page
        title="Alerts"
        description={`Account alerts and academic updates${current ? ` for ${current.name}` : ''}.`}
      >
        {loadError && notifications.length > 0 && <p role="status">{loadError}</p>}
        <Card padding="p-0">
          {notifications.length === 0 ? (
            <EmptyState
              title={loading ? 'Loading alerts…' : loadError ? 'Alerts unavailable' : 'No alerts'}
              message={loadError || 'Official threshold notices and leave updates will appear here.'}
            />
          ) : (
            <div className="divide-y divide-line">
              {notifications.map((notif) => (
                <div key={notif.id} className="p-5 space-y-1.5">
                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <Badge
                        variant={
                          notif.urgency === 'danger'
                            ? 'danger'
                            : notif.urgency === 'warning'
                            ? 'warning'
                            : 'neutral'
                        }
                        size="sm"
                      >
                        {notif.category}
                      </Badge>
                      {!notif.is_read && (
                        <span className="w-1.5 h-1.5 rounded-full bg-attention" aria-label="Unread" />
                      )}
                    </div>
                    <div className="flex items-center gap-3">
                      <span className="t-caption font-mono text-ink-3 tabular-nums">{notif.timestamp}</span>
                      {!notif.is_read && (
                        <Button variant="secondary" size="sm" onClick={() => handleMarkRead(notif)}>
                          Mark read
                        </Button>
                      )}
                    </div>
                  </div>
                  <div className="t-headline text-ink">{notif.title}</div>
                  <p className="t-body text-ink-2">{notif.message}</p>
                </div>
              ))}
            </div>
          )}
        </Card>
      </Page>
    </AppLayout>
  );
};
