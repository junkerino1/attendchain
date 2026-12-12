/** Author: LIM SHEREEN (2509846) | Mobile live-QR check-in; session identity is resolved by the backend. */
import { useEffect, useRef, useState } from 'react';
import { Smartphone } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { LoadingOverlay } from '../../components/common/LoadingIndicator';
import { AttendanceCamera } from '../../components/attendance/AttendanceCamera';
import { Notice, Status, time } from '../../components/attendance/AttendanceCommon';
import { api } from '../../services/api';
import { decodeAttendanceQr, type CentralResult } from '../../services/attendance';
import {
  captureBrowserLocation,
  formatCheckInError,
  isLikelyMobilePhone,
} from '../../services/attendanceDevice';

type LocationValue = Awaited<ReturnType<typeof captureBrowserLocation>>;

export const StudentCheckInPage = () => {
  const [phoneBlocked, setPhoneBlocked] = useState<boolean>(() => !isLikelyMobilePhone());
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [cooldownSeconds, setCooldownSeconds] = useState(0);
  const [stopped, setStopped] = useState(false);
  const [resumeKey, setResumeKey] = useState(0);
  const [ignoredText, setIgnoredText] = useState('');
  const [retryAvailable, setRetryAvailable] = useState(false);
  const [receipt, setReceipt] = useState<CentralResult | null>(null);

  const pending = useRef(false);
  const alive = useRef(true);
  const locationRef = useRef<LocationValue>(null);

  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
    };
  }, []);

  useEffect(() => {
    if (phoneBlocked) return;
    let cancelled = false;
    void captureBrowserLocation()
      .then(loc => {
        if (!cancelled && loc) locationRef.current = loc;
        return loc;
      })
      .catch(() => null);
    return () => {
      cancelled = true;
    };
  }, [phoneBlocked]);

  useEffect(() => {
    if (cooldownSeconds <= 0) return;
    const timer = setInterval(() => {
      setCooldownSeconds(prev => (prev <= 1 ? 0 : prev - 1));
    }, 1000);
    return () => clearInterval(timer);
  }, [cooldownSeconds]);

  async function submit(credential: string) {
    if (pending.current) return;
    pending.current = true;
    setBusy(true);
    setError('');
    setRetryAvailable(false);
    try {
      const result = await api.attendance.centralCheckIn('qr', credential, locationRef.current);
      if (!alive.current) return;
      setReceipt(result);
      setCooldownSeconds(0);
    } catch (e) {
      if (!alive.current) return;
      const formatted = formatCheckInError(e);
      setError(formatted.message);
      if (formatted.action === 'phone_only' || formatted.code === 'MOBILE_DEVICE_REQUIRED') {
        setPhoneBlocked(true);
      } else if (formatted.action === 'stop') {
        setStopped(true);
      } else if (formatted.action === 'cooldown') {
        setCooldownSeconds(formatted.retryAfterSeconds ?? 60);
      } else if (formatted.action === 'rescan') {
        setIgnoredText(credential);
        setResumeKey(key => key + 1);
      } else if (formatted.action === 'retry') {
        setRetryAvailable(true);
      }
    } finally {
      pending.current = false;
      if (alive.current) setBusy(false);
    }
  }

  function scan(text: string) {
    if (pending.current || phoneBlocked || stopped || receipt !== null || cooldownSeconds > 0) return;
    try {
      const payload = decodeAttendanceQr(text);
      void submit(payload.credential);
    } catch (e) {
      const formatted = formatCheckInError(e);
      setError(formatted.message || (e instanceof Error ? e.message : 'Invalid attendance QR code.'));
      setIgnoredText(text);
      setResumeKey(key => key + 1);
    }
  }

  const unavailable = busy || stopped || receipt !== null || cooldownSeconds > 0;

  return (
    <AppLayout heading="Check in">
      <Page
        title="Record your attendance"
        actions={
          <Button href="/student/attendance" variant="secondary">
            My attendance
          </Button>
        }
      >
        {phoneBlocked ? (
          <Card title="Open on Your Mobile Phone">
            <div className="space-y-4">
              <div className="flex items-start gap-3">
                <div
                  className="w-10 h-10 rounded-lg bg-surface-2 border border-line flex items-center justify-center shrink-0 text-ink-2"
                  aria-hidden="true"
                >
                  <Smartphone className="w-5 h-5" />
                </div>
                <div className="space-y-2">
                  <p className="t-body text-ink">
                    Attendance check-in requires your mobile phone camera. Open this portal on your smartphone to scan the live classroom QR code.
                  </p>
                  <p className="t-callout text-ink-2">
                    If you are already on a phone, ensure &apos;Request Desktop Website&apos; is turned off in your browser settings, or ask your tutor to record your attendance manually.
                  </p>
                </div>
              </div>
              {error && <Notice error>{error}</Notice>}
            </div>
          </Card>
        ) : (
          <Card title="Attendance Check-In" subtitle="Scan the live classroom QR code">
            <LoadingOverlay spinning={busy} label="Submitting attendance…">
              <div className="space-y-4">
                <p className="t-callout text-ink-2">
                  Allow camera and location access when prompted to verify classroom check-in.
                </p>
                <AttendanceCamera onDecoded={scan} disabled={unavailable} resumeKey={resumeKey} ignoredText={ignoredText} />
                {error && <Notice error>{error}</Notice>}
                {retryAvailable && <Button variant="secondary" onClick={() => {
                  setRetryAvailable(false);
                  setError('');
                  setIgnoredText('');
                  setResumeKey(key => key + 1);
                }}>Try Again</Button>}
                {cooldownSeconds > 0 && (
                  <Notice>
                    Please wait <span className="font-mono tabular-nums">{cooldownSeconds}s</span> before scanning again.
                  </Notice>
                )}
              </div>
            </LoadingOverlay>
          </Card>
        )}

        {receipt && (
          <Card title="Attendance recorded">
            <div className="space-y-3" role="status">
              <p className="font-medium text-ink">
                <span className="font-mono">{receipt.session.course_code}</span> · {receipt.session.course_name}
              </p>
              <p className="t-callout text-ink-2">
                <span className="font-mono">{receipt.session.class_code}</span> ·{' '}
                <span className="font-mono tabular-nums">
                  {time(receipt.session.starts_at)} — {time(receipt.session.ends_at)}
                </span>
              </p>
              <p className="t-callout text-ink-2">
                Check-in: <span className="font-mono tabular-nums">{time(receipt.record.checked_in_at)}</span> · Method:{' '}
                {receipt.record.recording_method}
              </p>
              <div className="flex flex-wrap gap-2">
                <Status value={receipt.record.outcome} />
                <Status value={receipt.record.verification_status} />
              </div>
              <details className="t-callout text-ink-2">
                <summary className="cursor-pointer text-ink">Attendance reference</summary>
                <div className="mt-2 space-y-1">
                  <p className="font-mono text-ink">Record #{receipt.record.id}</p>
                  <p>Recording is separate from tutor verification; this is not a blockchain transaction.</p>
                </div>
              </details>
              <div className="flex flex-wrap gap-2 pt-1">
                <Button href="/student/attendance?tab=history" variant="secondary">
                  View Attendance History
                </Button>
                <Button
                  variant="secondary"
                  onClick={() => {
                    setReceipt(null);
                    setError('');
                  }}
                >
                  Check in again
                </Button>
              </div>
            </div>
          </Card>
        )}
      </Page>
    </AppLayout>
  );
};
