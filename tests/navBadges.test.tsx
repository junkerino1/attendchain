// @vitest-environment jsdom
import React from 'react';
import { act, cleanup, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useNavBadges } from '../src/components/layout/useNavBadges';

const mocks = vi.hoisted(() => ({
  auth: { user: null as null | { email: string } },
  api: { getLeaves: vi.fn(), getReplacements: vi.fn(), getAnalytics: vi.fn(), getNotifications: vi.fn() },
}));
vi.mock('../src/services/api', () => ({ api: mocks.api }));
vi.mock('../src/context/AuthContext', () => ({ useAuth: () => mocks.auth }));
let accountNumber = 0;
function Probe({ name, role = 'admin' }: { name: string; role?: string }) {
  const badges = useNavBadges(role);
  return <output data-testid={name}>{JSON.stringify(badges)}</output>;
}
const pair = () => <><Probe name="desktop" /><Probe name="mobile" /></>;
beforeEach(() => {
  vi.clearAllMocks();
  mocks.auth.user = { email: `admin${++accountNumber}@example.test` };
  mocks.api.getLeaves.mockResolvedValue([{ status: 'Pending' }]);
  mocks.api.getReplacements.mockResolvedValue([{ status: 'Pending Approval' }]);
  mocks.api.getAnalytics.mockResolvedValue({ critical_low_attendance_students: [] });
  mocks.api.getNotifications.mockResolvedValue([{ is_read: false }]);
});
afterEach(cleanup);

describe('navigation badge hook', () => {
  it('shares one request between desktop and mobile and caches route remounts', async () => {
    const view = render(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toContain('"approvals":2'));
    expect(screen.getByTestId('mobile').textContent).toContain('"unread":1');
    view.unmount();
    render(pair());
    await waitFor(() => expect(screen.getByTestId('mobile').textContent).toContain('"approvals":2'));
    expect(mocks.api.getLeaves).toHaveBeenCalledTimes(1);
    expect(mocks.api.getReplacements).toHaveBeenCalledTimes(1);
  });
  it('does not reload leaves and replacements for notification update bursts', async () => {
    render(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toContain('"unread":1'));
    mocks.api.getNotifications.mockResolvedValue([]);
    await act(async () => {
      for (let i = 0; i < 20; i++) window.dispatchEvent(new Event('notifications-updated'));
    });
    await waitFor(() => expect(screen.getByTestId('mobile').textContent).toContain('"unread":0'));
    expect(mocks.api.getLeaves).toHaveBeenCalledTimes(1);
    expect(mocks.api.getReplacements).toHaveBeenCalledTimes(1);
    expect(mocks.api.getNotifications).toHaveBeenCalledTimes(2);
  });
  it('refreshes approvals after mutations and coalesces both navigation listeners', async () => {
    render(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toContain('"approvals":2'));
    mocks.api.getLeaves.mockResolvedValue([]);
    mocks.api.getReplacements.mockResolvedValue([]);
    await act(async () => { window.dispatchEvent(new Event('approvals-updated')); });
    await waitFor(() => expect(screen.getByTestId('mobile').textContent).toContain('"approvals":0'));
    expect(mocks.api.getLeaves).toHaveBeenCalledTimes(2);
    expect(mocks.api.getReplacements).toHaveBeenCalledTimes(2);
  });
  it('clears badges on logout and keeps different accounts separate', async () => {
    const view = render(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toContain('"approvals":2'));
    mocks.auth.user = null;
    view.rerender(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toBe('{}'));
    expect(mocks.api.getLeaves).toHaveBeenCalledTimes(1);
    mocks.auth.user = { email: `other${accountNumber}@example.test` };
    mocks.api.getLeaves.mockResolvedValue([]);
    mocks.api.getReplacements.mockResolvedValue([]);
    view.rerender(pair());
    await waitFor(() => expect(screen.getByTestId('desktop').textContent).toContain('"approvals":0'));
    expect(mocks.api.getLeaves).toHaveBeenCalledTimes(2);
  });
});
