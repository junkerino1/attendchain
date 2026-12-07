/** Author: LIM SHEREEN (2509846) | Phase 7 central tabs and backend-identified session regressions. */
import React from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { api } from '../../src/services/api';
import { StudentCheckInPage } from '../../src/pages/student/StudentCheckInPage';
import { record } from './fixtures';
vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: { children: React.ReactNode }) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: { children: React.ReactNode }) => <section>{children}</section> }));
const scanner = vi.hoisted(() => ({ stop: vi.fn(), decode: vi.fn(), image: vi.fn() }));
vi.mock('@zxing/browser', () => ({ BrowserQRCodeReader: class { decodeFromConstraints = scanner.decode; decodeFromImageUrl = scanner.image; } }));
let decoded: (result: { getText: () => string }, error: null, controls: { stop: () => void }) => void;
const payload = JSON.stringify({ type: 'attendchain.attendance.v1', session_id: 999, credential: 'isolated-credential' });
const result = { record, session: { session_id: 7, course_code: 'FIX101', course_name: 'Actual backend course', class_code: 'FIXC', session_date: '2026-12-06', starts_at: '2026-12-06T02:00:00Z', ends_at: '2026-12-06T04:00:00Z' } };
function mount() { return render(<MemoryRouter><StudentCheckInPage /></MemoryRouter>); }
beforeEach(() => {
  vi.stubGlobal('isSecureContext', true);Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } });
  scanner.decode.mockImplementation(async (_constraints, _video, callback) => { decoded = callback; return { stop: scanner.stop }; });
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });
it('defaults to QR alone without any session/term/course selection', () => {
  mount();expect(screen.getByRole('tab', { name: 'QR Check-In' }).getAttribute('aria-selected')).toBe('true');
  expect(screen.getByLabelText('QR image')).toBeDefined();expect(screen.queryByLabelText('Six-digit attendance PIN')).toBeNull();expect(screen.queryByText('Class sessions')).toBeNull();expect(screen.queryByLabelText('Academic term')).toBeNull();
  expect((screen.getByText('Start QR camera') as HTMLButtonElement).disabled).toBe(false);
});
it('sends a leading-zero PIN without a selected session and displays the backend session', async () => {
  const submit=vi.spyOn(api.attendance,'centralCheckIn').mockResolvedValue(result);mount();fireEvent.click(screen.getByRole('tab',{name:'PIN Check-In'}));
  expect(screen.queryByLabelText('QR image')).toBeNull();fireEvent.change(screen.getByLabelText('Six-digit attendance PIN'),{target:{value:'001234'}});fireEvent.click(screen.getByText('Check In'));
  await screen.findByText('Attendance recorded');expect(submit).toHaveBeenCalledWith('pin','001234');expect(screen.getByText(/Actual backend course/)).toBeDefined();
  expect(screen.getByRole('link',{name:'View Attendance History'}).getAttribute('href')).toBe('/student/attendance?tab=history');expect(screen.getByText('Pending')).toBeDefined();
});
it('submits only the decoded credential; backend identifies the session even when envelope hints differ', async () => {
  const submit=vi.spyOn(api.attendance,'centralCheckIn').mockResolvedValue(result);mount();fireEvent.click(screen.getByText('Start QR camera'));await waitFor(()=>expect(scanner.decode).toHaveBeenCalled());
  act(()=>{decoded({getText:()=>payload},null,{stop:scanner.stop});decoded({getText:()=>payload},null,{stop:scanner.stop});});await screen.findByText('Attendance recorded');expect(submit).toHaveBeenCalledOnce();expect(submit).toHaveBeenCalledWith('qr','isolated-credential');
});
it('releases active scanner resources when changing tabs or leaving the page', async () => {
  const r=mount();fireEvent.click(screen.getByText('Start QR camera'));await waitFor(()=>expect(scanner.decode).toHaveBeenCalled());fireEvent.click(screen.getByRole('tab',{name:'PIN Check-In'}));expect(scanner.stop).toHaveBeenCalled();
  fireEvent.click(screen.getByRole('tab',{name:'QR Check-In'}));fireEvent.click(screen.getByText('Start QR camera'));await waitFor(()=>expect(scanner.decode).toHaveBeenCalledTimes(2));r.unmount();expect(scanner.stop.mock.calls.length).toBeGreaterThanOrEqual(2);
});
it.each(['Invalid PIN or no matching active attendance session.',"This PIN matches more than one eligible attendance session. Please scan your tutor's QR code instead.",'PIN attempt limit reached.','Attendance is already recorded.'])('shows server failure without success: %s', async message => {
  vi.spyOn(api.attendance,'centralCheckIn').mockRejectedValue(new Error(message));mount();fireEvent.click(screen.getByRole('tab',{name:'PIN Check-In'}));fireEvent.change(screen.getByLabelText('Six-digit attendance PIN'),{target:{value:'123456'}});fireEvent.click(screen.getByText('Check In'));expect((await screen.findByRole('alert')).textContent).toContain(message);expect(screen.queryByText('Attendance recorded')).toBeNull();
});
it('ignores stale responses after a method switch and prevents overlapping submissions', async () => {
  let resolve!:(v:typeof result)=>void;const submit=vi.spyOn(api.attendance,'centralCheckIn').mockImplementation(()=>new Promise(success=>{resolve=success;}));mount();fireEvent.click(screen.getByRole('tab',{name:'PIN Check-In'}));fireEvent.change(screen.getByLabelText('Six-digit attendance PIN'),{target:{value:'123456'}});fireEvent.click(screen.getByText('Check In'));fireEvent.click(screen.getByText('Checking in…'));expect(submit).toHaveBeenCalledOnce();fireEvent.click(screen.getByRole('tab',{name:'QR Check-In'}));await act(async()=>resolve(result));expect(screen.queryByText('Attendance recorded')).toBeNull();
});
it('keeps image decoding wired to central QR submission and clears errors between methods', async () => {
  vi.stubGlobal('URL',Object.assign(URL,{createObjectURL:vi.fn(()=>'blob:isolated'),revokeObjectURL:vi.fn()}));scanner.image.mockResolvedValue({getText:()=>payload});const submit=vi.spyOn(api.attendance,'centralCheckIn').mockRejectedValue(new Error('Expired QR credential.'));mount();fireEvent.change(screen.getByLabelText('QR image'),{target:{files:[new File(['x'],'qr.png',{type:'image/png'})]}});await screen.findByRole('alert');expect(submit).toHaveBeenCalledWith('qr','isolated-credential');fireEvent.click(screen.getByRole('tab',{name:'PIN Check-In'}));expect(screen.queryByRole('alert')).toBeNull();
});
