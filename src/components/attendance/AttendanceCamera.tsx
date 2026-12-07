/** Author: LIM SHEREEN (2509846) | Real QR camera/image decoding; no credential generation. */
import { useEffect, useRef, useState } from 'react';
import type { IScannerControls } from '@zxing/browser';
import { Button } from '../common/Button';
import { Notice } from './AttendanceCommon';
export function AttendanceCamera({ onDecoded, disabled = false }: { onDecoded: (text: string) => void; disabled?: boolean }) {
  const video = useRef<HTMLVideoElement>(null); const controls = useRef<IScannerControls | null>(null);
  const startupTimeout = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const alive = useRef(true); const generation = useRef(0); const accepted = useRef(false);
  const [active, setActive] = useState(false); const [starting, setStarting] = useState(false); const [error, setError] = useState('');
  function stop() {
    clearTimeout(startupTimeout.current); generation.current++; controls.current?.stop(); controls.current = null;
    const stream = video.current?.srcObject;
    if (typeof MediaStream !== 'undefined' && stream instanceof MediaStream) stream.getTracks().forEach(track => track.stop());
    if (video.current) video.current.srcObject = null;
    if (alive.current) { setActive(false); setStarting(false); }
  }
  useEffect(() => { alive.current = true; return () => { alive.current = false; stop(); }; }, []);
  useEffect(() => { if (disabled) stop(); }, [disabled]);
  async function start() {
    if (starting || active || disabled) return;
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) { setError('Camera access requires HTTPS or localhost and a camera-capable browser. Use the PIN alternative.'); return; }
    const gen = ++generation.current; accepted.current = false; setStarting(true); setError('');
    startupTimeout.current = setTimeout(() => { if (alive.current && gen === generation.current) { stop(); setError('Camera startup timed out. Check browser permission and camera availability, or use the PIN alternative.'); } }, 15000);
    try {
      const { BrowserQRCodeReader } = await import('@zxing/browser');
      if (!alive.current || gen !== generation.current) return;
      const reader = new BrowserQRCodeReader();
      const scanner = await reader.decodeFromConstraints({ audio: false, video: { facingMode: { ideal: 'environment' } } }, video.current!, (result, _error, scannerControls) => {
        if (result && !accepted.current && alive.current && gen === generation.current) {
          accepted.current = true; scannerControls.stop(); stop(); onDecoded(result.getText());
        }
      });
      if (!alive.current || gen !== generation.current) { scanner.stop(); return; }
      clearTimeout(startupTimeout.current); controls.current = scanner; setActive(true);
    } catch (e) {
      if (alive.current && gen === generation.current) { stop(); setError(e instanceof DOMException && e.name === 'NotAllowedError' ? 'Camera permission was denied. Allow camera access or use the PIN alternative.' : 'A camera could not be started. Check camera availability/permissions or use PIN.'); }
    } finally { if (alive.current && gen === generation.current) setStarting(false); }
  }
  async function image(file?: File) {
    if (!file || disabled) return; stop(); setError(''); setStarting(true); const gen = generation.current;
    const url = URL.createObjectURL(file);
    try {
      const { BrowserQRCodeReader } = await import('@zxing/browser');
      const result = await new BrowserQRCodeReader().decodeFromImageUrl(url);
      if (alive.current && gen === generation.current) onDecoded(result.getText());
    } catch { if (alive.current && gen === generation.current) setError('No readable attendance QR was found in this image. Try a clearer image or PIN.'); }
    finally { URL.revokeObjectURL(url); if (alive.current && gen === generation.current) setStarting(false); }
  }
  return <div className="space-y-3">
    <video ref={video} aria-label="Attendance QR camera preview" muted playsInline className={`w-full max-w-lg aspect-video bg-surface-2 rounded-lg ${active || starting ? '' : 'hidden'}`} />
    <div className="flex flex-wrap gap-2"><Button disabled={disabled || starting || active} onClick={() => void start()}>{starting ? 'Starting scanner…' : 'Start QR camera'}</Button>{(active || starting) && <Button variant="secondary" onClick={stop}>Stop camera</Button>}</div>
    <label className="block text-sm text-ink-2">Or scan a QR image<input aria-label="QR image" type="file" accept="image/*" disabled={disabled || starting} className="block mt-2 max-w-full text-sm" onChange={e => { void image(e.target.files?.[0]); e.target.value = ''; }} /></label>
    <p className="text-sm text-ink-2">Camera is used only after you start it. It stops after decoding or leaving this page. HTTPS or localhost is required.</p>
    {error && <Notice error>{error}</Notice>}
  </div>;
}