import React from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { TutorRosterPage } from '../../src/pages/tutor/TutorRosterPage';
import { api } from '../../src/services/api';
import { loadVerificationSelection } from '../../src/services/rosterVerification';
import type { AttendanceRecord, Session } from '../../src/services/attendance';

vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: React.PropsWithChildren) => <div>{children}</div> }));
vi.mock('../../src/components/common/Card', () => ({ Card: ({ title, children, actions }: React.PropsWithChildren<{ title: string; actions?: React.ReactNode }>) => <section><h2>{title}</h2>{actions}{children}</section> }));
vi.mock('../../src/components/common/Modal', () => ({ Modal: ({ children, isOpen, title }: React.PropsWithChildren<{ isOpen: boolean; title: string }>) => isOpen ? <div role="dialog" aria-label={title}>{children}</div> : null }));
vi.mock('../../src/components/common/Button', () => ({ Button: ({ children, variant, href, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: string; href?: string }) => href ? <a href={href}>{children}</a> : <button data-variant={variant} {...props}>{children}</button> }));
vi.mock('../../src/components/common/Field', () => ({
  SelectField: ({ label, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string }) => <label>{label}<select {...props}>{children}</select></label>, TextArea: () => null,
}));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({
  Notice: ({ children, error }: React.PropsWithChildren<{ error?: boolean }>) => <p role={error ? 'alert' : 'status'}>{children}</p>,
  Pager: () => null, RecordFilters: () => null, Status: ({ value }: { value: string }) => <span>{value}</span>, time: (value: string) => value, label: (value: string) => value, HistoryDialog: () => null,
}));
vi.mock('../../src/components/attendance/StaffFlags', () => ({ StaffFlags: () => null, FlagFilter: () => null }));
vi.mock('../../src/components/attendance/SessionBrowser', () => ({ SessionBrowser: () => null }));
vi.mock('../../src/components/attendance/RosterSubjectBrowser', () => ({ RosterSubjectBrowser: () => null }));
vi.mock('../../src/context/ToastContext', () => ({ useToast: () => ({ showToast: vi.fn() }) }));
const record = (id: number, name: string, outcome: AttendanceRecord['outcome'] = 'present', verification_status: AttendanceRecord['verification_status'] = 'pending') =>
  ({ id, student_id: id, student_name: name, student_number: `S${id}`, class_session_id: 12, outcome, verification_status, version: 2, checked_in_at: null, recorded_at: null, verified_at: null, recording_method: 'qr', demonstration: null } as AttendanceRecord);
const rows = [record(1, 'First student'), record(2, 'Second student', 'absent'), record(3, 'Verified student', 'present', 'verified'), record(4, 'Excused student', 'excused')];
const session = { session_id: 12, course_code: 'TEST', class_code: 'T1', attendance_status: 'closed', verification_status: 'pending', window: { id: 1, finalized_at: '2026-12-12T04:00:00Z' },
  attendance_counts: { total: 4, pending: 3 }, capabilities: { verify: true, manual: false, close: false, correct: false, cancel: false, review: false, finalize: false } } as Session;
beforeEach(() => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue(session);
  vi.spyOn(api.attendance, 'roster').mockResolvedValue({ records: rows, pagination: { current_page: 1, last_page: 1, total: 4 } });
  vi.spyOn(api.attendance, 'verifySelected').mockResolvedValue({ records: [] });
  vi.spyOn(api.attendance, 'verifyAll').mockResolvedValue({ records: [] });
});
afterEach(() => { cleanup(); vi.restoreAllMocks(); });
const mount = () => render(<MemoryRouter initialEntries={['/tutor/session/roster?session=12']}><TutorRosterPage /></MemoryRouter>);
const table = () => within(screen.getByRole('table', { name: 'Student attendance roster' }));

it('keeps the existing Verify roster button grey and disabled until a student is checked', async () => {
  mount();
  const button = await screen.findByRole('button', { name: 'Verify roster' });
  await screen.findByRole('table'); await table().findByRole('checkbox', { name: 'Select attendance for First student' });
  expect(button).toHaveProperty('disabled', true);
  expect(button.getAttribute('data-variant')).toBe('secondary');
  fireEvent.click(button);
  expect(screen.queryByRole('dialog')).toBeNull();
  fireEvent.click(table().getByRole('checkbox', { name: 'Select attendance for First student' }));
  await waitFor(() => expect(button).toHaveProperty('disabled', false));
  expect(button.getAttribute('data-variant')).toBe('primary');
  fireEvent.click(table().getByRole('checkbox', { name: 'Select attendance for First student' }));
  expect(button).toHaveProperty('disabled', true);
});

