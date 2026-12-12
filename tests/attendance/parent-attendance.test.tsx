import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { ParentAttendanceDetails, ParentAttendanceOutcome } from '../../src/pages/parent/ParentAttendancePage';
import type { ParentStudentOverview } from '../../src/types';

vi.mock('../../src/pages/parent/ParentDashboard', () => ({ useMonitoredStudent: () => ({}) }));
vi.mock('../../src/components/common/Card', () => ({ Card: ({ children, title, actions }: React.PropsWithChildren<{ title?: string; actions?: React.ReactNode }>) => <section><h2>{title}</h2>{actions}{children}</section> }));
vi.mock('../../src/components/common/Badge', () => ({ Badge: ({ children, variant }: React.PropsWithChildren<{ variant: string }>) => <span data-variant={variant}>{children}</span> }));
vi.mock('../../src/components/common/Field', () => ({ SelectField: ({ label, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string }) => <label>{label}<select {...props}>{children}</select></label> }));
vi.mock('../../src/components/common/Primitives', () => ({ Code: ({ children }: React.PropsWithChildren) => <code>{children}</code>, EmptyState: ({ title, message }: { title: string; message: string }) => <p>{title}: {message}</p> }));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({ Notice: ({ children }: React.PropsWithChildren) => <p>{children}</p>, time: (value: string) => value }));
const course = { course_offering_id: 1, offering_code: 'TEST-1', course_code: 'TEST', course_name: 'Programming', academic_term_id: 1, academic_term_code: '2026-10', total_sessions: 2,
  present_count: 1, late_count: 0, absent_count: 1, excused_count: 1, attendance_percentage: 50 };
const session = { session_id: 1, course_code: 'TEST', course_name: 'Programming', class_code: 'T1', class_type: 'tutorial', venue_code: 'A1', session_date: '2026-12-08',
  starts_at: '2026-12-08T02:00:00Z', ends_at: '2026-12-08T04:00:00Z', status: 'completed', attendance_status: 'excused' };
const overview = { student: { id: 1 }, policy: { min_attendance_percentage: 80 }, attendance_status: 'available', overall_attendance_percentage: 50,
  course_attendance: [course], recent_sessions: [session, { ...session, session_id: 2, attendance_status: 'present' }] } as ParentStudentOverview;
afterEach(cleanup);

it('shows a separate E column, excused count, and neutral E outcome in parent attendance', () => {
  render(<ParentAttendanceDetails overview={overview} />);
  const table = screen.getByRole('table', { name: 'Attendance by subject, including excused leave' });
  expect(within(table).getByRole('columnheader', { name: 'Excused' }).textContent).toBe('E');
  expect(within(table).getByRole('cell', { name: 'Excused: 1' })).toBeTruthy();
  expect(within(table).getByText('50%')).toBeTruthy();
  expect(screen.getAllByText('E · Excused').filter(node => node.tagName === 'SPAN').every(node => node.getAttribute('data-variant') === 'neutral')).toBe(true);
  expect(screen.getByText('E = Excused. Approved leave is excluded from the attendance rate.')).toBeTruthy();
});

it('can filter recent attendance to excused without changing official course totals', () => {
  render(<ParentAttendanceDetails overview={overview} />);
  fireEvent.change(screen.getByLabelText('Attendance outcome'), { target: { value: 'excused' } });
  const history = screen.getByRole('table', { name: 'Recent student attendance records' });
  expect(within(history).getByText('E · Excused')).toBeTruthy();
  expect(within(history).queryByText('P · Present')).toBeNull();
  expect(within(screen.getByRole('table', { name: 'Attendance by subject, including excused leave' })).getByText('50%')).toBeTruthy();
});

it('keeps excused-only subjects visible without displaying zero percent or a penalty', () => {
  render(<ParentAttendanceDetails overview={{ ...overview, overall_attendance_percentage: null,
    course_attendance: [{ ...course, present_count: 0, absent_count: 0, total_sessions: 0, attendance_percentage: null }] }} />);
  expect(screen.getAllByText('No applicable data').length).toBeGreaterThan(0);
  expect(screen.queryByText('0%')).toBeNull();
  expect(screen.getByRole('cell', { name: 'Excused: 1' })).toBeTruthy();
});

it('offers clear empty feedback when no excused record matches the selection', () => {
  render(<ParentAttendanceDetails overview={{ ...overview, recent_sessions: [{ ...session, attendance_status: 'present' }] }} />);
  fireEvent.change(screen.getByLabelText('Attendance outcome'), { target: { value: 'excused' } });
  expect(screen.getByText(/No excused attendance appears in the recent records/)).toBeTruthy();
});

it('does not style unknown or excused attendance as absent', () => {
  render(<><ParentAttendanceOutcome value="excused" /><ParentAttendanceOutcome value="unresolved" /></>);
  expect(screen.getByText('E · Excused').getAttribute('data-variant')).toBe('neutral');
  expect(screen.getByText('Pending').getAttribute('data-variant')).toBe('neutral');
});

it('filters subject totals and recent records together', () => {
  const other = { ...course, course_offering_id: 2, course_code: 'OTHER', course_name: 'Database Systems', present_count: 2, absent_count: 0, excused_count: 0, attendance_percentage: 100 };
  render(<ParentAttendanceDetails overview={{ ...overview, overall_attendance_percentage: 75, course_attendance: [course, other],
    recent_sessions: [...overview.recent_sessions, { ...session, session_id: 3, course_code: 'OTHER', course_name: 'Database Systems', attendance_status: 'present' }] }} />);
  fireEvent.change(screen.getByLabelText('Subject'), { target: { value: 'TEST' } });
  const subjectTable = screen.getByRole('table', { name: 'Attendance by subject, including excused leave' });
  const recordTable = screen.getByRole('table', { name: 'Recent student attendance records' });
  expect(within(subjectTable).queryByText('Database Systems')).toBeNull();
  expect(within(recordTable).queryByText('OTHER')).toBeNull();
  expect(within(subjectTable).getByText('50%')).toBeTruthy();
  expect(within(subjectTable).getByRole('cell', { name: 'Excused: 1' })).toBeTruthy();
});