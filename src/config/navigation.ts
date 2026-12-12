/**
 * Single source of truth for navigation.
 *
 * The sidebar shows the top level of each role's map. When a section has `children`,
 * the page renders them as a sub-navigation bar (see `components/layout/Page.tsx`),
 * so the hierarchy never goes deeper than two levels (HIG sidebars.md).
 */
import type { LucideIcon } from 'lucide-react';
import {
  BookOpen,
  CalendarDays,
  ChartLine,
  ClipboardCheck,
  Compass,
  FileText,
  GraduationCap,
  LibraryBig,
  MapPin,
  House,
  Inbox,
  Link2,
  MessageSquare,
  QrCode,
  Repeat,
  ScanLine,
  Settings,
  ShieldCheck,
  TriangleAlert,
  UserCog,
  Users,
} from 'lucide-react';
import type { UserRole } from '../types';

export interface NavChild {
  label: string;
  to: string;
}

export interface NavItem {
  label: string;
  to: string;
  icon: LucideIcon;
  /** Extra path prefixes that should light this item up (e.g. create forms). */
  match?: string[];
  children?: NavChild[];
  badgeKey?: 'approvals' | 'risk' | 'unread';
}

export interface NavSection {
  title?: string;
  items: NavItem[];
}

export const NAVIGATION: Record<UserRole, NavSection[]> = {
  admin: [
    {
      items: [
        { label: 'Overview', to: '/admin', icon: House },
        { label: 'At risk', to: '/admin/risk', icon: TriangleAlert, badgeKey: 'risk' },
        {
          label: 'Approvals',
          to: '/admin/approvals',
          icon: ClipboardCheck,
          badgeKey: 'approvals',
          children: [
            { label: 'Leave', to: '/admin/approvals' },
            { label: 'Replacement classes', to: '/admin/approvals/replacements' },
          ],
        },
      ],
    },
    {
      title: 'Academic',
      items: [
        { label: 'Programme', to: '/admin/programmes', icon: LibraryBig },
        { label: 'Courses', to: '/admin/courses', icon: BookOpen },
        { label: 'Tutor', to: '/admin/tutors', icon: GraduationCap },
        { label: 'Venues', to: '/admin/venues', icon: MapPin },
        { label: 'Timetable', to: '/admin/timetable', icon: CalendarDays },
        {
          label: 'Attendance',
          to: '/admin/attendance',
          icon: Users,
          children: [
            { label: 'Students', to: '/admin/attendance' },
            { label: 'Classes', to: '/admin/attendance/classes' },
            { label: 'Tutors', to: '/admin/attendance/tutors' },
          ],
        },
      ],
    },
    {
      title: 'Records',
      items: [
        {
          label: 'Analytics',
          to: '/analytics',
          icon: ChartLine,
          children: [
            { label: 'Trend', to: '/analytics' },
            { label: 'Courses', to: '/analytics/departments' },
            { label: 'Classes', to: '/analytics/time-bands' },
            { label: 'Watchlist', to: '/analytics/watchlist' },
          ],
        },
        {
          label: 'Activity log',
          to: '/admin/ledger',
          icon: ShieldCheck,
          children: [
            { label: 'Log ledger', to: '/admin/ledger' },
            { label: 'AI forensics', to: '/admin/ledger/ai' },
          ],
        },
        {
          label: 'Users',
          to: '/admin/users',
          icon: UserCog,
          children: [
            { label: 'Directory', to: '/admin/users' },
            { label: 'Parent links', to: '/admin/users/parent-links' },
          ],
        },
      ],
    },
  ],

  tutor: [
    {
      items: [
        { label: 'Overview', to: '/tutor', icon: House },
        {
          label: 'Class session',
          to: '/tutor/session',
          icon: QrCode,
          children: [
            { label: 'Check-in code', to: '/tutor/session' },
            { label: 'Roster', to: '/tutor/session/roster' },
          ],
        },
        { label: 'Timetable', to: '/tutor/timetable', icon: CalendarDays },
        { label: 'Replacements', to: '/tutor/replacements', icon: Repeat },
        { label: 'Preferences', to: '/tutor/preferences', icon: Settings },
        { label: 'Student messages', to: '/tutor/messages', icon: MessageSquare },
        {
          label: 'Analytics',
          to: '/tutor/analytics',
          icon: ChartLine,
          children: [
            { label: 'Trend', to: '/tutor/analytics' },
            { label: 'Classes', to: '/tutor/analytics/classes' },
            { label: 'Students at risk', to: '/tutor/analytics/at-risk' },
          ],
        },
      ],
    },
  ],

  student: [
    {
      items: [
        { label: 'Overview', to: '/student', icon: House },
        { label: 'Check in', to: '/student/check-in', icon: ScanLine },
        {
          label: 'Attendance',
          to: '/student/attendance',
          icon: ClipboardCheck,
          // M2 Overview/History tabs are query-aware inside StudentAttendancePage.
        },
        { label: 'Timetable', to: '/student/timetable', icon: CalendarDays },
        { label: 'Contact tutor', to: '/student/contact', icon: MessageSquare },
        { label: 'Leave', to: '/student/leave', icon: FileText },
        {
          label: 'Parent access',
          to: '/student/parent',
          icon: Link2,
          children: [
            { label: 'Status', to: '/student/parent' },
            { label: 'Invite', to: '/student/parent/invite' },
          ],
        },
      ],
    },
  ],

  parent: [
    {
      items: [
        { label: 'Overview', to: '/parent', icon: House },
        { label: 'Attendance', to: '/parent/attendance', icon: ClipboardCheck },
        { label: 'Timetable', to: '/parent/timetable', icon: CalendarDays },
        { label: 'Alerts', to: '/parent/alerts', icon: Inbox },
        { label: 'Link student', to: '/parent/link', icon: Link2 },
      ],
    },
  ],
};

for (const sections of Object.values(NAVIGATION)) {
  sections.push({ items: [{ label: 'Actions', to: '/services', icon: Compass }] });
}

export const ROLE_HOME: Record<UserRole, string> = {
  admin: '/admin',
  tutor: '/tutor',
  student: '/student',
  parent: '/parent',
};

export const ROLE_LABEL: Record<UserRole, string> = {
  admin: 'Faculty admin',
  tutor: 'Tutor',
  student: 'Student',
  parent: 'Parent',
};

const ROOT_PATHS = new Set(Object.values(ROLE_HOME));

/** True when `pathname` belongs to `item` (exact for role roots, prefix otherwise). */
export const isItemActive = (item: NavItem, pathname: string): boolean => {
  const prefixes = [item.to, ...(item.match ?? [])];
  return prefixes.some((p) =>
    ROOT_PATHS.has(p) ? pathname === p : pathname === p || pathname.startsWith(`${p}/`)
  );
};

/** Finds the nav item that owns the current path, across every role. */
export const findActiveItem = (pathname: string): NavItem | undefined => {
  let best: NavItem | undefined;
  for (const sections of Object.values(NAVIGATION)) {
    for (const section of sections) {
      for (const item of section.items) {
        if (isItemActive(item, pathname) && (!best || item.to.length > best.to.length)) {
          best = item;
        }
      }
    }
  }
  return best;
};

/** Role-specific pages follow the authenticated account; shared routes remain available. */
export const canAccessPath = (pathname: string, role: UserRole): boolean => {
  const root = `/${pathname.split('/')[1]}`;
  if (root === '/analytics') return role === 'admin' || role === 'tutor';
  return !ROOT_PATHS.has(root) || root === ROLE_HOME[role];
};
