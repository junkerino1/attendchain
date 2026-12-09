import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { StudentCheckInPage } from '../../src/pages/student/StudentCheckInPage';
import { api } from '../../src/services/api';
import { captureBrowserLocation, formatCheckInError } from '../../src/services/attendanceDevice';

vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: { children: React.ReactNode }) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: { children: React.ReactNode }) => <section>{children}</section> }));
vi.mock('../../src/components/attendance/AttendanceCamera', () => ({ AttendanceCamera: ({ onDecoded, disabled }: { onDecoded: (value: string) => void; disabled: boolean }) => <button disabled={disabled} onClick={() => onDecoded('token')}>Scan</button> }));
vi.mock('../../src/services/attendance', async importOriginal => ({ ...(await importOriginal<typeof import('../../src/services/attendance')>()), decodeAttendanceQr: () => ({ credential: 'token' }) }));

const mount = () => render(<MemoryRouter><StudentCheckInPage /></MemoryRouter>);
beforeEach(() => {
  Object.defineProperty(navigator, 'userAgent', { configurable: true, value: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile Safari' });
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: vi.fn() } });
});
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

describe('student check-in', () => {
  it('submits immediately if the initial location request is still pending', async () => {
    const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code: 'ALREADY_RECORDED' }));
    mount();
    expect(navigator.geolocation.getCurrentPosition).toHaveBeenCalledOnce();
    fireEvent.click(screen.getByText('Scan'));
    await waitFor(() => expect(submit).toHaveBeenCalledWith('qr', 'token', null));
    expect((screen.getByText('Scan') as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText(/already been recorded/)).toBeTruthy();
    expect(screen.queryByRole('textbox')).toBeNull();
    expect(document.querySelector('input[type=file]')).toBeNull();
  });

  it('sends a captured location, and silently omits it when denied', async () => {
    let success!: PositionCallback;
    Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: vi.fn((cb: PositionCallback) => { success = cb; }) } });
    const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code: 'INVALID_QR' }));
    mount();
    await act(async () => success({ coords: { latitude: 3.2, longitude: 101.7, accuracy: 12.345 } } as GeolocationPosition));
    fireEvent.click(screen.getByText('Scan'));
    await waitFor(() => expect(submit).toHaveBeenCalledWith('qr', 'token', { latitude: 3.2, longitude: 101.7, location_accuracy_meters: 12.35 }));
    Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: (_ok: PositionCallback, fail: PositionErrorCallback) => fail({} as GeolocationPositionError) } });
    await expect(captureBrowserLocation()).resolves.toBeNull();
  });

  it('blocks desktop before presenting the scanner', () => {
    Object.defineProperty(navigator, 'userAgent', { configurable: true, value: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' });
    mount();
    expect(screen.getByText('Open on Your Mobile Phone')).toBeTruthy();
    expect(screen.queryByText('Scan')).toBeNull();
    expect(navigator.geolocation.getCurrentPosition).not.toHaveBeenCalled();
  });

  it('allows an immediate rescan after an expired credential', async () => {
    const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code: 'EXPIRED_CREDENTIAL' }));
    mount(); fireEvent.click(screen.getByText('Scan'));
    await screen.findByText(/expired/);
    expect((screen.getByText('Scan') as HTMLButtonElement).disabled).toBe(false);
    fireEvent.click(screen.getByText('Scan'));
    await waitFor(() => expect(submit).toHaveBeenCalledTimes(2));
  });

  it('shows the phone-only screen when the server rejects the device', async () => {
    vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code: 'MOBILE_DEVICE_REQUIRED' }));
    mount(); fireEvent.click(screen.getByText('Scan'));
    await screen.findByText('Open on Your Mobile Phone');
    expect(screen.queryByText('Scan')).toBeNull();
  });

  it('submits without location after a denied GPS request', async () => {
    Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: (_ok: PositionCallback, fail: PositionErrorCallback) => fail({} as GeolocationPositionError) } });
    const submit = vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code: 'INVALID_QR' }));
    mount(); fireEvent.click(screen.getByText('Scan'));
    await waitFor(() => expect(submit).toHaveBeenCalledWith('qr', 'token', null));
    expect(screen.queryByText(/location.*denied/i)).toBeNull();
  });

  it.each(['ATTENDANCE_NOT_OPEN', 'SERVICE_UNAVAILABLE'])('offers an explicit retry for %s', async code => {
    vi.spyOn(api.attendance, 'centralCheckIn').mockRejectedValue(Object.assign(new Error(), { code }));
    mount(); fireEvent.click(screen.getByText('Scan'));
    const retry = await screen.findByText('Try Again');
    fireEvent.click(retry);
    expect(screen.queryByText('Try Again')).toBeNull();
  });

  it('maps structured errors before status and validates malformed requests', () => {
    expect(formatCheckInError({ code: 'EXPIRED_CREDENTIAL', status: 422 }).action).toBe('rescan');
    expect(formatCheckInError({ code: 'RATE_LIMIT_EXCEEDED', retryAfterSeconds: 7 }).retryAfterSeconds).toBe(7);
    expect(formatCheckInError({ status: 422, message: 'internal fields' }).message).not.toContain('internal');
  });
});
