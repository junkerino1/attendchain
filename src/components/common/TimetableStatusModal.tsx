import React, { useState } from 'react';
import { Alert, Button, Select, Tag } from 'antd';
import { Modal } from './Modal';
import { api } from '../../services/api';
import type { TimetableState, TimetableVersion } from '../../services/timetable';

export const TIMETABLE_STATES: { value: TimetableState; label: string }[] = [
  { value: 'draft', label: 'Draft' }, { value: 'active', label: 'Active' }, { value: 'archived', label: 'Archived' },
];
export const TimetableStateTag: React.FC<{ state: TimetableState }> = ({ state }) => (
  <Tag color={state === 'active' ? 'green' : state === 'archived' ? 'gold' : 'processing'} style={{
    margin: 0,
    width: 80,
    textAlign: 'center',
    borderRadius: 6,
    fontWeight: 500,
    ...(state === 'active' ? {
      color: '#389e0d',
      background: '#f6ffed',
      borderColor: '#b7eb8f',
    } : state === 'archived' ? {
      color: '#ad8b00',
      background: '#fffbe6',
      borderColor: '#ffe58f',
    } : {}),
  }}>
    {TIMETABLE_STATES.find((item) => item.value === state)?.label}
  </Tag>
);
export const TimetableStatusModal: React.FC<{
  timetable: TimetableVersion; onClose: () => void; onSaved: () => void;
}> = ({ timetable, onClose, onSaved }) => {
  const [state, setState] = useState(timetable.state);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const save = async () => {
    if (saving || state === timetable.state) return;
    setSaving(true); setError('');
    try { await api.updateTimetableState(timetable.id, state); onSaved(); }
    catch (err) { setError(err instanceof Error ? err.message : 'Could not change status.'); }
    finally { setSaving(false); }
  };
  return <Modal isOpen title="Change timetable status" subtitle={`Term ${timetable.term} · Version ${timetable.version}`}
    onClose={() => { if (!saving) onClose(); }}>
    <form onSubmit={(event) => { event.preventDefault(); void save(); }} className="space-y-5">
      <div><label htmlFor="version-status" className="block text-[14px] font-medium text-ink mb-2">Status</label>
        <Select id="version-status" aria-label="New timetable status" size="large" className="w-full" value={state}
          options={TIMETABLE_STATES} onChange={setState} disabled={saving} /></div>
      {error && <Alert type="error" showIcon title={error} />}
      <div className="flex justify-end gap-2 border-t border-line pt-4">
        <Button onClick={onClose} disabled={saving}>Cancel</Button>
        <Button type="primary" htmlType="submit" loading={saving} disabled={state === timetable.state}>Save status</Button>
      </div>
    </form>
  </Modal>;
};
