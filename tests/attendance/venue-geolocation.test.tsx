import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { VenueActionPage } from '../../src/pages/admin/VenueActionPage';
import { api } from '../../src/services/api';
import { parseVenueList, parseVenueRecord, type VenueRecord } from '../../src/services/venues';

vi.mock('../../src/components/layout/AppLayout', () => ({ AppLayout: ({ children }: { children: React.ReactNode }) => <main>{children}</main> }));
vi.mock('../../src/components/layout/Page', () => ({ Page: ({ children }: { children: React.ReactNode }) => <section>{children}</section> }));
vi.mock('../../src/components/common/AcademicSurface', () => ({ AcademicSurface: ({ children }: { children: React.ReactNode }) => <>{children}</> }));
vi.mock('../../src/context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'admin@example.test', role: 'admin' } }) }));
vi.mock('../../src/context/ToastContext', () => ({ useToast: () => ({ showToast: vi.fn() }) }));
vi.mock('../../src/pages/ServicesPage', () => ({ ServicesPage: () => null }));
vi.mock('../../src/components/common/Field', () => ({
  TextField: ({ label, hint, error, wrapperClassName: _wrapper, ...props }: { label: string; hint?: string; error?: string }) => <label>{label}<input aria-label={label} {...props} />{error && <span role="alert">{error}</span>}{hint && <span>{hint}</span>}</label>,
  SelectField: ({ label, error, children, ...props }: { label: string; error?: string; children: React.ReactNode }) => <label>{label}<select aria-label={label} {...props}>{children}</select>{error && <span role="alert">{error}</span>}</label>,
  FormActions: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

const venue: VenueRecord = { id: 12, code: 'A201', venue_type: 'classroom', capacity: 40, access_type: 'all', availability_status: 'available', unavailabilities: [], latitude: 3.2155, longitude: 101.7285, geofence_radius_meters: 65 };
function form(create = true) {
  return render(<MemoryRouter initialEntries={[create ? '/admin/venues/new' : '/admin/venues/12/edit']}><Routes>
    <Route path="/admin/venues/new" element={<VenueActionPage create />} />
    <Route path="/admin/venues/:venueId/edit" element={<VenueActionPage />} />
    <Route path="/admin/venues" element={<p>Venue directory</p>} />
  </Routes></MemoryRouter>);
}
beforeEach(() => {
  vi.spyOn(api, 'getVenue').mockResolvedValue(venue);
  vi.spyOn(api, 'createVenue').mockResolvedValue(venue);
  vi.spyOn(api, 'updateVenue').mockResolvedValue(venue);
});
afterEach(() => { cleanup(); vi.restoreAllMocks(); });

describe('venue geolocation integration', () => {
  it('blocks unpaired coordinates and invalid radius before saving', async () => {
    form();
    fireEvent.change(screen.getByLabelText('Venue code'), { target: { value: 'A201' } });
    fireEvent.change(screen.getByLabelText('Latitude'), { target: { value: '3.2' } });
    fireEvent.change(screen.getByLabelText('Geofence radius (meters)'), { target: { value: '5001' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create venue', exact: true }));
    expect(await screen.findByText('Both latitude and longitude must be provided together.')).toBeDefined();
    expect(screen.getByText('Geofence radius must be a whole number between 1 and 5000 meters.')).toBeDefined();
    expect(api.createVenue).not.toHaveBeenCalled();
  });
  it('sends paired coordinates and a bounded radius on create', async () => {
    form();
    for (const [label, value] of [['Venue code', 'A201'], ['Latitude', '3.2155'], ['Longitude', '101.7285'], ['Geofence radius (meters)', '65']]) {
      fireEvent.change(screen.getByLabelText(label), { target: { value } });
    }
    fireEvent.click(screen.getByRole('button', { name: 'Create venue', exact: true }));
    await waitFor(() => expect(api.createVenue).toHaveBeenCalledWith({ code: 'A201', venue_type: 'classroom', capacity: 40, access_type: 'all', latitude: 3.2155, longitude: 101.7285, geofence_radius_meters: 65 }));
    await screen.findByText('Venue directory');
  });
  it('loads venue detail and sends explicit nulls when saved coordinates are cleared', async () => {
    form(false);
    await screen.findByDisplayValue('3.2155');
    expect(api.getVenue).toHaveBeenCalledWith(12, expect.any(AbortSignal));
    fireEvent.click(screen.getByRole('button', { name: 'Clear coordinates' }));
    fireEvent.change(screen.getByLabelText('Geofence radius (meters)'), { target: { value: '' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(api.updateVenue).toHaveBeenCalledWith({ code: 'A201', venue_type: 'classroom', capacity: 40, access_type: 'all', latitude: null, longitude: null, geofence_radius_meters: null }));
  });
  it('keeps the form open with backend geolocation validation at the input', async () => {
    vi.mocked(api.createVenue).mockRejectedValue(Object.assign(new Error('Invalid input.'), { status: 422, fieldErrors: { latitude: ['The latitude is invalid.'] } }));
    form();
    fireEvent.change(screen.getByLabelText('Venue code'), { target: { value: 'A201' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create venue', exact: true }));
    await screen.findByText('The latitude is invalid.');
    expect(screen.queryByText('Venue directory')).toBeNull();
  });
});

describe('venue response contract', () => {
  it('accepts optional availability metadata and nullable closure reasons', () => {
    const { unavailabilities: _closures, availability_status: _status, ...minimal } = venue;
    expect(parseVenueList({ success: true, data: { venues: [minimal] } })[0]).toEqual({ ...minimal, unavailabilities: [], availability_status: 'available' });
    expect(parseVenueRecord({ ...venue, unavailabilities: [{ id: 1, start_at: '2026-12-09', end_at: '2026-12-10', reason: null, status: 'upcoming' }] }).unavailabilities[0].reason).toBe('');
  });
  it('rejects malformed telemetry instead of rendering an invalid venue pin', () => {
    for (const change of [{ latitude: 91 }, { longitude: -181 }, { geofence_radius_meters: 5001 }, { unavailabilities: null }]) {
      expect(() => parseVenueRecord({ ...venue, ...change })).toThrow('invalid');
    }
  });
});