it('verifies only checked students through the existing confirmation button', async () => {
  mount(); await screen.findByRole('table'); await table().findByRole('checkbox', { name: 'Select attendance for First student' });
  fireEvent.click(table().getByRole('checkbox', { name: 'Select attendance for First student' }));
  fireEvent.click(screen.getByRole('button', { name: 'Verify roster (1 selected)' }));
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirm attendance action' }));
  await waitFor(() => expect(api.attendance.verifySelected).toHaveBeenCalledWith(12, [{ id: 1, version: 2 }]));
  expect(api.attendance.verifyAll).not.toHaveBeenCalled();
});

it('All selects pending rows and skips verified and excused students', async () => {
  mount(); await screen.findByRole('table'); await table().findByRole('checkbox', { name: 'Select attendance for First student' });
  expect(table().getByRole('checkbox', { name: 'Select attendance for Verified student' })).toHaveProperty('disabled', true);
  expect(table().getByRole('checkbox', { name: 'Select attendance for Excused student' })).toHaveProperty('disabled', true);
  fireEvent.click(table().getByRole('checkbox', { name: 'Select all matching pending students' }));
  await screen.findByRole('button', { name: 'Verify roster (2 selected)' });
  expect(table().getByRole('checkbox', { name: 'Select attendance for First student' })).toHaveProperty('checked', true);
  expect(table().getByRole('checkbox', { name: 'Select attendance for Second student' })).toHaveProperty('checked', true);
  fireEvent.click(table().getByRole('checkbox', { name: 'Select all matching pending students' }));
  expect(screen.getByRole('button', { name: 'Verify roster' })).toHaveProperty('disabled', true);
});

it('clears selection when the student view filter changes', async () => {
  mount(); await screen.findByRole('table'); await table().findByRole('checkbox', { name: 'Select attendance for First student' });
  fireEvent.click(table().getByRole('checkbox', { name: 'Select attendance for First student' }));
  fireEvent.change(screen.getByLabelText('Show students'), { target: { value: 'flagged' } });
  await waitFor(() => expect(screen.getByRole('button', { name: 'Verify roster' })).toHaveProperty('disabled', true));
});

it('selects across all pages and rejects a changing or duplicated roster', async () => {
  const loader = vi.fn().mockResolvedValueOnce({ records: [rows[0], rows[2]], pagination: { current_page: 1, last_page: 2, total: 4 } })
    .mockResolvedValueOnce({ records: [rows[1], rows[3]], pagination: { current_page: 2, last_page: 2, total: 4 } });
  const selected = await loadVerificationSelection(loader, new AbortController().signal);
  expect(selected.map(row => row.id)).toEqual([1, 2]);
  const duplicate = vi.fn().mockResolvedValue({ records: [rows[0], rows[0]], pagination: { current_page: 1, last_page: 1, total: 2 } });
  await expect(loadVerificationSelection(duplicate, new AbortController().signal)).rejects.toThrow('The roster changed');
});

it('keeps selected verification available on the checked-in roster link from the check-in page', async () => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue({ ...session, attendance_status: 'open', window: { ...session.window!, finalized_at: null } });
  render(<MemoryRouter initialEntries={['/tutor/session/roster?session=12&checked_in=1']}><TutorRosterPage /></MemoryRouter>);
  await screen.findByRole('table');
  await table().findByRole('checkbox', { name: 'Select attendance for First student' });
  expect(api.attendance.roster).toHaveBeenCalledWith(12, expect.objectContaining({ checked_in: 1 }), expect.any(AbortSignal));
  const button = screen.getByRole('button', { name: 'Verify roster' });
  expect(button).toHaveProperty('disabled', true);
  fireEvent.click(table().getByRole('checkbox', { name: 'Select attendance for First student' }));
  expect(button).toHaveProperty('disabled', false);
  fireEvent.click(button);
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirm attendance action' }));
  await waitFor(() => expect(api.attendance.verifySelected).toHaveBeenCalledWith(12, [{ id: 1, version: 2 }]));
  expect(api.attendance.verifyAll).not.toHaveBeenCalled();
});