import type { NotificationItem, UserRole } from '../types';

export const notificationCategories = [
  { id: 'low_attendance', label: 'Attendance warnings' },
  { id: 'enrollment', label: 'Enrolment' },
  { id: 'leave_decision', label: 'Leave decisions' },
  { id: 'replacement_decision', label: 'Replacements' },
  { id: 'login_alert', label: 'Sign-in' },
] as const;
type Category = typeof notificationCategories[number]['id'];

const inboxCategories: Record<UserRole, Category[]> = {
  admin: ['login_alert'],
  tutor: ['leave_decision', 'replacement_decision', 'login_alert'],
  student: ['low_attendance', 'enrollment', 'leave_decision', 'replacement_decision', 'login_alert'],
  parent: ['low_attendance', 'enrollment', 'leave_decision', 'login_alert'],
};

export function getInboxCategories(role: UserRole, scope: 'mine' | 'all') {
  return notificationCategories.filter(({ id }) => (role === 'admin' && scope === 'all') || inboxCategories[role].includes(id));
}

export function notificationDetailLink(item: NotificationItem, page = 1, scope = 'mine', event?: string) {
  const query = new URLSearchParams();
  if (page > 1) query.set('page', String(page));
  if (scope === 'all') query.set('scope', scope);
  if (event) query.set('event', event);
  const suffix = query.toString();
  return `/notifications/${encodeURIComponent(item.id)}${suffix ? `?${suffix}` : ''}`;
}
