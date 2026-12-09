import React from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { api } from '../../src/services/api';
import { TutorCredentials } from '../../src/components/attendance/TutorCredentials';
import { credentials, session } from './fixtures';

const base = Date.parse('2026-12-09T00:00:00Z');
const iso = (ms: number) => new Date(ms).toISOString();
const makeSession = (id = 7, end = base + 120000) => ({ ...session, session_id: id, ends_at: iso(end), window: { ...session.window!, scheduled_ends_at: iso(end) } });
const makeCredentials = (server: number, expires: number, token = 'header.payload.signature') => ({ ...credentials(), server_time: iso(server), qr: { ...credentials().qr, token, expires_at: iso(expires), rotation_seconds: 30 } });
const flush = async () => { await act(async () => { await Promise.resolve(); }); };
const advance = async (ms: number) => { await act(async () => { await vi.advanceTimersByTimeAsync(ms); }); };
const visibility = async (hidden: boolean) => { Object.defineProperty(document, 'hidden', { configurable: true, value: hidden }); await act(async () => { document.dispatchEvent(new Event('visibilitychange')); }); };
beforeEach(() => { vi.useFakeTimers(); vi.setSystemTime(base); Object.defineProperty(document, 'hidden', { configurable: true, value: false }); });
afterEach(() => { cleanup(); vi.useRealTimers(); vi.restoreAllMocks(); Object.defineProperty(document, 'hidden', { configurable: true, value: false }); });

it('uses server skew and refreshes 4.5 seconds before expiry', async () => {
  const get = vi.spyOn(api.attendance, 'credentials').mockImplementation(async () => makeCredentials(Date.now() + 60000, Date.now() + 90000));
  render(<TutorCredentials session={makeSession(7, base + 180000)} onChanged={vi.fn()} />); await flush();
  expect(screen.getByRole('progressbar').getAttribute('aria-valuenow')).toBe('30');
  await advance(25499); expect(get).toHaveBeenCalledTimes(1);
  await advance(1); expect(get).toHaveBeenCalledTimes(2);
});
it('fetches the first token even when the projector clock is past class end', async () => {
  vi.setSystemTime(base + 3600000);
  const get = vi.spyOn(api.attendance, 'credentials').mockResolvedValue(makeCredentials(base, base + 30000));
  render(<TutorCredentials session={makeSession()} onChanged={vi.fn()} />); await flush();
  expect(get).toHaveBeenCalledOnce();
  expect(screen.getByRole('progressbar').getAttribute('aria-valuenow')).toBe('30');
  expect(screen.queryByText('Session ended.')).toBeNull();
});
it('pauses while hidden and immediately refreshes when visible', async () => {
  const get = vi.spyOn(api.attendance, 'credentials').mockImplementation(async () => makeCredentials(Date.now(), Date.now() + 30000));
  render(<TutorCredentials session={makeSession()} onChanged={vi.fn()} />); await flush();
  await visibility(true); await advance(30000); expect(get).toHaveBeenCalledTimes(1);
  await visibility(false); await flush(); expect(get).toHaveBeenCalledTimes(2);
});
it('does not poll a final token and shows session ended at class end', async () => {
  const get = vi.spyOn(api.attendance, 'credentials').mockResolvedValue(makeCredentials(base, base + 20000));
  render(<TutorCredentials session={makeSession(7, base + 20000)} onChanged={vi.fn()} />); await flush();
  await advance(20000); expect(get).toHaveBeenCalledTimes(1); expect(screen.getByText('Session ended.')).toBeTruthy();
});
it('ignores a stale response after session change and never overlaps a slow request', async () => {
  let resolveOld!: (value: ReturnType<typeof makeCredentials>) => void;
  const get = vi.spyOn(api.attendance, 'credentials').mockImplementation(id => id === 7 ? new Promise(resolve => { resolveOld = resolve; }) : Promise.resolve(makeCredentials(base, base + 30000, 'new.token.value')));
  const view = render(<TutorCredentials session={makeSession()} onChanged={vi.fn()} />); await flush();
  await advance(30000); expect(get).toHaveBeenCalledTimes(1);
  view.rerender(<TutorCredentials session={makeSession(8)} onChanged={vi.fn()} />); await flush(); expect(get).toHaveBeenCalledTimes(2);
  const svg = screen.getByTitle('Scan to record attendance').parentElement?.innerHTML;
  await act(async () => { resolveOld(makeCredentials(base, base + 30000, 'old.token.value')); });
  expect(screen.getByTitle('Scan to record attendance').parentElement?.innerHTML).toBe(svg); expect(screen.queryByText('Unavailable')).toBeNull();
});
it('hides the old token and resumes polling after failed regeneration, respecting retry delay', async () => {
  const get = vi.spyOn(api.attendance, 'credentials').mockImplementation(async () => makeCredentials(Date.now(), Date.now() + 30000));
  vi.spyOn(api.attendance, 'regenerate').mockRejectedValue(Object.assign(new Error('Rate limited'), { status: 429, retryAfterSeconds: 15 }));
  render(<TutorCredentials session={makeSession()} onChanged={vi.fn()} />); await flush();
  fireEvent.click(screen.getByText('Regenerate QR Now')); fireEvent.click(screen.getByText('Confirm regeneration')); await flush();
  expect(screen.queryByTitle('Scan to record attendance')).toBeNull();
  await visibility(true); await visibility(false); await advance(14999); expect(get).toHaveBeenCalledTimes(1);
  await advance(1); expect(get).toHaveBeenCalledTimes(2); expect(screen.getByTitle('Scan to record attendance')).toBeTruthy();
});
