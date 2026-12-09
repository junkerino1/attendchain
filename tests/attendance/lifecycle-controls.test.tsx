/** Author: LIM SHEREEN (2509846) | M2 polling, expiry and confirmed action regressions. */
import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, renderHook, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { api } from '../../src/services/api';
import { useAttendanceQuery } from '../../src/hooks/useAttendanceQuery';
import { AttendanceActionDialog } from '../../src/components/attendance/AttendanceActionDialog';
import { TutorCredentials } from '../../src/components/attendance/TutorCredentials';
import { credentials, record, session } from './fixtures';
afterEach(() => { cleanup(); vi.useRealTimers(); vi.restoreAllMocks(); });
it('aborts a stale request and stops polling after unmount', async () => {
  vi.useFakeTimers(); let signal: AbortSignal | undefined;
  const loader = vi.fn((s: AbortSignal) => { signal = s; return Promise.resolve('server evidence'); });
  const result = renderHook(() => useAttendanceQuery('one', loader, 1000));
  await act(async () => { await vi.advanceTimersByTimeAsync(200); });
  expect(result.result.current.data).toBe('server evidence'); expect(loader).toHaveBeenCalledTimes(1);
  result.unmount(); expect(signal?.aborted).toBe(true);
  await act(async () => { await vi.advanceTimersByTimeAsync(5000); }); expect(loader).toHaveBeenCalledTimes(1);
});
it('does not overlap requests when a poll is slow', async () => {
  vi.useFakeTimers(); const loader = vi.fn(() => new Promise<string>(() => {}));
  const result = renderHook(() => useAttendanceQuery('slow', loader, 1000));
  await act(async () => { await vi.advanceTimersByTimeAsync(5000); }); expect(loader).toHaveBeenCalledTimes(1); result.unmount();
});
it('hides expired credentials and cleans its rotation timer', async () => {
  vi.useFakeTimers(); const value = credentials(); value.qr.expires_at = new Date(Date.now() + 1000).toISOString(); value.pin_expires_at = value.qr.expires_at;
  const request = vi.spyOn(api.attendance, 'credentials').mockResolvedValue(value);
  const result = render(<TutorCredentials session={{ ...session, ends_at: new Date(Date.now() + 60000).toISOString(), window: { ...session.window!, scheduled_ends_at: new Date(Date.now() + 60000).toISOString() } }} onChanged={vi.fn()} />);
  await act(async () => { await vi.advanceTimersByTimeAsync(1); }); expect(screen.getByTitle('Scan to record attendance')).toBeTruthy(); expect(screen.queryByText('001234')).toBeNull();
  await act(async () => { await vi.advanceTimersByTimeAsync(1000); }); expect(screen.queryByTitle('Scan to record attendance')).toBeNull();
  result.unmount(); const calls = request.mock.calls.length; await act(async () => { await vi.advanceTimersByTimeAsync(60000); }); expect(request).toHaveBeenCalledTimes(calls);
});
it.each(['close', 'finalize', 'review'] as const)('submits %s only with the required reason', async action => {
  const method = vi.spyOn(api.attendance, action).mockResolvedValue(session.window!); const done = vi.fn();
  render(<MemoryRouter><AttendanceActionDialog action={action} session={session} onDone={done} onClose={vi.fn()} /></MemoryRouter>);
  fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Reviewed actual attendance evidence.' } }); fireEvent.click(screen.getByText('Confirm attendance action'));
  await waitFor(() => expect(method).toHaveBeenCalledWith(7, 'Reviewed actual attendance evidence.')); expect(done).toHaveBeenCalledOnce();
});
it('uses the selected record for individual verification', async () => {
  const verify = vi.spyOn(api.attendance, 'verify').mockResolvedValue({ records: [record] });
  render(<MemoryRouter><AttendanceActionDialog action="verify" session={session} record={record} onDone={vi.fn()} onClose={vi.fn()} /></MemoryRouter>);
  fireEvent.click(screen.getByText('Confirm attendance action')); await waitFor(() => expect(verify).toHaveBeenCalledWith(record.id));
});
it('validates cancellation reason and locks absent for finalized sessions', async () => {
  const cancel = vi.spyOn(api.attendance, 'cancel').mockResolvedValue(record);
  const finalized = { ...session, window: { ...session.window!, finalized_at: '2026-12-06T04:00:00Z' } };
  render(<AttendanceActionDialog action="cancel" session={finalized} record={record} onDone={vi.fn()} onClose={vi.fn()} />);
  const absent = screen.getByLabelText('Mark as absent') as HTMLInputElement;
  expect(absent.checked).toBe(true); expect(absent.disabled).toBe(true);
  fireEvent.change(screen.getByLabelText('Reason'), { target: { value: '1234567890' } });
  expect((screen.getByText('Confirm attendance action') as HTMLButtonElement).disabled).toBe(true);
  fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Student was not present' } });
  fireEvent.click(screen.getByText('Confirm attendance action'));
  await waitFor(() => expect(cancel).toHaveBeenCalledWith(record.id, 'Student was not present', record.version, true));
});
it('refreshes both sources on a cancellation conflict', async () => {
  vi.spyOn(api.attendance, 'cancel').mockRejectedValue(Object.assign(new Error('Conflict'), { status: 409 }));
  const refresh = vi.fn();
  render(<AttendanceActionDialog action="cancel" session={session} record={record} onDone={vi.fn()} onClose={vi.fn()} onConflict={refresh} />);
  fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Student was not present' } });
  fireEvent.click(screen.getByText('Confirm attendance action'));
  await waitFor(() => expect(refresh).toHaveBeenCalledOnce());
  expect(screen.getByText(/updated elsewhere/)).toBeTruthy();
});
