import { WeeklyAttendanceChart, weeklyAttendanceSeries } from '../../src/components/attendance/WeeklyAttendanceChart';
import { StudentAttendanceOverview } from '../../src/components/attendance/StudentAttendanceOverview';
import { StudentAttendancePage } from '../../src/pages/student/StudentAttendancePage';
import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { StudentAttendanceHistory } from '../../src/components/attendance/StudentAttendanceHistory';
import { api } from '../../src/services/api';
import type { StudentOverview } from '../../src/services/attendance';
import { formatTermCode } from '../../src/config/academic';

vi.mock('../../src/components/common/Card', () => ({ Card: ({ children }: React.PropsWithChildren) => <section>{children}</section> }));
vi.mock('../../src/components/common/Button', () => ({ Button: ({ children, onClick, disabled }: React.PropsWithChildren<{ onClick?: () => void; disabled?: boolean }>) => <button onClick={onClick} disabled={disabled}>{children}</button> }));
vi.mock('../../src/components/common/Field', () => ({
  SelectField: ({ label, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string }) => <label>{label}<select {...props}>{children}</select></label>,
  TextField: ({ label, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { label: string }) => <label>{label}<input {...props} /></label>,
}));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({
  Notice: ({ children, error }: React.PropsWithChildren<{ error?: boolean }>) => <p role={error ? 'alert' : 'status'}>{children}</p>,
  Pager: ({ onPage }: { onPage: (page: number) => void }) => <button onClick={() => onPage(2)}>Next page</button>,
  Status: () => null, time: (value: string) => value, label: (value: string) => value,
}));
const metrics = { present: 0, late: 0, absent: 0, excused: 0, total_sessions: 0, attendance_percentage: null, punctuality_percentage: null, threshold: 80, meets_requirement: null };
const overview: StudentOverview = { overall: metrics, subjects: [], pending_sessions: 0, selected_term_id: 1, server_time: '2026-12-12T14:00:00Z',
  terms: [{ id: 1, code: '2026-10', start_date: '2026-12-01', end_date: '2026-12-21', current_week: 2, is_current: true }],
  weekly: [
    { ...metrics, week: 1, from: '2026-12-01', to: '2026-12-07' },
    { ...metrics, week: 2, from: '2026-12-08', to: '2026-12-14' },
    { ...metrics, week: 3, from: '2026-12-15', to: '2026-12-21' },
  ],
};
const empty = { records: [], pagination: { current_page: 1, last_page: 2, total: 0 } };
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

it('defaults to the current academic week and applies its server-provided dates', async () => {
  const mine = vi.spyOn(api.attendance, 'mine').mockResolvedValue(empty);
  render(<MemoryRouter><StudentAttendanceHistory term={1} overview={overview} /></MemoryRouter>);
  expect(screen.getByLabelText('History week')).toHaveProperty('value', '2');
  await waitFor(() => expect(mine).toHaveBeenCalledWith(expect.objectContaining({ academic_term_id: 1, date_from: '2026-12-08', date_to: '2026-12-14' }), expect.any(AbortSignal)));
  expect(screen.queryByLabelText('From date')).toBeNull();
  expect(await screen.findByText('No attendance records match Week 2 and these filters.')).toBeTruthy();
});

it('resets pagination and changes date bounds when selecting another week', async () => {
  const mine = vi.spyOn(api.attendance, 'mine').mockResolvedValue(empty);
  render(<MemoryRouter><StudentAttendanceHistory term={1} overview={overview} /></MemoryRouter>);
  await waitFor(() => expect(mine).toHaveBeenCalled());
  fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
  await waitFor(() => expect(mine).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }), expect.any(AbortSignal)));
  fireEvent.change(screen.getByLabelText('History week'), { target: { value: '1' } });
  await waitFor(() => expect(mine).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, date_from: '2026-12-01', date_to: '2026-12-07' }), expect.any(AbortSignal)));
});

it('shows all weeks without date bounds, and offers optional date controls', async () => {
  const mine = vi.spyOn(api.attendance, 'mine').mockResolvedValue(empty);
  render(<MemoryRouter><StudentAttendanceHistory term={1} overview={overview} /></MemoryRouter>);
  fireEvent.change(screen.getByLabelText('History week'), { target: { value: 'all' } });
  await waitFor(() => expect(mine).toHaveBeenLastCalledWith(expect.objectContaining({ academic_term_id: 1, date_from: '', date_to: '' }), expect.any(AbortSignal)));
  expect(screen.getByLabelText('From date')).toBeTruthy();
  expect(screen.getByLabelText('To date')).toBeTruthy();
});

it('waits for term context instead of first loading every week', async () => {
  const mine = vi.spyOn(api.attendance, 'mine').mockResolvedValue(empty);
  const view = render(<MemoryRouter><StudentAttendanceHistory term={1} overview={null} /></MemoryRouter>);
  await new Promise(resolve => setTimeout(resolve, 300));
  expect(mine).not.toHaveBeenCalled();
  view.rerender(<MemoryRouter><StudentAttendanceHistory term={1} overview={overview} /></MemoryRouter>);
  await waitFor(() => expect(mine).toHaveBeenCalledWith(expect.objectContaining({ date_from: '2026-12-08', date_to: '2026-12-14' }), expect.any(AbortSignal)));
});

