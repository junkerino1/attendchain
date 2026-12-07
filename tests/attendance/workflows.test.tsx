/** Author: LIM SHEREEN (2509846) | Focused M2 component and user-flow regressions. */
import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { api } from '../../src/services/api';
import { AttendanceActionDialog } from '../../src/components/attendance/AttendanceActionDialog';
import { AttendanceCamera } from '../../src/components/attendance/AttendanceCamera';
import { TutorCredentials } from '../../src/components/attendance/TutorCredentials';
import { StudentCheckInPage } from '../../src/pages/student/StudentCheckInPage';
import { AttendanceSummary } from '../../src/components/attendance/AttendanceSummary';
import { credentials, pagination, record, session } from './fixtures';
vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: { children: React.ReactNode }) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: { children: React.ReactNode }) => <section>{children}</section> }));
const decodeFromConstraints = vi.fn();
vi.mock('@zxing/browser', () => ({ BrowserQRCodeReader: class { decodeFromConstraints = decodeFromConstraints; decodeFromImageUrl = vi.fn(); } }));
afterEach(() => { cleanup(); vi.useRealTimers(); });
beforeEach(() => {
  vi.spyOn(api.attendance, 'session').mockResolvedValue(session);
  vi.spyOn(api.attendance, 'sessions').mockResolvedValue({ sessions: [session], terms: [], pagination, server_time: new Date().toISOString() });
});
const wrap = (node: React.ReactNode) => render(<MemoryRouter>{node}</MemoryRouter>);
describe('Tutor evidence actions', () => {
  it('records manually through the server with a reason and does not verify', async () => {
    const manual = vi.spyOn(api.attendance, 'manual').mockResolvedValue(record); const verify = vi.spyOn(api.attendance, 'verify'); const done = vi.fn();
    wrap(<AttendanceActionDialog action="manual" session={session} eligible={[{ student_id: 2, student_number: 'FIX2', student_name: 'Fixture student' }]} onClose={vi.fn()} onDone={done} />);
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Actual manual evidence reviewed.' } });
    fireEvent.click(screen.getByText('Confirm attendance action'));
    await waitFor(() => expect(manual).toHaveBeenCalledWith(7, 2, 'present', 'Actual manual evidence reviewed.'));
    expect(verify).not.toHaveBeenCalled(); expect(done).toHaveBeenCalledTimes(1);
  });
  it('sends current version for correction and keeps a failed form open', async () => {
    const correct = vi.spyOn(api.attendance, 'correct').mockRejectedValue(new Error('Record changed; reload before correcting.')); const done = vi.fn();
    wrap(<AttendanceActionDialog action="correct" session={session} record={record} onClose={vi.fn()} onDone={done} />);
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Reviewed correction evidence.' } }); fireEvent.click(screen.getByText('Confirm attendance action'));
    await screen.findByRole('alert'); expect(correct).toHaveBeenCalledWith(1, 'present', 'Reviewed correction evidence.', 1); expect(done).not.toHaveBeenCalled();
  });
  it('confirms actual bulk verification', async () => {
    const verify = vi.spyOn(api.attendance, 'verifyAll').mockResolvedValue({ records: [record] });
    wrap(<AttendanceActionDialog action="bulk" session={session} onClose={vi.fn()} onDone={vi.fn()} />);
    fireEvent.click(screen.getByText('Confirm attendance action')); await waitFor(() => expect(verify).toHaveBeenCalledWith(7));
  });
});
describe('Student check-in', () => {
  it('submits a leading-zero PIN, displays Pending and never fabricates a hash', async () => {
    const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockResolvedValue({ record, session: { ...session, session_date: '2026-12-06', starts_at: session.starts_at!, ends_at: session.ends_at! } });
    render(<MemoryRouter initialEntries={['/student/check-in?session=7']}><StudentCheckInPage /></MemoryRouter>);
    fireEvent.click(screen.getByRole('tab', { name: 'PIN Check-In' }));
    fireEvent.change(screen.getByLabelText('Six-digit attendance PIN'), { target: { value: '001234' } });
    fireEvent.click(screen.getByRole('button', { name: 'Check In', exact: true }));
    await waitFor(() => expect(submit).toHaveBeenCalledWith('pin', '001234'));
    await screen.findByText('Attendance recorded'); expect(screen.getAllByText('Pending').length).toBeGreaterThan(0); expect(screen.queryByText(/^0x[a-f0-9]{64}$/)).toBeNull();
  });
  it('shows duplicate/rate-limit errors instead of success', async () => {
    vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(new Error('Attendance is already recorded.'));
    render(<MemoryRouter initialEntries={['/student/check-in?session=7']}><StudentCheckInPage /></MemoryRouter>);
    fireEvent.click(screen.getByRole('tab', { name: 'PIN Check-In' })); fireEvent.change(screen.getByLabelText('Six-digit attendance PIN'), { target: { value: '001234' } }); fireEvent.click(screen.getByRole('button', { name: 'Check In', exact: true }));
    await screen.findByRole('alert'); expect(screen.queryByText('Attendance recorded')).toBeNull();
  });
});
describe('Real credential display and scanning controls', () => {
  it('renders an encoded QR, keeps leading zero PINs and confirms regeneration', async () => {
    vi.spyOn(api.attendance, 'credentials').mockResolvedValue(credentials()); const regenerate = vi.spyOn(api.attendance, 'regenerate').mockResolvedValue(credentials());
    const result = wrap(<TutorCredentials session={session} onChanged={vi.fn()} />);
    await screen.findByLabelText('Attendance PIN'); expect(screen.getByLabelText('Attendance PIN').textContent).toBe('001234'); expect(result.container.querySelector('svg')).not.toBeNull();
    fireEvent.click(screen.getByText('Regenerate PIN')); fireEvent.click(screen.getByText('Confirm regeneration')); await waitFor(() => expect(regenerate).toHaveBeenCalledWith(7));
  });
  it('offers PIN when browser camera security is unavailable', async () => {
    vi.stubGlobal('isSecureContext', false);
    wrap(<AttendanceCamera onDecoded={vi.fn()} />); fireEvent.click(screen.getByText('Start QR camera')); await screen.findByRole('alert'); expect(screen.getByRole('alert').textContent).toContain('HTTPS or localhost'); vi.unstubAllGlobals();
  });
  it('decodes only once and stops the scanner', async () => {
    vi.stubGlobal('isSecureContext', true); Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
    const stop = vi.fn(); const decoded = vi.fn();
    decodeFromConstraints.mockImplementation(async (_constraints, _video, callback) => { callback({ getText: () => 'decoded attendance' }, null, { stop }); callback({ getText: () => 'duplicate' }, null, { stop }); return { stop }; });
    wrap(<AttendanceCamera onDecoded={decoded} />); fireEvent.click(screen.getByText('Start QR camera')); await waitFor(() => expect(decoded).toHaveBeenCalledTimes(1)); expect(stop).toHaveBeenCalled(); vi.unstubAllGlobals();
  });
});
it('never converts no official data into 100 percent', async () => {
  vi.spyOn(api.attendance, 'summary').mockResolvedValue({ records: [], recent_sessions: [], pagination: { total_groups: 0, limit: 500, truncated: false } });
  wrap(<AttendanceSummary student />); await screen.findByText('No official attendance summary matches this selection.'); expect(screen.queryByText('100%')).toBeNull();
});
it('ends a stalled camera permission request with a PIN fallback', async () => {
  vi.useFakeTimers(); vi.stubGlobal('isSecureContext', true);
  Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
  decodeFromConstraints.mockImplementation(() => new Promise(() => {}));
  wrap(<AttendanceCamera onDecoded={vi.fn()} />); fireEvent.click(screen.getByText('Start QR camera'));
  await act(async () => { await vi.advanceTimersByTimeAsync(15001); });
  expect(screen.getByRole('alert').textContent).toContain('timed out'); expect(screen.getByText('Start QR camera')).toBeDefined(); vi.unstubAllGlobals();
});
it('routes a decoded QR payload to its authorised session and actual check-in method', async () => {
  vi.stubGlobal('isSecureContext', true); Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
  const stop = vi.fn(); const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockResolvedValue({ record: { ...record, recording_method: 'qr' }, session: { ...session, session_date: '2026-12-06', starts_at: session.starts_at!, ends_at: session.ends_at! } });
  decodeFromConstraints.mockImplementation(async (_c, _v, callback) => { callback({ getText: () => JSON.stringify({ type: 'attendchain.attendance.v1', session_id: 7, credential: 'isolated-qr-credential' }) }, null, { stop }); return { stop }; });
  render(<MemoryRouter initialEntries={['/student/check-in?session=7']}><StudentCheckInPage /></MemoryRouter>); fireEvent.click(screen.getByText('Start QR camera'));
  await screen.findByText('Attendance recorded'); expect(submit).toHaveBeenCalledWith('qr', 'isolated-qr-credential'); expect(stop).toHaveBeenCalled(); vi.unstubAllGlobals();
});
it('rejects a foreign QR before submitting any attendance', async () => {
  vi.stubGlobal('isSecureContext', true); Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
  const submit = vi.spyOn(api.attendance, 'centralCheckIn'); const stop = vi.fn();
  decodeFromConstraints.mockImplementation(async (_c, _v, callback) => { callback({ getText: () => 'https://foreign.example.test' }, null, { stop }); return { stop }; });
  render(<MemoryRouter initialEntries={['/student/check-in?session=7']}><StudentCheckInPage /></MemoryRouter>); fireEvent.click(screen.getByText('Start QR camera')); await screen.findByRole('alert'); expect(submit).not.toHaveBeenCalled(); vi.unstubAllGlobals();
});
it('reports camera permission denial and keeps PIN available', async () => {
  vi.stubGlobal('isSecureContext', true); Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
  decodeFromConstraints.mockRejectedValue(new DOMException('Denied', 'NotAllowedError'));
  wrap(<AttendanceCamera onDecoded={vi.fn()} />); fireEvent.click(screen.getByText('Start QR camera')); await screen.findByRole('alert'); expect(screen.getByRole('alert').textContent).toContain('denied'); vi.unstubAllGlobals();
});