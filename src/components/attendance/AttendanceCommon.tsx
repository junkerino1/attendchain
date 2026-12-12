/** Author: LIM SHEREEN (2509846) | M2 presentation primitives using the existing design system. */
import React, { useState } from 'react';
import { Badge } from '../common/Badge';
import { Button } from '../common/Button';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { Modal } from '../common/Modal';
import { SelectField, TextField } from '../common/Field';
import { api } from '../../services/api';
import type { Filters, Pagination } from '../../services/attendance';
import { useAttendanceQuery } from '../../hooks/useAttendanceQuery';
export const label = (value?: string | null) => value ? value.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase()) : 'Not Recorded';
export const time = (value?: string | null) => value ? new Intl.DateTimeFormat('en-MY', { timeZone: 'Asia/Kuala_Lumpur', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';
export const rate = (value: number | null | undefined) => value == null ? 'No official data' : `${value}%`;
export const Status = ({ value }: { value?: string | null }) => <Badge variant={value === 'absent' ? 'danger' : value === 'late' || value === 'pending' ? 'warning' : value === 'present' || value === 'verified' ? 'success' : 'neutral'}>{label(value)}</Badge>;
export const Notice = ({ children, error = false }: { children: React.ReactNode; error?: boolean }) => <p role={error ? 'alert' : 'status'} className={`p-3 rounded-lg border text-sm ${error ? 'border-attention text-attention' : 'border-line text-ink-2'}`}>{children}</p>;
export const Pager = ({ pagination, onPage, busy = false }: { pagination?: Pagination; onPage: (page: number) => void; busy?: boolean }) => !pagination ? null : <nav aria-label="Attendance pagination" className="flex flex-wrap items-center justify-between gap-3 py-4">
  <span className="text-sm text-ink-2">{pagination.total} results · Page {pagination.current_page} of {Math.max(1, pagination.last_page)}</span>
  <div className="flex gap-2"><Button variant="secondary" disabled={busy || pagination.current_page <= 1} onClick={() => onPage(pagination.current_page - 1)}>Previous</Button><Button variant="secondary" disabled={busy || pagination.current_page >= pagination.last_page} onClick={() => onPage(pagination.current_page + 1)}>Next</Button></div>
</nav>;
export function RecordFilters({ filters, onChange }: { filters: Filters; onChange: (f: Filters) => void }) {
  const set = (key: string, value: string) => onChange({ ...filters, [key]: value, page: 1 });
  return <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
    <TextField label="Search records" value={filters.search ?? ''} placeholder="Student number, course or class code" onChange={e => set('search', e.target.value)} />
    <SelectField label="Outcome" value={filters.outcome ?? ''} onChange={e => set('outcome', e.target.value)}>{['', 'present', 'late', 'absent', 'excused', 'unresolved'].map(v => <option key={v} value={v}>{v ? label(v) : 'All outcomes'}</option>)}</SelectField>
    <SelectField label="Verification" value={filters.verification_status ?? ''} onChange={e => set('verification_status', e.target.value)}>{['', 'pending', 'verified'].map(v => <option key={v} value={v}>{v ? label(v) : 'All verification states'}</option>)}</SelectField>
    <SelectField label="Sort records" value={`${filters.sort ?? 'date'}:${filters.direction ?? 'desc'}`} onChange={e => { const [sort, direction] = e.target.value.split(':'); onChange({ ...filters, sort, direction, page: 1 }); }}>
      <option value="date:desc">Newest scheduled first</option><option value="date:asc">Oldest scheduled first</option><option value="student:asc">Student number order</option><option value="outcome:asc">Outcome</option>
    </SelectField>
    <TextField label="From date" type="date" value={filters.date_from ?? ''} onChange={e => set('date_from', e.target.value)} />
    <TextField label="To date" type="date" value={filters.date_to ?? ''} onChange={e => set('date_to', e.target.value)} />
  </div>;
}
export function HistoryDialog({ record, session, onClose }: { record?: number; session?: number; onClose: () => void }) {
  const [page, setPage] = useState(1);
  const result = useAttendanceQuery(`history:${record ?? session}:${page}`, signal => record ? api.attendance.changes(record, { page }, signal) : api.attendance.sessionChanges(session!, { page }, signal));
  return <Modal isOpen onClose={onClose} title={record ? `Attendance record ${record} history` : `Session ${session} history`} maxWidth="max-w-3xl">
    <p className="text-sm text-ink-2 mb-4">Attendance evidence is distinct from blockchain anchoring. Synthetic events are labelled demonstration data.</p>
    {result.loading && !result.data && <LoadingIndicator compact label="Loading history…" />}{result.error && <Notice error>{result.error}</Notice>}
    <LoadingOverlay spinning={result.loading && Boolean(result.data)} label="Loading history…">
      <ol className="space-y-4 max-h-[60vh] overflow-y-auto">{result.data?.changes.map(event => <li key={event.event_id} className="border border-line rounded-lg p-3 space-y-2 text-sm">
        <div className="flex flex-wrap justify-between gap-2"><strong>{label(event.event_type.replace('attendance.', ''))}</strong><span className="font-mono">{time(event.occurred_at)}</span></div>
        <p>Outcome: {label(event.before_values?.outcome as string | undefined)} → {label(event.after_values?.outcome as string | undefined)} · Verification: {label(event.before_values?.verification_status as string | undefined)} → {label(event.after_values?.verification_status as string | undefined)}</p>
        <p>Actor: {event.actor_type}{event.actor_user_id ? ` #${event.actor_user_id}` : ''} · Delivery: {label(event.audit_delivery_status)}</p>
        {event.reason && <p>{event.reason}</p>}{event.event_type.includes('.demo.') && <Badge>Demonstration event</Badge>}
        <p className="font-mono break-all text-ink-3">Event {event.event_id}</p>
      </li>)}</ol>
    </LoadingOverlay>{result.data?.changes.length === 0 && <Notice>No attendance changes recorded.</Notice>}
    <Pager pagination={result.data?.pagination} onPage={setPage} busy={result.loading} />
  </Modal>;
}