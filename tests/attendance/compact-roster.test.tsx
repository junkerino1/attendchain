import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { api } from '../../src/services/api';
import type { AttendanceRecord, Session } from '../../src/services/attendance';
import { RosterStudentTable } from '../../src/components/attendance/RosterStudentTable';
import { TutorAttendancePage } from '../../src/pages/tutor/TutorAttendancePage';
import { TutorRosterPage } from '../../src/pages/tutor/TutorRosterPage';

vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children, actions }: React.PropsWithChildren<{ actions?: React.ReactNode }>) => <div>{actions}{children}</div> }));
vi.mock('../../src/components/common/Card', () => ({ Card: ({ title, children, actions }: React.PropsWithChildren<{ title?: string; actions?: React.ReactNode }>) => <section><h2>{title}</h2>{actions}{children}</section> }));
vi.mock('../../src/components/common/Button', () => ({ Button: ({ children, href, variant: _variant, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { href?: string; variant?: string }) => href ? <a href={href}>{children}</a> : <button {...props}>{children}</button> }));
vi.mock('../../src/components/common/Field', () => ({ SelectField: ({ label, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string }) => <label>{label}<select {...props}>{children}</select></label> }));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({
  Notice: ({ children, error }: React.PropsWithChildren<{ error?: boolean }>) => <p role={error ? 'alert' : 'status'}>{children}</p>,
  Pager: () => null, RecordFilters: () => <div>Advanced roster filters</div>, Status: ({ value }: { value: string }) => <span>{value}</span>,
  time: (value: string | null) => value ?? '--', label: (value: string) => value ?? 'Not recorded', HistoryDialog: () => null,
}));
vi.mock('../../src/components/attendance/StaffFlags', () => ({ StaffFlags: () => <p>Location and IP details</p>, FlagFilter: () => null }));
vi.mock('../../src/components/attendance/SessionBrowser', () => ({ SessionBrowser: () => null }));
vi.mock('../../src/components/attendance/RosterSubjectBrowser', () => ({ RosterSubjectBrowser: () => null }));
vi.mock('../../src/components/attendance/TutorCredentials', () => ({ TutorCredentials: () => null }));
vi.mock('../../src/components/attendance/OpenAttendance', () => ({ OpenAttendance: () => null }));
vi.mock('../../src/components/attendance/AttendanceActionDialog', () => ({ AttendanceActionDialog: () => null }));
vi.mock('../../src/context/ToastContext', () => ({ useToast: () => ({ showToast: vi.fn() }) }));
const capabilities: Session['capabilities'] = { open: false, manual: true, close: true, finalize: false, verify: true, correct: true, cancel: true, credentials: true, review: false };
const record: AttendanceRecord = { id: 4280, student_id: 5, student_name: 'Lim Jia Hui', student_number: '25WMR09805', class_session_id: 12, outcome: 'present', verification_status: 'pending', recording_method: 'qr', checked_in_at: '2026-12-12T15:20:00Z', recorded_at: '2026-12-12T15:20:00Z', verified_at: null, version: 1, demonstration: null, is_flagged: true };
const session = { session_id: 12, course_id: 7, course_code: 'BMCS1023', course_name: 'Programming', class_code: 'T1', starts_at: '2026-12-12T15:00:00Z', ends_at: '2026-12-12T16:00:00Z', attendance_status: 'open', verification_status: 'pending', window: { id: 1, state: 'open', is_demonstration: false }, attendance_counts: { total: 11, present: 1, late: 0, absent: 0, excused: 0, pending: 11, checked_in: 1, flagged: 1 }, capabilities } as Session;
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

