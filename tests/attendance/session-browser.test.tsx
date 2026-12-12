import React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { api } from '../../src/services/api';
import { SessionBrowser } from '../../src/components/attendance/SessionBrowser';
import { RosterSubjectBrowser } from '../../src/components/attendance/RosterSubjectBrowser';
import { malaysiaDay, sessionDateFilters } from '../../src/services/attendanceSessionDate';
import type { Sessions } from '../../src/services/attendance';

vi.mock('../../src/components/common/Card', () => ({ Card: ({ title, subtitle, children }: React.PropsWithChildren<{ title: string; subtitle?: string }>) => <section><h2>{title}</h2><p>{subtitle}</p>{children}</section> }));
vi.mock('../../src/components/common/Button', () => ({ Button: ({ children, href, onClick, disabled }: React.PropsWithChildren<{ href?: string; onClick?: () => void; disabled?: boolean }>) => href ? <a href={href}>{children}</a> : <button onClick={onClick} disabled={disabled}>{children}</button> }));
vi.mock('../../src/components/common/Field', () => ({
  SelectField: ({ label, children, hint, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { label: string; hint?: string }) => <label>{label}<select aria-label={label} {...props}>{children}</select>{hint && <span>{hint}</span>}</label>,
  TextField: ({ label, hint: _hint, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { label: string; hint?: string }) => <label>{label}<input {...props} /></label>,
}));
vi.mock('../../src/components/attendance/AttendanceCommon', () => ({
  Notice: ({ children, error }: React.PropsWithChildren<{ error?: boolean }>) => <p role={error ? 'alert' : 'status'}>{children}</p>,
  Pager: () => null, Status: () => null, time: (value: string) => value,
}));
const empty: Sessions = { sessions: [], terms: [], classes: [], pagination: { current_page: 1, last_page: 1, total: 0 }, server_time: '2026-12-12T14:00:00Z' };
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

describe('Check-in day and roster history', () => {
  it('uses the Malaysia date on both sides of midnight and preserves roster date filters', () => {
    expect(malaysiaDay(Date.parse('2026-12-12T15:59:59Z'))).toBe('2026-12-12');
    expect(malaysiaDay(Date.parse('2026-12-12T16:00:00Z'))).toBe('2026-12-13');
    const filters = { page: 2, date_from: '2026-01-01', search: 'Course' };
    expect(sessionDateFilters(filters, true, '2026-12-12')).toEqual({ ...filters, date_from: '2026-12-12', date_to: '2026-12-12' });
    expect(sessionDateFilters(filters, false, '2026-12-12')).toBe(filters);
  });

  it('shows a no-class message and roster link only after loading today successfully', async () => {
    const sessions = vi.spyOn(api.attendance, 'sessions').mockResolvedValue(empty);
    render(<SessionBrowser todayOnly onSelect={vi.fn()} />);
    expect(screen.queryByText('No classes scheduled for today.')).toBeNull();
    expect(await screen.findByText('No classes scheduled for today.')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Open attendance roster' }).getAttribute('href')).toBe('/tutor/session/roster');
    const filters = sessions.mock.calls[0][0];
    expect(filters?.date_from).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(filters?.date_to).toBe(filters?.date_from);
    expect(screen.queryByLabelText('From date')).toBeNull();
    expect(screen.queryByLabelText('To date')).toBeNull();
    expect(screen.queryAllByRole('combobox')).toHaveLength(0);
    expect(screen.queryByLabelText('Find course or class')).toBeNull();
    expect(screen.queryByLabelText('Academic week')).toBeNull();
  });

  it('keeps the roster unfiltered by today and retains its date controls', async () => {
    const sessions = vi.spyOn(api.attendance, 'sessions').mockResolvedValue(empty);
    render(<SessionBrowser onSelect={vi.fn()} />);
    await waitFor(() => expect(sessions).toHaveBeenCalled());
    expect(sessions.mock.calls[0][0]?.date_from).toBeUndefined();
    expect(sessions.mock.calls[0][0]?.date_to).toBeUndefined();
    expect(screen.getByLabelText('From date')).toBeTruthy();
    expect(screen.getByLabelText('To date')).toBeTruthy();
    expect(screen.queryByText('No classes scheduled for today.')).toBeNull();
  });

  it('shows an error instead of saying no classes when loading fails', async () => {
    vi.spyOn(api.attendance, 'sessions').mockRejectedValue(new Error('Could not load sessions.'));
    render(<SessionBrowser todayOnly onSelect={vi.fn()} />);
    expect(await screen.findByRole('alert')).toHaveProperty('textContent', 'Could not load sessions.');
    expect(screen.queryByText('No classes scheduled for today.')).toBeNull();
    expect(screen.queryByRole('link', { name: 'Open attendance roster' })).toBeNull();
  });
});

describe('Subject-based roster browsing', () => {
  it('shows each subject once using the full catalogue, even when sessions are paginated', async () => {
    const select = vi.fn();
    vi.spyOn(api.attendance, 'sessions').mockResolvedValue({ ...empty,
      pagination: { current_page: 1, last_page: 300, total: 300 },
      terms: [
        { id: 1, code: '2026-10', start_date: '2026-10-01', end_date: '2027-01-31', current_week: 10, is_current: true },
        { id: 2, code: '202701', start_date: '2027-01-01', end_date: '2027-04-30', current_week: 0, is_current: false },
      ],
      classes: [
        { id: 1, course_id: 7, course_code: 'BMCS1001', course_name: 'Programming', class_code: 'L1', academic_term_id: 1, course_offering_id: 1 },
        { id: 2, course_id: 7, course_code: 'BMCS1001', course_name: 'Programming', class_code: 'P1', academic_term_id: 2, course_offering_id: 2 },
        { id: 3, course_id: 8, course_code: 'BMCS1002', course_name: 'Databases', class_code: 'L1', academic_term_id: 1, course_offering_id: 3 },
      ],
    });
    render(<RosterSubjectBrowser onSelect={select} />);
    await screen.findByText('Programming');
    expect(screen.getAllByText('BMCS1001')).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: 'View subject roster' })).toHaveLength(2);
    fireEvent.click(screen.getAllByRole('button', { name: 'View subject roster' })[0]);
    expect(select).toHaveBeenCalledWith(7);
    fireEvent.change(screen.getByLabelText('Find subject'), { target: { value: 'Databases' } });
    expect(screen.queryByText('Programming')).toBeNull();
    expect(screen.getByText('Databases')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Find subject'), { target: { value: '' } });
    fireEvent.change(screen.getByLabelText('Academic term'), { target: { value: '2' } });
    expect(screen.getByText('Programming')).toBeTruthy();
    expect(screen.queryByText('Databases')).toBeNull();
  });

  it('keeps all dates and locks session requests to the selected subject', async () => {
    const sessions = vi.spyOn(api.attendance, 'sessions').mockResolvedValue(empty);
    render(<SessionBrowser courseId={7} onSelect={vi.fn()} />);
    await waitFor(() => expect(sessions).toHaveBeenCalled());
    expect(sessions.mock.calls[0][0]?.course_id).toBe(7);
    expect(sessions.mock.calls[0][0]?.date_from).toBeUndefined();
    expect(screen.queryByLabelText('Course')).toBeNull();
    expect(screen.getByLabelText('From date')).toBeTruthy();
  });

  it('shows an empty subject state without fabricating records', async () => {
    vi.spyOn(api.attendance, 'sessions').mockResolvedValue(empty);
    render(<RosterSubjectBrowser onSelect={vi.fn()} />);
    expect(await screen.findByText('No subjects are assigned to your attendance roster yet.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'View subject roster' })).toBeNull();
  });
});

describe('Academic term and week filters', () => {
  const terms = [
    { id: 1, code: '2026-10', start_date: '2026-12-01', end_date: '2026-12-31', current_week: 2, is_current: true },
    { id: 2, code: '202701', start_date: '2027-01-01', end_date: '2027-01-07', current_week: 0, is_current: false },
  ];
  it('selects the current term, enables actual semester weeks and sends the chosen week', async () => {
    const sessions = vi.spyOn(api.attendance, 'sessions').mockResolvedValue({ ...empty, terms });
    render(<SessionBrowser onSelect={vi.fn()} />);
    await waitFor(() => expect(screen.getByLabelText('Academic term')).toHaveProperty('value', '1'));
    expect(screen.getByLabelText('Academic week')).toHaveProperty('disabled', false);
    expect(screen.queryByText('Select a term first.')).toBeNull();
    expect(screen.getByRole('option', { name: 'Week 5 (2026-12-29 to 2026-12-31)' })).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Academic week'), { target: { value: '2' } });
    await waitFor(() => expect(sessions).toHaveBeenLastCalledWith(expect.objectContaining({ academic_term_id: 1, academic_week: '2', page: 1 }), expect.any(AbortSignal)));
    fireEvent.change(screen.getByLabelText('Academic week'), { target: { value: '' } });
    await waitFor(() => expect(sessions).toHaveBeenLastCalledWith(expect.objectContaining({ academic_term_id: 1, academic_week: '' }), expect.any(AbortSignal)));
  });
  it('resets the week when terms change and only shows the missing-term hint for all terms', async () => {
    const sessions = vi.spyOn(api.attendance, 'sessions').mockResolvedValue({ ...empty, terms });
    render(<SessionBrowser onSelect={vi.fn()} />);
    await waitFor(() => expect(screen.getByLabelText('Academic term')).toHaveProperty('value', '1'));
    fireEvent.change(screen.getByLabelText('Academic week'), { target: { value: '4' } });
    fireEvent.change(screen.getByLabelText('Academic term'), { target: { value: '2' } });
    expect(screen.getByLabelText('Academic week')).toHaveProperty('value', '');
    expect(screen.getByRole('option', { name: 'Week 1 (2027-01-01 to 2027-01-07)' })).toBeTruthy();
    expect(screen.queryByRole('option', { name: /^Week 2/ })).toBeNull();
    await waitFor(() => expect(sessions).toHaveBeenLastCalledWith(expect.objectContaining({ academic_term_id: '2', academic_week: undefined }), expect.any(AbortSignal)));
    fireEvent.change(screen.getByLabelText('Academic term'), { target: { value: '' } });
    expect(screen.getByLabelText('Academic week')).toHaveProperty('disabled', true);
    expect(screen.getByText('Select a term first.')).toBeTruthy();
    await waitFor(() => expect(sessions).toHaveBeenLastCalledWith(expect.objectContaining({ academic_term_id: undefined, academic_week: undefined }), expect.any(AbortSignal)));
  });
});