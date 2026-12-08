// @vitest-environment jsdom
import React from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PersonalTimetablePage } from '../src/components/common/PersonalTimetablePage';
import { parsePersonalTimetables, parseTimetableDetail } from '../src/services/timetable';

const mocks = vi.hoisted(() => ({ api: { getStudentTimetables: vi.fn(), getTutorTimetables: vi.fn(), getTermCodes: vi.fn() }, toast: vi.fn() }));
vi.mock('../src/services/api', () => ({ api: mocks.api }));
vi.mock('../src/context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'test@example.test', name: 'Test' } }) }));
vi.mock('../src/context/ToastContext', () => ({ useToast: () => ({ showToast: mocks.toast }) }));
vi.mock('../src/config/academic', () => ({ CURRENT_TERM: '202701' }));
vi.mock('../src/lib/printTimetable', () => ({ printTimetable: vi.fn() }));
vi.mock('../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/layout/Page', () => ({ Page: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/common/AcademicSurface', () => ({ AcademicSurface: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/common/LoadingIndicator', () => ({ LoadingIndicator: () => <div role="status">Loading</div> }));
vi.mock('../src/components/common/TimetableMatrix', () => ({ TimetableMatrix: ({ slots }: { slots: { id: string; course_code: string }[] }) => <div data-testid="matrix">{slots.map((slot) => <span key={slot.id}>{slot.course_code}</span>)}</div> }));
vi.mock('antd', () => ({
  Button: ({ children, onClick }: React.PropsWithChildren<{ onClick?: () => void }>) => <button onClick={onClick}>{children}</button>,
  Select: ({ value, onChange, options, disabled, 'aria-label': label }: { value: string | number; onChange: (value: any) => void; options: { value: string | number; label: string }[]; disabled?: boolean; 'aria-label': string }) => <select aria-label={label} value={value} disabled={disabled} onChange={(event) => onChange(typeof value === 'number' ? Number(event.target.value) : event.target.value)}>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select>,
  Alert: ({ title }: { title: string }) => <div role="alert">{title}</div>,
  Empty: ({ description }: { description: string }) => <div>{description}</div>,
  Tag: ({ children }: React.PropsWithChildren) => <span>{children}</span>,
}));

const session = { session_id: 1, week: 1, date: '2027-01-18', starts_at: '2027-01-18T00:00:00Z', ends_at: '2027-01-18T02:00:00Z', status: 'scheduled', day_of_week: 1, start_time: '08:00', end_time: '10:00', class_code: 'BMCS2063-L', class_type: 'lecture', course_code: 'WEEK1', course_name: 'Example', tutor_name: 'Tutor', venue_code: 'A201' };
const metadata = { id: 5, term: '202701', version: 2, state: 'active', created_at: null };
const payload = (sessions: unknown[], week = 1) => ({ success: true, data: { timetable: { ...metadata, view: 'calendar', is_preview: false, week, total_weeks: 14, week_start: week === 1 ? '2027-01-18' : '2027-01-25', week_end: week === 1 ? '2027-01-24' : '2027-01-31', holidays: [], sessions } } });
const weekly = (week = 1) => parsePersonalTimetables(payload([{ ...session, session_id: week, week, date: week === 1 ? '2027-01-18' : '2027-01-25', course_code: `WEEK${week}` }], week));
beforeEach(() => {
  vi.clearAllMocks();
  mocks.api.getTermCodes.mockResolvedValue(['202701', '202702']);
  mocks.api.getStudentTimetables.mockImplementation(async (_term, week) => weekly(week));
  mocks.api.getTutorTimetables.mockImplementation(async (_term, week) => weekly(week));
});
afterEach(cleanup);

describe('weekly personal timetables', () => {
  it('preserves dates and replacement metadata without treating sessions as lockable template slots', () => {
    const result = parsePersonalTimetables(payload([{ ...session, status: 'replacement', replacement_for_session_id: 9 }]));
    expect(result[0].slots[0]).toMatchObject({ session_id: 1, week: 1, date: '2027-01-18', status: 'replacement', replacement_for_session_id: 9 });
    expect(result[0].slots[0].slot_id).toBeUndefined();
    expect(() => parsePersonalTimetables(payload([{ ...session, week: 0 }]))).toThrow('invalid');
  });
  it('continues to parse draft template IDs and locks without calendar metadata', () => {
    const result = parseTimetableDetail({ success: true, data: { timetable: { ...metadata, state: 'draft', slots: [{ ...session, slot_id: 101, class_id: 10, academic_groups: [], is_locked: true }] } } });
    expect(result.slots[0]).toMatchObject({ slot_id: 101, is_locked: true });
    expect(result.view).toBe('weekly');
  });
  it.each(['student', 'tutor'] as const)('loads %s calendar on term and week selection without a view button', async (role) => {
    const fetch = role === 'student' ? mocks.api.getStudentTimetables : mocks.api.getTutorTimetables;
    render(<PersonalTimetablePage role={role} />);
    await waitFor(() => expect(screen.getByTestId('matrix').textContent).toBe('WEEK1'));
    expect(screen.queryByRole('button', { name: 'View timetable' })).toBeNull();
    expect(screen.getByRole('option', { name: 'Week 14' })).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Week'), { target: { value: '2' } });
    await waitFor(() => expect(screen.getByTestId('matrix').textContent).toBe('WEEK2'));
    expect(fetch).toHaveBeenLastCalledWith('202701', 2, expect.any(AbortSignal));
    fireEvent.change(screen.getByLabelText('Term'), { target: { value: '202702' } });
    await waitFor(() => expect(fetch).toHaveBeenLastCalledWith('202702', 1, expect.any(AbortSignal)));
    await waitFor(() => expect(screen.getByTestId('matrix').textContent).toBe('WEEK1'));
  });
  it('cancels an older term request and ignores its late response', async () => {
    let resolveOld!: (value: ReturnType<typeof weekly>) => void;
    mocks.api.getStudentTimetables.mockImplementationOnce(() => new Promise((resolve) => { resolveOld = resolve; }));
    render(<PersonalTimetablePage role="student" />);
    await waitFor(() => expect(screen.getByRole('option', { name: '202702' })).toBeTruthy());
    const oldSignal = mocks.api.getStudentTimetables.mock.calls[0][2];
    fireEvent.change(screen.getByLabelText('Term'), { target: { value: '202702' } });
    await waitFor(() => expect(screen.getByTestId('matrix').textContent).toBe('WEEK1'));
    expect(oldSignal.aborted).toBe(true);
    await act(async () => { resolveOld(parsePersonalTimetables(payload([{ ...session, course_code: 'STALE' }]))); });
    expect(screen.getByTestId('matrix').textContent).toBe('WEEK1');
  });
  it('shows holidays and the full week choices even when no sessions exist', async () => {
    mocks.api.getStudentTimetables.mockResolvedValue(parsePersonalTimetables({ success: true, data: { timetable: {
      ...payload([]).data.timetable, holidays: [{ id: 1, date: '2027-01-18', reason: 'Recorded public holiday' }],
    } } }));
    render(<PersonalTimetablePage role="student" />);
    await waitFor(() => expect(screen.getByText(/Recorded public holiday/)).toBeTruthy());
    expect(screen.getByRole('option', { name: 'Week 14' })).toBeTruthy();
    expect(screen.queryByTestId('matrix')).toBeNull();
  });
});