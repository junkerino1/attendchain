import React from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { AdminAttendanceBrowser, adminAttendanceWeeks } from '../../src/components/attendance/AdminAttendanceBrowser';
import { api } from '../../src/services/api';
import type { AttendanceBrowse, Session, Sessions } from '../../src/services/attendance';

vi.mock('../../src/components/common/Card', () => ({ Card: ({ children, title }: React.PropsWithChildren<{ title: string }>) => <section><h2>{title}</h2>{children}</section> }));
vi.mock('../../src/components/common/Button', () => ({ Button: ({ children, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement>) => <button {...props}>{children}</button> }));
vi.mock('../../src/components/common/Field', () => ({
  SelectField: ({ label, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string }) => <label>{label}<select {...props}>{children}</select></label>,
  TextField: ({ label, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { label: string }) => <label>{label}<input {...props} /></label>,
}));
vi.mock('../../src/components/attendance/FacultySessions', () => ({ FacultySessions: ({ detailsOnly }: { detailsOnly: boolean }) => <p>{detailsOnly ? 'Selected session roster' : 'All sessions'}</p> }));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({
  Notice: ({ children, error }: React.PropsWithChildren<{ error?: boolean }>) => <p role={error ? 'alert' : 'status'}>{children}</p>,
  Pager: () => null, Status: ({ value }: { value: string }) => <span>{value}</span>, time: (value: string) => value,
  HistoryDialog: () => null,
}));
const term = { id: 1, code: '2026-10', start_date: '2026-12-01', end_date: '2026-12-31', current_week: 2, is_current: true };
const pagination = { current_page: 1, last_page: 1, total: 1 };
const tutors = [{ id: 7, name: 'Tutor Ong' }];
const page = (items: AttendanceBrowse['items']): AttendanceBrowse => ({ items, tutors, pagination });
const item = (id: number, name: string, code: string) => ({ id, name, code, description: 'View details' });
const session = { session_id: 90, class_id: 9, academic_week: 1, starts_at: '2026-12-06T02:00:00Z', course_code: 'TEST', class_code: 'T1', attendance_status: 'closed', verification_status: 'verified' } as Session;
beforeEach(() => {
  vi.spyOn(api.attendance, 'sessions').mockImplementation(async filters => ({ terms: [term], classes: [], sessions: filters?.class_id ? [session] : [], pagination, server_time: '2026-12-12T02:00:00Z' } as Sessions));
  vi.spyOn(api.attendance, 'browse').mockImplementation(async filters => page(filters.kind === 'students' ? [item(5, 'Lim Jia Wei', 'S5')]
    : filters.kind === 'courses' ? [item(8, 'Programming', 'TEST')] : filters.kind === 'classes' ? [item(9, 'T1', 'TEST')] : [item(7, 'Tutor Ong', 'T7')]));
  vi.spyOn(api.attendance, 'records').mockResolvedValue({ records: [], pagination: { ...pagination, total: 0 } });
});
afterEach(() => { cleanup(); vi.restoreAllMocks(); });
const click = (name: string) => fireEvent.click(screen.getAllByRole('button', { name })[0]);

it('loads students first, courses after selection, and attendance only after selecting a course', async () => {
  render(<MemoryRouter><AdminAttendanceBrowser mode="students" /></MemoryRouter>);
  await screen.findAllByText('Lim Jia Wei');
  expect(api.attendance.records).not.toHaveBeenCalled();
  expect(screen.queryByRole('heading', { name: 'Attendance records' })).toBeNull();
  click('View courses');
  await screen.findAllByText('Programming');
  expect(api.attendance.browse).toHaveBeenCalledWith(expect.objectContaining({ kind: 'courses', student_id: '5' }), expect.any(AbortSignal));
  expect(api.attendance.records).not.toHaveBeenCalled();
  click('View attendance');
  await waitFor(() => expect(api.attendance.records).toHaveBeenCalledWith(expect.objectContaining({ student_id: '5', course_id: '8', direction: 'asc', sort: 'date', date_from: '2026-12-01', date_to: '2026-12-31' }), expect.any(AbortSignal)));
  expect(screen.getByLabelText('Attendance week')).toHaveProperty('value', 'all');
  fireEvent.change(screen.getByLabelText('Attendance week'), { target: { value: '2' } });
  await waitFor(() => expect(api.attendance.records).toHaveBeenLastCalledWith(expect.objectContaining({ date_from: '2026-12-08', date_to: '2026-12-14', student_id: '5', course_id: '8' }), expect.any(AbortSignal)));
  fireEvent.click(screen.getByRole('button', { name: 'Back' }));
  await screen.findAllByText('Programming');
  expect(screen.getByLabelText('Attendance week')).toHaveProperty('value', '2');
});

it('opens classes before sessions and keeps the selected session view separate', async () => {
  render(<MemoryRouter><AdminAttendanceBrowser mode="classes" /></MemoryRouter>);
  await screen.findAllByText('T1');
  expect(api.attendance.sessions).not.toHaveBeenCalledWith(expect.objectContaining({ class_id: '9' }), expect.any(AbortSignal));
  click('View sessions');
  await screen.findAllByText('Week 1');
  expect(api.attendance.sessions).toHaveBeenCalledWith(expect.objectContaining({ class_id: '9', direction: 'asc' }), expect.any(AbortSignal));
  click('View roster');
  expect(await screen.findByText('Selected session roster')).toBeTruthy();
  expect(screen.queryByRole('heading', { name: 'Classes' })).toBeNull();
});

it('lets administrators choose a tutor and narrows classes before loading sessions', async () => {
  render(<MemoryRouter><AdminAttendanceBrowser mode="tutors" /></MemoryRouter>);
  await screen.findByRole('option', { name: 'Tutor Ong' });
  expect(screen.getByRole('heading', { name: 'Tutors' })).toBeTruthy();
  fireEvent.change(screen.getByLabelText('Tutor'), { target: { value: '7' } });
  await screen.findAllByText('T1');
  expect(api.attendance.browse).toHaveBeenCalledWith(expect.objectContaining({ kind: 'classes', tutor_id: '7' }), expect.any(AbortSignal));
  fireEvent.change(screen.getByLabelText('Attendance week'), { target: { value: '3' } });
  await waitFor(() => expect(api.attendance.browse).toHaveBeenCalledWith(expect.objectContaining({ kind: 'classes', tutor_id: '7', academic_week: 3 }), expect.any(AbortSignal)));
});

it('uses numeric academic weeks and clips the final week to the semester end', () => {
  const weeks = adminAttendanceWeeks(term);
  expect(weeks.map(w => w.week)).toEqual([1, 2, 3, 4, 5]);
  expect(weeks[4]).toEqual({ week: 5, from: '2026-12-29', to: '2026-12-31' });
  expect(adminAttendanceWeeks({ ...term, end_date: '2026-12-07' })).toHaveLength(1);
});
