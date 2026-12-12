import { useState } from 'react';
import { captureBrowserLocation } from '../../services/attendanceDevice';
import { api } from '../../services/api';
import type { OpenAttendancePayload, Session } from '../../services/attendance';
import { Button } from '../common/Button';
import { TextField } from '../common/Field';
import { Badge } from '../common/Badge';
import { Notice } from './AttendanceCommon';

export function OpenAttendance({ session, onOpened }: { session: Session; onOpened: () => void }) {
  const location = session.class_location;
  const [lat, setLat] = useState(location?.latitude?.toString() ?? '');
  const [lng, setLng] = useState(location?.longitude?.toString() ?? '');
  const [radius, setRadius] = useState(location?.radius_meters?.toString() ?? '');
  const [changed, setChanged] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [locating, setLocating] = useState(false);
  const validate = () => {
    if (Boolean(lat.trim()) !== Boolean(lng.trim())) return 'Enter both latitude and longitude.';
    if (lat.trim() && (!Number.isFinite(Number(lat)) || Number(lat) < -90 || Number(lat) > 90)) return 'Latitude must be between -90 and 90.';
    if (lng.trim() && (!Number.isFinite(Number(lng)) || Number(lng) < -180 || Number(lng) > 180)) return 'Longitude must be between -180 and 180.';
    if (radius.trim() && (!Number.isInteger(Number(radius)) || Number(radius) < 1 || Number(radius) > 5000)) return 'Radius must be a whole number from 1 to 5000 metres.';
    return '';
  };
  async function open() {
    if (busy || locating) return;
    const validation = validate(); if (validation) { setError(validation); return; }
    const payload: OpenAttendancePayload = {};
    if (changed) { if (lat.trim() && lng.trim()) { payload.latitude = Number(lat); payload.longitude = Number(lng); } if (radius.trim()) payload.geofence_radius_meters = Number(radius); }
    setBusy(true); setError('');
    try { await api.attendance.open(session.session_id, payload); onOpened(); }
    catch (e) { const err = e as { message?: string; fieldErrors?: Record<string, string[]> }; setError([err.message, ...Object.values(err.fieldErrors ?? {}).flat()].filter(Boolean).join(' ') || 'Opening attendance failed.'); }
    finally { setBusy(false); }
  }
  async function currentLocation() {
    if (busy || locating) return;
    setLocating(true); setError('');
    try {
      const position = await captureBrowserLocation();
      if (!position) { setError('Unable to obtain your location. Enter coordinates manually or continue without an override.'); return; }
      setLat(String(position.latitude)); setLng(String(position.longitude)); setChanged(true);
    } finally { setLocating(false); }
  }
  return <div className="space-y-3">{location?.configured === false && <div className="flex flex-wrap items-center gap-2"><Badge variant="warning">Location unavailable</Badge><p className="text-sm text-ink-2">Venue coordinates not set — geofence checks will be skipped unless you set a class location below.</p></div>}
    <details><summary className="cursor-pointer text-sm font-medium">Optional class location</summary><div className="grid sm:grid-cols-3 gap-3 mt-3"><TextField label="Latitude" type="number" min="-90" max="90" disabled={busy || locating} step="any" value={lat} onChange={e => { setLat(e.target.value); setChanged(true); }} /><TextField label="Longitude" type="number" min="-180" max="180" disabled={busy || locating} step="any" value={lng} onChange={e => { setLng(e.target.value); setChanged(true); }} /><TextField label="Radius (metres)" disabled={busy || locating} type="number" min="1" max="5000" value={radius} onChange={e => { setRadius(e.target.value); setChanged(true); }} /></div><Button variant="secondary" loading={locating} disabled={busy || locating} onClick={() => void currentLocation()}>{locating ? 'Finding location…' : 'Use current location'}</Button></details>
    {error && <Notice error>{error}</Notice>}<Button loading={busy} disabled={busy || locating} onClick={() => void open()}>{busy ? 'Opening…' : 'Open attendance'}</Button>
  </div>;
}