it('shows a compact table and reveals row actions and metadata only on demand', () => {
  const action = vi.fn(); const history = vi.fn();
  render(<RosterStudentTable records={[record]} capabilities={capabilities} onAction={action} onHistory={history} />);
  const table = within(screen.getByRole('table', { name: 'Student attendance roster' }));
  expect(table.getByRole('rowheader')).toHaveProperty('textContent', 'Lim Jia Hui25WMR09805');
  expect(table.queryByText('Method')).toBeNull();
  fireEvent.click(table.getByRole('button', { name: 'Details for Lim Jia Hui' }));
  expect(table.getByText('Method')).toBeTruthy();
  expect(table.getByText('Location and IP details')).toBeTruthy();
  fireEvent.click(table.getByRole('button', { name: 'Verify record' }));
  expect(action).toHaveBeenCalledWith('verify', record);
  fireEvent.click(table.getByRole('button', { name: 'Record history' }));
  expect(history).toHaveBeenCalledWith(4280);
});

it('keeps restricted record actions unavailable', () => {
  render(<RosterStudentTable records={[record]} capabilities={{ ...capabilities, verify: false, cancel: false, correct: false }} onAction={vi.fn()} onHistory={vi.fn()} />);
  const table = within(screen.getByRole('table'));
  fireEvent.click(table.getByRole('button', { name: 'Flagged' }));
  expect(table.queryByRole('button', { name: 'Verify record' })).toBeNull();
  expect(table.queryByRole('button', { name: 'Cancel attendance' })).toBeNull();
  expect(table.queryByRole('button', { name: 'Correct outcome' })).toBeNull();
});

it('links the checked-in count and flagged count to their matching roster filters', async () => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue(session);
  render(<MemoryRouter initialEntries={['/tutor/session?session=12']}><TutorAttendancePage /></MemoryRouter>);
  expect((await screen.findByRole('link', { name: '1 checked in' })).getAttribute('href')).toBe('/tutor/session/roster?session=12&checked_in=1');
  expect(screen.getByRole('link', { name: '1 flagged' }).getAttribute('href')).toBe('/tutor/session/roster?session=12&flagged=1');
});

it('opens the checked-in roster and can switch back to all students', async () => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue(session);
  const roster = vi.spyOn(api.attendance, 'roster').mockResolvedValue({ records: [record], pagination: { current_page: 1, last_page: 1, total: 1 } });
  render(<MemoryRouter initialEntries={['/tutor/session/roster?session=12&checked_in=1']}><TutorRosterPage /></MemoryRouter>);
  await waitFor(() => expect(roster).toHaveBeenCalledWith(12, expect.objectContaining({ checked_in: 1 }), expect.any(AbortSignal)));
  expect(screen.getByLabelText('Show students')).toHaveProperty('value', 'checked_in');
  expect(screen.getByText('Filters').closest('details')?.open).toBe(false);
  fireEvent.change(screen.getByLabelText('Show students'), { target: { value: 'all' } });
  await waitFor(() => expect(roster).toHaveBeenLastCalledWith(12, expect.objectContaining({ checked_in: undefined, flagged: undefined }), expect.any(AbortSignal)));
});

it('shows an appropriate empty state for a session without check-ins', async () => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue(session);
  vi.spyOn(api.attendance, 'roster').mockResolvedValue({ records: [], pagination: { current_page: 1, last_page: 1, total: 0 } });
  render(<MemoryRouter initialEntries={['/tutor/session/roster?session=12&checked_in=1']}><TutorRosterPage /></MemoryRouter>);
  expect(await screen.findByText('No students have checked in with these filters.')).toBeTruthy();
});

it('does not offer tutor verification for an excused record, including legacy pending data', () => {
  render(<RosterStudentTable records={[{ ...record, outcome: 'excused', verification_status: 'pending' }]} capabilities={capabilities} onAction={vi.fn()} onHistory={vi.fn()} />);
  const table = within(screen.getByRole('table'));
  expect(table.getByText('not_required')).toBeTruthy();
  fireEvent.click(table.getByRole('button', { name: 'Details for Lim Jia Hui' }));
  expect(table.queryByRole('button', { name: 'Verify record' })).toBeNull();
  expect(table.getByText('Approved leave - no tutor verification')).toBeTruthy();
});
