import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { api } from '../../src/services/api';
import { OpenAttendance } from '../../src/components/attendance/OpenAttendance';
import { StaffFlags } from '../../src/components/attendance/StaffFlags';
import { record, session } from './fixtures';

afterEach(() => { cleanup(); vi.restoreAllMocks(); });
it('warns when venue coordinates are missing and opens without an override', async () => {
  const open = vi.spyOn(api.attendance, 'open').mockResolvedValue(session.window!);
  render(<OpenAttendance session={{ ...session, class_location: { configured: false, latitude: null, longitude: null, radius_meters: 50 } }} onOpened={vi.fn()} />);
  expect(screen.getByText(/Venue coordinates not set/)).toBeTruthy();
  fireEvent.click(screen.getByText('Open attendance'));
  await waitFor(() => expect(open).toHaveBeenCalledWith(session.session_id, {}));
});
it('rejects unpaired coordinates before opening attendance', () => {
  const open = vi.spyOn(api.attendance, 'open');
  render(<OpenAttendance session={session} onOpened={vi.fn()} />);
  fireEvent.change(screen.getByLabelText('Latitude'), { target: { value: '3.1' } });
  fireEvent.click(screen.getByText('Open attendance'));
  expect(screen.getByText('Enter both latitude and longitude.')).toBeTruthy();
  expect(open).not.toHaveBeenCalled();
});
it('handles malformed flag details and resolves loaded peers', () => {
  const flagged = { ...record, is_flagged: true, flag_reasons: ['duplicate_ip' as const], distance_from_class_meters: 'bad' as unknown as number, flag_details: { duplicate_ip: { ip: '127.0.0.1', shared_count: 2, peer_student_ids: [4] }, outside_geofence: { distance_meters: null as unknown as number, allowed_radius_meters: 50, student_latitude: 0, student_longitude: 0, class_latitude: 1, class_longitude: 2 } } };
  render(<StaffFlags record={flagged} peers={[{ ...record, student_id: 4, student_name: 'Peer', student_number: 'S4' }]} />);
  fireEvent.click(screen.getByText('Shared IP'));
  expect(screen.getByText(/Peer \(S4\)/)).toBeTruthy();
  expect(screen.getAllByText(/Unavailable/).length).toBeGreaterThan(0);
});
