/** Author: LIM SHEREEN (2509846) | Central QR/PIN submission; session identity is resolved by the backend. */
import { useEffect, useRef, useState } from 'react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { TextField } from '../../components/common/Field';
import { AttendanceCamera } from '../../components/attendance/AttendanceCamera';
import { Notice, Status, time } from '../../components/attendance/AttendanceCommon';
import { api } from '../../services/api';
import { decodeAttendanceQr, type CentralResult } from '../../services/attendance';
export const StudentCheckInPage = () => {
  const [method, setMethod] = useState<'qr' | 'pin'>('qr');
  const [pin, setPin] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const pending = useRef(false); const generation = useRef(0); const alive = useRef(true);
  const context = useRef(method);
  if (context.current !== method) { generation.current++; context.current = method; }
  useEffect(() => { alive.current = true; return () => { alive.current = false; generation.current++; }; }, []);
  const [receipt, setReceipt] = useState<CentralResult | null>(null);
  function changeMethod(next: 'qr' | 'pin') { if (next === method) return; generation.current++; setError(''); setMethod(next); }
  async function submit(selectedMethod: 'qr' | 'pin', credential: string) {
    if (pending.current) return;
    const gen = generation.current;
    pending.current = true; setBusy(true); setError('');
    try {
      const result = await api.attendance.centralCheckIn(selectedMethod, credential);
      if (!alive.current || gen !== generation.current) return;
      setReceipt(result); setPin('');
    } catch (e) { if (alive.current && gen === generation.current) setError(e instanceof Error ? e.message : 'Check-in failed. Check the current window and retry safely.'); }
    finally { pending.current = false; if (alive.current) setBusy(false); }
  }
  function scan(text: string) {
    if (context.current !== 'qr' || pending.current) return;
    try {
      const payload = decodeAttendanceQr(text);
      void submit('qr', payload.credential);
    } catch (e) { setError(e instanceof Error ? e.message : 'Invalid QR code.'); }
  }
  const unavailable = busy || receipt !== null;
  return <AppLayout heading="Check in"><Page title="Record your attendance" actions={<Button href="/student/attendance" variant="secondary">My attendance</Button>}>
    <Card title="Attendance Check-In">
      <div className="segmented-bar w-full sm:w-auto my-4" role="tablist" aria-label="Attendance check-in method">
        {(['qr', 'pin'] as const).map(value => <button key={value} type="button" role="tab" id={`attendance-tab-${value}`} aria-controls={`attendance-panel-${value}`} aria-selected={method === value} tabIndex={method === value ? 0 : -1}
          className={`segmented-item flex-1 min-h-11 ${method === value ? 'segmented-item-active' : ''}`} onClick={() => changeMethod(value)}
          onKeyDown={e => { if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) { e.preventDefault(); const next = e.key === 'Home' ? 'qr' : e.key === 'End' ? 'pin' : value === 'qr' ? 'pin' : 'qr'; changeMethod(next); document.getElementById(`attendance-tab-${next}`)?.focus(); } }}>
          {value === 'qr' ? 'QR Check-In' : 'PIN Check-In'}
        </button>)}
      </div>
      <div role="tabpanel" id={`attendance-panel-${method}`} aria-labelledby={`attendance-tab-${method}`}>
        {method === 'qr' ? <AttendanceCamera key="qr" onDecoded={scan} disabled={unavailable} /> : <form className="space-y-3 max-w-md" onSubmit={e => { e.preventDefault(); if (!unavailable && /^[0-9]{6}$/.test(pin)) void submit('pin', pin); }}>
          <TextField label="Six-digit attendance PIN" value={pin} inputMode="numeric" autoComplete="off" pattern="[0-9]{6}" maxLength={6} required disabled={unavailable} onChange={e => setPin(e.target.value.replace(/\D/g, '').slice(0, 6))} />
          <Button type="submit" disabled={unavailable || pin.length !== 6}>{busy ? 'Checking in…' : 'Check In'}</Button>
        </form>}
        {busy && <Notice>Submitting attendance to the server…</Notice>}{error && <Notice error>{error}</Notice>}
      </div>
    </Card>
    {receipt && <Card title="Attendance recorded"><div className="space-y-3" role="status"><p className="font-medium">{receipt.session.course_code} · {receipt.session.course_name}</p><p>{receipt.session.class_code} · {time(receipt.session.starts_at)} — {time(receipt.session.ends_at)}</p><p>Check-in: {time(receipt.record.checked_in_at)} · Method: {receipt.record.recording_method}</p><div className="flex gap-2"><Status value={receipt.record.outcome} /><Status value={receipt.record.verification_status} /></div><details className="text-sm"><summary>Attendance reference</summary><p className="font-mono">Record #{receipt.record.id}</p><p>Recording is separate from tutor verification; this is not a blockchain transaction.</p></details><Button href="/student/attendance?tab=history" variant="secondary">View Attendance History</Button><Button variant="secondary" onClick={() => { setReceipt(null); setError(''); }}>Check in again</Button></div></Card>}
  </Page></AppLayout>;
};