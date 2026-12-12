/** Author: LIM SHEREEN (2509846) | Live rear-camera QR decoding; no image upload or credential generation. */
import { useEffect, useRef, useState } from 'react';
import type { IScannerControls } from '@zxing/browser';
import { Button } from '../common/Button';
import { LoadingOverlay } from '../common/LoadingIndicator';
import { Notice } from './AttendanceCommon';

export function AttendanceCamera({
  onDecoded,
  disabled = false,
  resumeKey = 0,
  ignoredText = '',
}: {
  onDecoded: (text: string) => void;
  disabled?: boolean;
  resumeKey?: number;
  ignoredText?: string;
}) {
  const video = useRef<HTMLVideoElement>(null);
  const controls = useRef<IScannerControls | null>(null);
  const startupTimeout = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const alive = useRef(true);
  const generation = useRef(0);
  const accepted = useRef(false);
  const resumedKey = useRef(0);
  const [active, setActive] = useState(false);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState('');

  function stop() {
    clearTimeout(startupTimeout.current);
    generation.current++;
    controls.current?.stop();
    controls.current = null;
    const stream = video.current?.srcObject;
    if (typeof MediaStream !== 'undefined' && stream instanceof MediaStream) {
      stream.getTracks().forEach(track => track.stop());
    }
    if (video.current) video.current.srcObject = null;
    if (alive.current) {
      setActive(false);
      setStarting(false);
    }
  }

  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
      stop();
    };
  }, []);

  useEffect(() => {
    if (disabled) stop();
  }, [disabled]);

  async function start() {
    if (starting || active || disabled) return;
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
      setError('Use HTTPS or localhost on your mobile phone to allow camera access, or ask your tutor for manual assistance.');
      return;
    }
    const gen = ++generation.current;
    accepted.current = false;
    setStarting(true);
    setError('');
    startupTimeout.current = setTimeout(() => {
      if (alive.current && gen === generation.current) {
        stop();
        setError('Camera startup timed out. Check your browser camera permission and availability, or ask your tutor for manual assistance.');
      }
    }, 15000);
    try {
      const { BrowserQRCodeReader } = await import('@zxing/browser');
      if (!alive.current || gen !== generation.current) return;
      const reader = new BrowserQRCodeReader();
      const scanner = await reader.decodeFromConstraints(
        { audio: false, video: { facingMode: { ideal: 'environment' } } },
        video.current!,
        (result, _error, scannerControls) => {
          if (result && result.getText().trim() !== ignoredText.trim() && !accepted.current && alive.current && gen === generation.current) {
            accepted.current = true;
            scannerControls.stop();
            stop();
            onDecoded(result.getText());
          }
        },
      );
      if (!alive.current || gen !== generation.current) {
        scanner.stop();
        return;
      }
      clearTimeout(startupTimeout.current);
      controls.current = scanner;
      setActive(true);
    } catch (e) {
      if (alive.current && gen === generation.current) {
        stop();
        setError(
          e instanceof DOMException && e.name === 'NotAllowedError'
            ? 'Camera permission was denied. Allow camera access in your browser settings, or ask your tutor for manual assistance.'
            : 'Camera could not be started. Check camera availability and browser permissions, or ask your tutor for manual assistance.',
        );
      }
    } finally {
      if (alive.current && gen === generation.current) setStarting(false);
    }
  }

  useEffect(() => {
    if (!disabled && resumeKey !== resumedKey.current) {
      resumedKey.current = resumeKey;
      void start();
    }
  }, [resumeKey, disabled]);

  return (
    <div className="space-y-3">
      <LoadingOverlay spinning={starting} label="Starting scanner…">
        <video
          ref={video}
          aria-label="Attendance QR camera preview"
          muted
          playsInline
          className={`w-full max-w-lg aspect-video bg-surface-2 rounded-lg border border-line ${active || starting ? '' : 'hidden'}`}
        />
      </LoadingOverlay>
      <div className="flex flex-wrap gap-2">
        <Button loading={starting} disabled={disabled || starting || active} onClick={() => void start()}>
          {starting ? 'Starting scanner…' : 'Start QR camera'}
        </Button>
        {(active || starting) && (
          <Button variant="secondary" onClick={stop}>
            Stop camera
          </Button>
        )}
      </div>
      <p className="t-callout text-ink-2">
        Camera starts when you choose and stops when you leave this page. HTTPS or localhost is required.
      </p>
      {error && <Notice error>{error}</Notice>}
    </div>
  );
}
