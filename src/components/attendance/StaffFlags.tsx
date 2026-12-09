import { useState } from 'react';
import type { AttendanceRecord } from '../../services/attendance';
import { Button } from '../common/Button';
import { Badge } from '../common/Badge';
import { Modal } from '../common/Modal';

const labels: Record<string, string> = { duplicate_ip: 'Shared IP', outside_geofence: 'Outside geofence', location_missing: 'No GPS' };
const number = (value: unknown, digits?: number) => typeof value === 'number' && Number.isFinite(value) ? (digits === undefined ? String(value) : value.toFixed(digits)) : 'Unavailable';
export function FlagFilter({ flagged, onChange }: { flagged: boolean; onChange: (value: boolean) => void }) {
  return <label className="inline-flex min-h-11 items-center gap-2 text-sm my-3"><input className="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" type="checkbox" checked={flagged} onChange={e => onChange(e.target.checked)} /> Flagged only</label>;
}
export function StaffFlags({ record, peers = [] }: { record: AttendanceRecord; peers?: AttendanceRecord[] }) {
  const [open, setOpen] = useState(false);
  const details = record.flag_details;
  const location = record.check_in_location;
  const peerIds = Array.isArray(details?.duplicate_ip?.peer_student_ids) ? details.duplicate_ip.peer_student_ids : [];
  const roster = Array.isArray(peers) ? peers : [];
  return <>
    <div className="flex flex-wrap items-center gap-2">{record.is_flagged && Array.isArray(record.flag_reasons) && record.flag_reasons.filter(reason => typeof reason === 'string').map(reason => <button type="button" className="min-h-11 rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus" key={reason} onClick={() => setOpen(true)}><Badge variant="warning">{labels[reason] ?? reason}</Badge></button>)}<Button variant="ghost" onClick={() => setOpen(true)}>Check-in details</Button></div>
    <Modal isOpen={open} onClose={() => setOpen(false)} title="Check-in details">
      <div className="space-y-3 text-sm"><p><strong>{record.student_name ?? `Student #${record.student_id}`}</strong> · <span className="font-mono tabular-nums">{record.student_number}</span></p><p>Client IP: <span className="font-mono tabular-nums">{record.check_in_ip ?? 'Unavailable'}</span></p>
        {details?.duplicate_ip && <div><p>Shared by {number(details.duplicate_ip.shared_count)} students on IP <span className="font-mono tabular-nums">{details.duplicate_ip.ip ?? 'Unavailable'}</span></p><p>Peers: {peerIds.map(id => { const peer = roster.find(p => p.student_id === id); return peer ? `${peer.student_name ?? `Student #${id}`} (${peer.student_number ?? id})` : `Student #${id}`; }).join(', ') || 'None listed'}</p></div>}
        {details?.outside_geofence && <div><p>Distance: <span className="font-mono tabular-nums">{number(details.outside_geofence.distance_meters, 1)} m</span> · Allowed: <span className="font-mono tabular-nums">{number(details.outside_geofence.allowed_radius_meters)} m</span></p><p>Class coordinates: <span className="font-mono tabular-nums">{number(details.outside_geofence.class_latitude)}, {number(details.outside_geofence.class_longitude)}</span></p></div>}
        {details?.location_missing && <p>Student checked in without sharing GPS coordinates while class geofence (<span className="font-mono tabular-nums">{number(details.location_missing.allowed_radius_meters)} m</span>) is active.</p>}
        <p>Student location: <span className="font-mono tabular-nums">{location ? `${number(location.latitude)}, ${number(location.longitude)}${location.accuracy_meters != null ? ` (±${number(location.accuracy_meters)} m)` : ''}` : 'Unavailable'}</span></p><p>Distance from class: <span className="font-mono tabular-nums">{record.distance_from_class_meters != null ? `${number(record.distance_from_class_meters, 1)} m` : 'Unavailable'}</span></p>
      </div>
    </Modal>
  </>;
}