it('removes dashes only from the displayed term label', () => {
  const storedCode = '2026-10';
  expect(formatTermCode(storedCode)).toBe('202610');
  expect(storedCode).toBe('2026-10');
  expect(formatTermCode('202701')).toBe('202701');
});

vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: React.PropsWithChildren) => <div>{children}</div> }));
vi.mock('../../src/components/common/Badge', () => ({ Badge: ({ children }: React.PropsWithChildren) => <span>{children}</span> }));
vi.mock('../../src/components/attendance/AttendancePercentage', () => ({ AttendancePercentage: ({ value }: { value: number | null }) => <span>{value}%</span> }));
it('keeps subject semester totals while also displaying the weekly attendance trend', () => {
  const onSubject = vi.fn();
  const semesterData: StudentOverview = { ...overview,
    overall: { ...metrics, attendance_percentage: 1 },
    weekly: [{ ...metrics, week: 2, from: '2026-12-08', to: '2026-12-14', attendance_percentage: 0 }],
    subjects: [{ ...metrics, course_id: 7, course_code: 'BMCS1001', course_name: 'Programming', present: 7, absent: 2, total_sessions: 9, attendance_percentage: 77, meets_requirement: false }],
  };
  render(<StudentAttendanceOverview data={semesterData} onSubject={onSubject} />);
  expect(screen.getByText('Overall attendance for semester 202610.')).toBeTruthy();
  expect(screen.getByText('77%')).toBeTruthy();
  expect(screen.queryByText('1%')).toBeNull();
  expect(screen.getByRole('region', { name: 'Weekly attendance trend' })).toBeTruthy();
  expect(screen.queryByLabelText('History week')).toBeNull();
  expect(screen.getByText('Requirement 80% - 9 applicable sessions this semester')).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'View Details for BMCS1001' }));
  expect(onSubject).toHaveBeenCalledWith(7);
});

it('shows a compact semester code without a week label in the My Attendance term selector', async () => {
  vi.spyOn(api.attendance, 'overview').mockResolvedValue(overview);
  render(<MemoryRouter><StudentAttendancePage /></MemoryRouter>);
  expect(await screen.findByRole('option', { name: '202610' })).toBeTruthy();
  expect(screen.queryByRole('option', { name: /Week/ })).toBeNull();
});

it('orders academic weeks and distinguishes real zero attendance, missing data, and future weeks', () => {
  const data: StudentOverview = { ...overview, weekly: [
    { ...metrics, week: 3, from: '2026-12-15', to: '2026-12-21', total_sessions: 2, attendance_percentage: 100 },
    { ...metrics, week: 1, from: '2026-12-01', to: '2026-12-07', total_sessions: 2, attendance_percentage: 0 },
    { ...metrics, week: 2, from: '2026-12-08', to: '2026-12-14' },
  ] };
  const weeks = weeklyAttendanceSeries(data);
  expect(weeks.map(week => [week.week, week.percentage, week.status])).toEqual([
    [1, 0, 'Reportable'], [2, null, 'No verified data'], [3, null, 'Upcoming'],
  ]);
  expect(data.weekly[0].week).toBe(3);
});

it('renders the requirement line, current week, and accessible weekly values', () => {
  render(<WeeklyAttendanceChart data={overview} />);
  expect(screen.getByRole('img', { name: /Requirement 80%/ })).toBeTruthy();
  expect(screen.getByText('Now')).toBeTruthy();
  expect(screen.getByRole('table', { name: 'Weekly attendance values for the selected semester' })).toBeTruthy();
  expect(screen.getByRole('rowheader', { name: 'Week 2 (current)' })).toBeTruthy();
  expect(screen.getByText('Upcoming')).toBeTruthy();
  expect(screen.getByText(/Dashed line: 80% requirement/)).toBeTruthy();
});

it('shows a useful empty state when the semester has no academic weeks', () => {
  render(<WeeklyAttendanceChart data={{ ...overview, weekly: [] }} />);
  expect(screen.getByText('No academic weeks are available for this semester.')).toBeTruthy();
  expect(screen.queryByRole('img')).toBeNull();
});

it('adapts the chart to a short semester and labels its actual week dates', () => {
  render(<WeeklyAttendanceChart data={overview} />);
  expect(screen.getByText('Semester 202610: 3 academic weeks (1 Dec 2026 to 21 Dec 2026)')).toBeTruthy();
  expect(screen.getByText('Week 2 of 3')).toBeTruthy();
  expect(screen.queryByText('W4')).toBeNull();
  expect(screen.getByText(/to 14 Dec/)).toBeTruthy();
});

it('updates the number of weeks and current-week marker when the semester changes', () => {
  const view = render(<WeeklyAttendanceChart data={overview} />);
  const shortTerm = { ...overview, server_time: '2026-12-22T00:00:00Z',
    terms: [{ ...overview.terms[0], end_date: '2026-12-09' }],
    weekly: [overview.weekly[0], { ...overview.weekly[1], to: '2026-12-09' }],
  };
  view.rerender(<WeeklyAttendanceChart data={shortTerm} />);
  expect(screen.getByText('Semester 202610: 2 academic weeks (1 Dec 2026 to 9 Dec 2026)')).toBeTruthy();
  expect(screen.getByText('Semester ended')).toBeTruthy();
  expect(screen.queryByText('Now')).toBeNull();
  expect(screen.queryByText('W3')).toBeNull();
  expect(screen.getByText(/to 9 Dec/, { selector: 'span' })).toBeTruthy();
});