import { useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Button } from '../../components/common/Button';
import { Badge } from '../../components/common/Badge';
import { Card } from '../../components/common/Card';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { EmptyState } from '../../components/common/Primitives';
import { useRole } from '../../context/RoleContext';
import { api } from '../../services/api';
import { notificationCategories } from '../../services/notificationLinks';
import type { LeaveRequest, NotificationItem, ReplacementRequest } from '../../types';

type Detail = { item: NotificationItem; leave?: LeaveRequest; replacement?: ReplacementRequest; relatedUnavailable?: boolean };

async function findNotice(id: string, page: number, scope: 'mine' | 'all', event: string | undefined, signal: AbortSignal) {
  if (!api.isExternalBackendEnabled()) return (await api.getNotifications()).find((item) => item.id === id);
  if (!/^\d+$/.test(id)) return undefined;
  const result = await api.getNotificationPage(page, scope, event, signal);
  const item = result.items.find((entry) => entry.id === id);
  if (item) return item;
  if (page < result.lastPage) {
    const next = await api.getNotificationPage(page + 1, scope, event, signal);
    return next.items.find((entry) => entry.id === id);
  }
  return undefined;
}

export function NotificationDetailPage() {
  const { notificationId = '' } = useParams();
  const [params] = useSearchParams();
  const { currentRole: role } = useRole();
  const scope = role === 'admin' && params.get('scope') === 'all' ? 'all' : 'mine';
  const page = Math.max(1, Math.min(Number(params.get('page')) || 1, 10000));
  const event = notificationCategories.find(({ id }) => id === params.get('event'))?.id;
  const key = `${role}:${scope}:${page}:${event}:${notificationId}`;
  const [state, setState] = useState<{ key: string; detail?: Detail; error?: string }>();

  useEffect(() => {
    const controller = new AbortController();
    const load = async () => {
      const item = await findNotice(notificationId, page, scope, event, controller.signal);
      if (controller.signal.aborted) return;
      if (!item) { setState({ key, error: 'This notification is no longer available in this inbox.' }); return; }
      const detail: Detail = { item };
      try {
        if (item.leave_request_id && role !== 'tutor') {
          detail.leave = await api.getNotificationLeave(item.leave_request_id, controller.signal);
        } else if (item.class_replacement_request_id) {
          detail.replacement = await api.getNotificationReplacement(item.class_replacement_request_id, controller.signal);
        }
      } catch {
        detail.relatedUnavailable = true;
      }
      if (!controller.signal.aborted) setState({ key, detail });
    };
    load().catch(() => {
      if (!controller.signal.aborted) setState({ key, error: 'Unable to load this notification.' });
    });
    return () => controller.abort();
  }, [event, key, notificationId, page, role, scope]);

  const current = state?.key === key ? state : undefined;
  const detail = current?.detail;
  const relatedLink = detail?.item.event_type === 'replacement_decision' && role === 'student'
    ? { href: '/student/timetable', label: 'View my timetable' }
    : detail?.item.link && detail.item.link !== '#' && detail.item.link !== '/notifications'
      ? { href: detail.item.link, label: detail.item.event_type === 'login_alert' ? 'View account' : detail.item.event_type === 'enrollment' ? 'View timetable' : 'View attendance' }
      : undefined;

  return <AppLayout heading="Notification">
    <Page title={detail?.item.category ?? 'Notification'}
      actions={<Button href="/notifications" variant="secondary">Back to notifications</Button>}>
      {!current ? <Card><LoadingIndicator compact label="Loading notification…" /></Card>
        : !detail ? <Card><EmptyState title="Notification unavailable" message={current.error} /></Card>
        : <>
          <Card title={detail.item.title} subtitle={detail.item.timestamp} actions={detail.item.status &&
            <Badge variant={detail.item.status === 'failed' ? 'danger' : 'neutral'}>{detail.item.status}</Badge>}>
            <p className="t-body text-ink whitespace-pre-wrap m-0">{detail.item.message}</p>
          </Card>
          {detail.leave && <Card title="Leave application" subtitle={detail.leave.reference_code ?? detail.leave.id}>
            <dl className="grid gap-4 sm:grid-cols-3">
              <div><dt className="t-caption text-ink-2">Student</dt><dd className="t-body">{detail.leave.student_name}</dd></div>
              <div><dt className="t-caption text-ink-2">Dates</dt><dd className="t-body font-mono">{detail.leave.start_date} – {detail.leave.end_date}</dd></div>
              <div><dt className="t-caption text-ink-2">Decision</dt><dd className="t-body">{detail.leave.status}</dd></div>
            </dl>
          </Card>}
          {detail.replacement && <Card title="Replacement request" subtitle={detail.replacement.reference_code ?? detail.replacement.id}>
            <dl className="grid gap-4 sm:grid-cols-3">
              <div><dt className="t-caption text-ink-2">Class</dt><dd className="t-body font-mono">{detail.replacement.course_code} {detail.replacement.class_group}</dd></div>
              <div><dt className="t-caption text-ink-2">{detail.replacement.status === 'Approved' ? 'Replacement time' : 'Proposed time'}</dt>
                <dd className="t-body font-mono">{detail.replacement.proposed_date} · {detail.replacement.proposed_time_block}</dd></div>
              <div><dt className="t-caption text-ink-2">Venue and decision</dt><dd className="t-body">{detail.replacement.venue} · {detail.replacement.status}</dd></div>
            </dl>
          </Card>}
          {detail.relatedUnavailable && <p className="t-callout text-ink-2" role="status">The linked request could not be loaded. Its notification is displayed above.</p>}
          {relatedLink && <div><Button variant="secondary" href={relatedLink.href}>{relatedLink.label}</Button></div>}
        </>}
    </Page>
  </AppLayout>;
}
