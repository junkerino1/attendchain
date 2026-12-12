import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Badge as AntBadge, Button as AntButton, Drawer, Empty } from 'antd';
import { RightOutlined } from '@ant-design/icons';
import { api } from '../../services/api';
import { notificationDetailLink } from '../../services/notificationLinks';
import { NotificationItem } from '../../types';
import { useToast } from '../../context/ToastContext';
import { useTheme } from '../../context/ThemeContext';
import { Badge } from '../common/Badge';

interface NotificationDrawerProps {
  isOpen: boolean;
  onClose: () => void;
}

export const NotificationDrawer: React.FC<NotificationDrawerProps> = ({ isOpen, onClose }) => {
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [loadError, setLoadError] = useState('');
  const { showToast } = useToast();
  const { isDark } = useTheme();

  const loadNotifications = async () => {
    try {
      const list = await api.getNotifications();
      setNotifications(list);
      setLoadError('');
    } catch {
      setNotifications([]);
      setLoadError('Unable to load notifications. Please try again later.');
    }
  };

  useEffect(() => {
    if (isOpen) {
      loadNotifications();
    }
  }, [isOpen]);

  const handleMarkAllRead = async () => {
    try {
      await api.markAllNotificationsRead();
      await loadNotifications();
      showToast('Marked all notifications as read.');
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to mark notifications read.', 'error');
    }
  };

  const handleMarkOneRead = async (notif: NotificationItem) => {
    try {
      await api.markNotificationRead(notif.id);
      setNotifications((prev) => prev.map((n) => (n.id === notif.id ? { ...n, is_read: true } : n)));
    } catch (err) {
      showToast(err instanceof Error ? err.message : 'Unable to mark notification read.', 'error');
    }
  };

  const hasUnread = notifications.some((n) => !n.is_read);

  return (
    <Drawer
      open={isOpen}
      onClose={onClose}
      placement="right"
      size={420}
      destroyOnHidden
      styles={{
        wrapper: { maxWidth: '100vw' },
        header: { padding: '16px 20px' },
        body: { padding: 0, display: 'flex', flexDirection: 'column' },
        footer: { padding: '12px 20px' },
      }}
      title={
        <div>
          <div className="text-[15px] font-semibold text-ink">Notifications</div>
          <div className="text-[12px] font-normal text-ink-2 mt-0.5">
            Recent account updates
          </div>
        </div>
      }
      footer={
        <div className="flex items-center justify-between gap-3">
          <AntButton type="text" onClick={handleMarkAllRead} disabled={!hasUnread}>
            Mark all read
          </AntButton>
          <Link
            to="/notifications"
            onClick={onClose}
            className="inline-flex items-center gap-1.5 text-[14px] font-medium text-[var(--brand)] hover:underline px-2 min-h-9"
          >
            <span>Open inbox</span>
            <RightOutlined className="text-[12px]" aria-hidden />
          </Link>
        </div>
      }
    >
      {notifications.length === 0 ? (
        <div className="flex-1 flex items-center justify-center p-8">
          <Empty
            image={Empty.PRESENTED_IMAGE_SIMPLE}
            description={loadError || 'No notifications yet.'}
          />
        </div>
      ) : (
        <div className="flex-1 overflow-y-auto divide-y divide-line">
          {notifications.map((notif) => (
            <div key={notif.id} className="px-5 py-4 space-y-1.5 hover:bg-surface-2 transition-colors">
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2 min-w-0">
                  <Badge
                    variant={
                      notif.urgency === 'danger'
                        ? 'danger'
                        : notif.urgency === 'warning'
                        ? 'warning'
                        : notif.urgency === 'success'
                        ? 'success'
                        : 'neutral'
                    }
                    size="sm"
                  >
                    {notif.category}
                  </Badge>
                  {!notif.is_read && (
                    <AntBadge
                      color={isDark ? '#ff6b7e' : '#c41230'}
                      aria-label="Unread"
                    />
                  )}
                </div>
                <span className="t-caption font-mono text-ink-3 tabular-nums shrink-0">
                  {notif.timestamp}
                </span>
              </div>
              <div className="t-body font-medium text-ink">{notif.title}</div>
              <p className="t-callout text-ink-2">{notif.message}</p>
              <Link to={notificationDetailLink(notif)} onClick={onClose}
                aria-label={`Open ${notif.title}`} className="t-callout font-medium text-ink hover:underline mr-4">
                Open
              </Link>
              {!notif.is_read && (
                <AntButton
                  type="link"
                  size="small"
                  onClick={() => handleMarkOneRead(notif)}
                  className="!px-0 !h-auto !text-[12px]"
                >
                  Mark read
                </AntButton>
              )}
            </div>
          ))}
        </div>
      )}
    </Drawer>
  );
};
