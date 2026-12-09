// @vitest-environment jsdom
import React from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TutorNewReplacementPage } from '../src/pages/tutor/TutorNewReplacementPage';

const mocks = vi.hoisted(() => ({ api: { getReplacementOptions: vi.fn(), getReplacementAvailability: vi.fn(), submitReplacement: vi.fn() }, navigate: vi.fn(), toast: vi.fn() }));
vi.mock('../src/services/api', () => ({ api: mocks.api }));
vi.mock('react-router-dom', () => ({ useNavigate: () => mocks.navigate }));
vi.mock('../src/context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'tutor@example.test' } }) }));
vi.mock('../src/context/ToastContext', () => ({ useToast: () => ({ showToast: mocks.toast }) }));
vi.mock('../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/layout/Page', () => ({ Page: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/common/AcademicSurface', () => ({ AcademicSurface: ({ children }: React.PropsWithChildren) => <>{children}</> }));
vi.mock('../src/components/common/LoadingIndicator', () => ({ LoadingIndicator: ({ label }: { label: string }) => <div role="status">{label}</div> }));
vi.mock('../src/components/common/Field', () => ({
  TextField: ({ label, error, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { label: string; error?: string }) => <><label>{label}<input {...props} /></label>{error && <span role="alert">{error}</span>}</>,
  TextArea: ({ label, ...props }: React.TextareaHTMLAttributes<HTMLTextAreaElement> & { label: string }) => <label>{label}<textarea {...props} /></label>,
}));
vi.mock('antd', () => ({
  Input: ({ size: _size, status: _status, ...props }: Omit<React.InputHTMLAttributes<HTMLInputElement>, 'size'> & { size?: string; status?: string }) => <input {...props} />,
  Button: ({ children, onClick, disabled, loading, htmlType }: React.PropsWithChildren<{ onClick?: () => void; disabled?: boolean; loading?: boolean; htmlType?: 'submit' }>) => <button type={htmlType ?? 'button'} onClick={onClick} disabled={disabled || loading}>{children}</button>,
  Card: ({ children, title, extra }: React.PropsWithChildren<{ title?: string; extra?: React.ReactNode }>) => <section data-testid="form-card"><h2>{title}</h2>{extra}{children}</section>,
  Select: ({ value, onChange, options, disabled, placeholder, 'aria-label': label }: { value?: string; onChange: (value: string) => void; options: { value: string; label: string }[]; disabled?: boolean; placeholder?: string; 'aria-label': string }) => <select aria-label={label} value={value ?? ''} disabled={disabled} onChange={(event) => onChange(event.target.value)}><option value="">{placeholder}</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select>,
  Alert: ({ title, description, action }: { title: string; description?: string; action?: React.ReactNode }) => <div role="alert">{title}{description}{action}</div>,
  Tag: ({ children }: React.PropsWithChildren) => <span>{children}</span>,
}));

const session = { id: 449, session_date: '2027-02-12', start_time: '15:00', end_time: '16:00', status: 'cancelled', course_offering_id: 1, course_code: 'BMCS2053', course_name: 'OBJECT-ORIENTED ANALYSIS AND DESIGN', class_code: 'BMCS2053-T-RSD2S3G5', class_type: 'tutorial', tutor_id: 1, tutor_name: 'Example Tutor', venue_id: 9, venue_code: 'A101' };
const available = (date = '2027-02-19') => ({ class_session_id: 449, course_code: 'BMCS2053', class_type: 'tutorial', tutor_number: 'DEMO-BMCS2053', date, duration_minutes: 60, interval_minutes: 30, academic_groups: ['RSD2S3G5'], reason: null, options: [
  { start_time: '11:00', end_time: '12:00', venues: [{ id: 2, code: 'A202', venue_type: 'classroom', capacity: 40 }] },
  { start_time: '13:00', end_time: '14:00', venues: [{ id: 3, code: 'A203', venue_type: 'classroom', capacity: 40 }] },
] });
beforeEach(() => {
  vi.resetAllMocks();
  mocks.api.getReplacementOptions.mockResolvedValue({ sessions: [session, { ...session, id: 450 },
    { ...session, id: 451, class_type: 'lecture', class_code: 'BMCS2053-L' },
    { ...session, id: 452, course_code: 'BACS2003', course_name: 'Artificial Intelligence', class_type: 'practical', class_code: 'BACS2003-P1' },
  ], venues: [] });
  mocks.api.getReplacementAvailability.mockImplementation(async (_id, date) => ({ ...available(date), class_session_id: _id }));
  mocks.api.submitReplacement.mockResolvedValue({});
});
afterEach(cleanup);
async function chooseOriginal() {
  await screen.findByLabelText('Course');
  fireEvent.change(screen.getByLabelText('Course'), { target: { value: 'BMCS2053' } });
  fireEvent.change(screen.getByLabelText('Class type'), { target: { value: 'tutorial' } });
  fireEvent.change(screen.getByLabelText('Original session'), { target: { value: '449' } });
}
async function chooseScope() {
  await chooseOriginal();
  fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-19' } });
  await waitFor(() => expect(screen.queryByText('Searching available times and venues')).toBeNull());
}
function choosePlacement() {
  fireEvent.change(screen.getByLabelText('Available time'), { target: { value: '11:00-12:00' } });
  fireEvent.change(screen.getByLabelText('Available venue'), { target: { value: '2' } });
  fireEvent.change(screen.getByLabelText('Reason for rescheduling'), { target: { value: 'Public holiday' } });
}

describe('replacement placement flow', () => {
  it('groups course, type and sessions in one container and clears dependent selections', async () => {
    render(<TutorNewReplacementPage />);
    await screen.findByLabelText('Course');
    expect(screen.getAllByTestId('form-card')).toHaveLength(1);
    expect((screen.getByLabelText('Class type') as HTMLSelectElement).disabled).toBe(true);
    expect((screen.getByLabelText('Original session') as HTMLSelectElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Course'), { target: { value: 'BMCS2053' } });
    expect(within(screen.getByLabelText('Class type')).getByRole('option', { name: 'Tutorial' })).toBeTruthy();
    expect(within(screen.getByLabelText('Class type')).queryByRole('option', { name: 'Practical' })).toBeNull();
    fireEvent.change(screen.getByLabelText('Class type'), { target: { value: 'lecture' } });
    const ids = [...(screen.getByLabelText('Original session') as HTMLSelectElement).options].map((option) => option.value);
    expect(ids).toEqual(['', '451']);
    fireEvent.change(screen.getByLabelText('Original session'), { target: { value: '451' } });
    fireEvent.change(screen.getByLabelText('Course'), { target: { value: 'BACS2003' } });
    expect((screen.getByLabelText('Class type') as HTMLSelectElement).value).toBe('');
    expect((screen.getByLabelText('Original session') as HTMLSelectElement).value).toBe('');
    expect(within(screen.getByLabelText('Class type')).getByRole('option', { name: 'Practical' })).toBeTruthy();
    expect(mocks.api.getReplacementAvailability).not.toHaveBeenCalled();
  });
  it('looks up only after a valid later date, then reviews date/time/venue before submitting', async () => {
    render(<TutorNewReplacementPage />); await chooseOriginal();
    expect(mocks.api.getReplacementAvailability).not.toHaveBeenCalled();
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-19' } });
    await screen.findByRole('option', { name: '11:00 AM – 12:00 PM' });
    expect(mocks.api.getReplacementAvailability).toHaveBeenLastCalledWith(449, '2027-02-19', expect.any(AbortSignal));
    expect((screen.getByLabelText('Available venue') as HTMLSelectElement).disabled).toBe(true);
    expect(mocks.api.submitReplacement).not.toHaveBeenCalled();
    choosePlacement();
    const review = within(screen.getByRole('table', { name: 'Replacement changes' }));
    expect(review.getByRole('row', { name: 'Venue A101 A202' })).toBeTruthy();
    expect(review.getByText('11:00 AM – 12:00 PM')).toBeTruthy();
    expect(review.queryByText(session.course_name)).toBeNull();
    expect(review.queryByText(session.tutor_name)).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Submit proposal' }));
    await waitFor(() => expect(mocks.api.submitReplacement).toHaveBeenCalledTimes(1));
    expect(mocks.api.submitReplacement).toHaveBeenCalledWith(expect.objectContaining({ class_session_id: 449, proposed_date: '2027-02-19', proposed_start_time: '11:00', proposed_end_time: '12:00', proposed_venue_id: 2, reason: 'Public holiday' }));
    await waitFor(() => expect(mocks.navigate).toHaveBeenCalledWith('/tutor/replacements'));
  });
  it.each(['2027-02-12', '2027-02-11'])('blocks a date on or before the original class (%s) before searching', async (date) => {
    render(<TutorNewReplacementPage />); await chooseOriginal();
    expect(screen.getByLabelText('Replacement date').getAttribute('min')).toBe('2027-02-13');
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: date } });
    expect(screen.getByRole('alert').textContent).toContain('Choose a replacement date after');
    expect(mocks.api.getReplacementAvailability).not.toHaveBeenCalled();
    expect((screen.getByRole('button', { name: 'Submit proposal' }) as HTMLButtonElement).disabled).toBe(true);
  });
  it('revalidates the date when switching to an original session with a later date', async () => {
    mocks.api.getReplacementOptions.mockResolvedValue({ sessions: [session, { ...session, id: 450, session_date: '2027-02-20' }], venues: [] });
    render(<TutorNewReplacementPage />); await chooseScope(); choosePlacement();
    fireEvent.change(screen.getByLabelText('Original session'), { target: { value: '450' } });
    expect(screen.getByRole('alert').textContent).toContain('Choose a replacement date after');
    expect(mocks.api.getReplacementAvailability).toHaveBeenCalledTimes(1);
    expect((screen.getByLabelText('Available time') as HTMLSelectElement).value).toBe('');
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-21' } });
    await waitFor(() => expect(mocks.api.getReplacementAvailability).toHaveBeenLastCalledWith(450, '2027-02-21', expect.any(AbortSignal)));
    expect(mocks.api.submitReplacement).not.toHaveBeenCalled();
  });
  it('resets venue when the time changes and placements when the date changes', async () => {
    render(<TutorNewReplacementPage />); await chooseScope(); choosePlacement();
    fireEvent.change(screen.getByLabelText('Available time'), { target: { value: '13:00-14:00' } });
    expect((screen.getByLabelText('Available venue') as HTMLSelectElement).value).toBe('');
    expect(screen.queryByRole('option', { name: /A202/ })).toBeNull();
    expect((screen.getByRole('button', { name: 'Submit proposal' }) as HTMLButtonElement).disabled).toBe(true);
    expect(mocks.api.getReplacementAvailability).toHaveBeenCalledTimes(1);
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-20' } });
    await waitFor(() => expect(mocks.api.getReplacementAvailability).toHaveBeenLastCalledWith(449, '2027-02-20', expect.any(AbortSignal)));
    expect((screen.getByLabelText('Available time') as HTMLSelectElement).value).toBe('');
  });
  it('shows the backend empty reason and prevents submission', async () => {
    mocks.api.getReplacementAvailability.mockResolvedValue({ ...available(), options: [], reason: 'No replacement placement satisfies the scheduling constraints on this date.' });
    render(<TutorNewReplacementPage />); await chooseScope();
    expect(screen.getByRole('alert').textContent).toContain('scheduling constraints');
    expect((screen.getByLabelText('Available time') as HTMLSelectElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Submit proposal' }) as HTMLButtonElement).disabled).toBe(true);
    expect(mocks.api.submitReplacement).not.toHaveBeenCalled();
  });
  it('aborts an earlier search and ignores its late response', async () => {
    let resolveOld!: (value: ReturnType<typeof available>) => void;
    mocks.api.getReplacementAvailability.mockImplementationOnce(() => new Promise((resolve) => { resolveOld = resolve; }));
    render(<TutorNewReplacementPage />); await chooseOriginal();
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-19' } });
    await waitFor(() => expect(mocks.api.getReplacementAvailability).toHaveBeenCalledTimes(1));
    const oldSignal = mocks.api.getReplacementAvailability.mock.calls[0][2];
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-20' } });
    await screen.findByRole('option', { name: '11:00 AM – 12:00 PM' });
    expect(oldSignal.aborted).toBe(true);
    await act(async () => { resolveOld({ ...available(), options: [] }); });
    expect(screen.queryByText('No available placements')).toBeNull();
    expect(screen.getByRole('option', { name: '11:00 AM – 12:00 PM' })).toBeTruthy();
  });
  it('can retry a failed availability lookup without submitting', async () => {
    mocks.api.getReplacementAvailability.mockRejectedValueOnce(new Error('Availability service is unavailable.'));
    render(<TutorNewReplacementPage />); await chooseOriginal();
    fireEvent.change(screen.getByLabelText('Replacement date'), { target: { value: '2027-02-19' } });
    await screen.findByRole('alert');
    fireEvent.click(screen.getByRole('button', { name: 'Retry' }));
    await screen.findByRole('option', { name: '11:00 AM – 12:00 PM' });
    expect(mocks.api.getReplacementAvailability).toHaveBeenCalledTimes(2);
    expect(mocks.api.submitReplacement).not.toHaveBeenCalled();
  });
});
