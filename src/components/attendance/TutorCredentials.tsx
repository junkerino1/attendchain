/** Author: LIM SHEREEN (2509846) | In-memory, server-expiring real QR/PIN display. */
import { useEffect, useRef, useState } from 'react';
import { QRCodeSVG } from 'qrcode.react';
import { api } from '../../services/api';
import { encodeAttendanceQr, serverNow } from '../../services/attendance';
import type { Credentials, Session } from '../../services/attendance';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { Modal } from '../common/Modal';
import { Notice, time } from './AttendanceCommon';
export function TutorCredentials({ session, onChanged }: { session: Session; onChanged: () => void }) {
  const [credentials, setCredentials] = useState<Credentials | null>(null);
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const [refreshing, setRefreshing] = useState(false); const [confirm, setConfirm] = useState(false);
  const [tick, setTick] = useState(0); const inFlight = useRef(false); const generation = useRef(0);
  const nextRefresh = useRef(0);
  useEffect(() => {
    const controller = new AbortController(); const gen = ++generation.current; nextRefresh.current = 0;
    const refresh = async () => {
      if (controller.signal.aborted || inFlight.current || serverNow() < nextRefresh.current) return;
      inFlight.current = true; setRefreshing(true);
      try {
        const data = await api.attendance.credentials(session.session_id, controller.signal);
        if (controller.signal.aborted || gen !== generation.current) return;
        setCredentials(data); setError(''); nextRefresh.current = Date.parse(data.qr.expires_at) + 150;
      } catch (e) {
        if (!controller.signal.aborted) { setCredentials(null); nextRefresh.current = serverNow() + 10000; setError(e instanceof Error ? e.message : 'Credentials unavailable.'); onChanged(); }
      } finally { if (gen === generation.current) { inFlight.current = false; setRefreshing(false); } }
    };
    void refresh();
    const clock = setInterval(() => { setTick(t => t + 1); void refresh(); }, 500);
    return () => { controller.abort(); clearInterval(clock); generation.current++; inFlight.current = false; };
  }, [session.session_id]);
  const valid = credentials && Date.parse(credentials.qr.expires_at) > serverNow() && Date.parse(credentials.pin_expires_at) > serverNow();
  const seconds = credentials ? Math.max(0, Math.ceil((Date.parse(credentials.qr.expires_at) - serverNow()) / 1000)) : 0;
  void tick;
  async function regenerate() {
    if (inFlight.current || busy) return;
    const gen = generation.current; inFlight.current = true; setBusy(true); setCredentials(null);
    try { const data = await api.attendance.regenerate(session.session_id); if (gen === generation.current) { setCredentials(data); setError(''); nextRefresh.current = Date.parse(data.qr.expires_at) + 150; setConfirm(false); } }
    catch (e) { if (gen === generation.current) { setError(e instanceof Error ? e.message : 'PIN regeneration failed.'); nextRefresh.current = serverNow() + 10000; } }
    finally { inFlight.current = false; setBusy(false); }
  }
  return <Card title="Attendance credentials">
    {error && <Notice error>{error}</Notice>}
    {valid ? <div className="flex flex-col md:flex-row gap-6 items-start">
      <div className="bg-white p-4 rounded-lg max-w-full"><QRCodeSVG value={encodeAttendanceQr(session.session_id, credentials.qr.credential)} size={240} marginSize={4} level="M" title="Scan to record attendance" style={{ maxWidth: '100%', height: 'auto' }} /></div>
      <div className="space-y-4"><p className="text-sm">QR rotates in <span className="font-mono">{seconds}s</span>. Check-in remains Pending until tutor verification.</p>
        <p className="text-sm text-ink-2">Alternative six-digit PIN</p><p aria-label="Attendance PIN" className="font-mono text-4xl tracking-widest">{credentials.pin}</p>
        <p className="text-sm text-ink-2">PIN valid until {time(credentials.pin_expires_at)}. Keep it within this class.</p>
        <Button variant="secondary" disabled={busy || refreshing} onClick={() => setConfirm(true)}>Regenerate PIN</Button>
      </div>
    </div> : <Notice>Credentials are hidden while expired, refreshing or unavailable.</Notice>}
    <Modal isOpen={confirm} onClose={() => !busy && setConfirm(false)} title="Regenerate attendance PIN?">
      <p className="text-sm mb-4">The previous PIN and QR version will stop working immediately.</p>
      <div className="flex gap-2"><Button variant="secondary" disabled={busy} onClick={() => setConfirm(false)}>Cancel</Button><Button disabled={busy} onClick={() => void regenerate()}>{busy ? 'Regenerating…' : 'Confirm regeneration'}</Button></div>
    </Modal>
  </Card>;
}