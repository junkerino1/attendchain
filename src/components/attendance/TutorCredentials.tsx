/** Author: LIM SHEREEN (2509846) | In-memory, server-expiring live rotating JWT QR projector. */
import { useEffect, useRef, useState } from 'react';
import { QRCodeSVG } from 'qrcode.react';
import { api } from '../../services/api';

import type { Credentials, Session } from '../../services/attendance';
import { Card } from '../common/Card';
import { Button } from '../common/Button';
import { Badge } from '../common/Badge';
import { LoadingIndicator, LoadingOverlay } from '../common/LoadingIndicator';
import { Modal } from '../common/Modal';
import { Notice, time } from './AttendanceCommon';

const REGENERATE_COOLDOWN_MS = 10_000;
const PROACTIVE_REFRESH_LEAD_MS = 4_500;
const MIN_REFRESH_DELAY_MS = 2_000;
const ERROR_RETRY_DELAY_MS = 10_000;

export function TutorCredentials({ session, onChanged }: { session: Session; onChanged: () => void }) {
  const [credentials, setCredentials] = useState<Credentials | null>(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [cooldownUntil, setCooldownUntil] = useState(0);
  const [tick, setTick] = useState(0);

  const inFlight = useRef(false);
  const refreshWhenAvailable = useRef(false);
  const skew = useRef(0);
  const clockSynchronized = useRef(false);
  const now = () => Date.now() + skew.current;
  const generation = useRef(0);
  const refreshTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const retryNotBefore = useRef(0);
  const scheduleRetryRef = useRef<((delay: number) => void) | null>(null);
  const refreshRef = useRef<(() => void) | null>(null);
  const scheduleNextRef = useRef<((data: Credentials) => void) | null>(null);
  const credentialsRef = useRef<Credentials | null>(null);
  const onChangedRef = useRef(onChanged);
  onChangedRef.current = onChanged;

  const sessionEndIso = session.window?.scheduled_ends_at ?? session.ends_at ?? '';
  const sessionEndMs = sessionEndIso ? Date.parse(sessionEndIso) : Number.NaN;

  const clearScheduledRefresh = () => {
    if (refreshTimer.current !== null) {
      clearTimeout(refreshTimer.current);
      refreshTimer.current = null;
    }
  };

  const hasReachedSessionEnd = (data: Credentials | null): boolean => {
    if (!data || !Number.isFinite(sessionEndMs)) return false;
    const expiresAtMs = Date.parse(data.qr.expires_at);
    return Number.isFinite(expiresAtMs) && expiresAtMs >= sessionEndMs;
  };

  useEffect(() => {
    const controller = new AbortController();
    const gen = ++generation.current;
    clearScheduledRefresh();
    credentialsRef.current = null;
    setCredentials(null);
    setError('');
    skew.current = 0;
    clockSynchronized.current = false;

    const scheduleNext = (data: Credentials) => {
      clearScheduledRefresh();
      if (controller.signal.aborted || gen !== generation.current || (clockSynchronized.current && Number.isFinite(sessionEndMs) && now() >= sessionEndMs)) return;
      if (typeof document !== 'undefined' && document.hidden) return;
      if (hasReachedSessionEnd(data)) return;
      const expiresAtMs = Date.parse(data.qr.expires_at);
      if (!Number.isFinite(expiresAtMs)) return;
      const delay = Math.max(MIN_REFRESH_DELAY_MS, expiresAtMs - now() - PROACTIVE_REFRESH_LEAD_MS);
      refreshTimer.current = setTimeout(() => {
        if (gen === generation.current) void refresh();
      }, delay);
    };
    scheduleNextRef.current = scheduleNext;

    const scheduleRetry = (delay = ERROR_RETRY_DELAY_MS) => {
      clearScheduledRefresh();
      if (controller.signal.aborted || gen !== generation.current || (clockSynchronized.current && Number.isFinite(sessionEndMs) && now() >= sessionEndMs)) return;
      if (typeof document !== 'undefined' && document.hidden) return;
      refreshTimer.current = setTimeout(() => {
        if (gen === generation.current) void refresh();
      }, delay);
    };
    scheduleRetryRef.current = scheduleRetry;

    const refresh = async () => {
      // Fetch once before trusting the projector clock to decide that class ended.
      if (controller.signal.aborted || inFlight.current || (clockSynchronized.current && Number.isFinite(sessionEndMs) && now() >= sessionEndMs)) return;
      if (typeof document !== 'undefined' && document.hidden) return;
      if (Date.now() < retryNotBefore.current) { scheduleRetry(retryNotBefore.current - Date.now()); return; }
      inFlight.current = true;
      setRefreshing(true);
      try {
        const data = await api.attendance.credentials(session.session_id, controller.signal);
        if (controller.signal.aborted || gen !== generation.current) return;
        const serverTime = Date.parse(data.server_time);
        if (Number.isFinite(serverTime)) { skew.current = serverTime - Date.now(); clockSynchronized.current = true; }
        credentialsRef.current = data;
        setCredentials(data);
        setError('');
        scheduleNext(data);
      } catch (e) {
        if (!controller.signal.aborted && gen === generation.current) {
          const status = (e as { status?: number })?.status;
          if (status === 429) {
            setError(e instanceof Error && e.message ? e.message : 'Rate limit reached while refreshing QR. Retrying shortly.');
          } else {
            credentialsRef.current = null;
            setCredentials(null);
            setError(e instanceof Error ? e.message : 'Attendance QR is currently unavailable.');
            onChangedRef.current();
          }
          const retrySeconds = (e as { retryAfterSeconds?: number })?.retryAfterSeconds;
          const delay = status === 429 && typeof retrySeconds === 'number' && Number.isFinite(retrySeconds) && retrySeconds > 0
            ? Math.max(ERROR_RETRY_DELAY_MS, retrySeconds * 1000) : ERROR_RETRY_DELAY_MS;
          retryNotBefore.current = Date.now() + delay;
          scheduleRetry(delay);
        }
      } finally {
        if (gen === generation.current) {
          inFlight.current = false;
          setRefreshing(false);
          if (refreshWhenAvailable.current && !document.hidden) { refreshWhenAvailable.current = false; void refresh(); }
        }
      }
    };

    refreshRef.current = () => { void refresh(); };
    const handleVisibilityChange = () => {
      if (document.hidden) {
        clearScheduledRefresh();
      } else if (!hasReachedSessionEnd(credentialsRef.current)) {
        if (inFlight.current) refreshWhenAvailable.current = true; else void refresh();
      }
    };

    if (typeof document === 'undefined' || !document.hidden) {
      void refresh();
    }

    const clock = setInterval(() => {
      setTick(t => t + 1);
    }, 500);

    if (typeof document !== 'undefined') {
      document.addEventListener('visibilitychange', handleVisibilityChange);
    }

    return () => {
      controller.abort();
      clearScheduledRefresh();
      clearInterval(clock);
      if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', handleVisibilityChange);
      }
      generation.current++;
      scheduleNextRef.current = null;
      scheduleRetryRef.current = null;
      retryNotBefore.current = 0;
      refreshRef.current = null;
      refreshWhenAvailable.current = false;
      inFlight.current = false;
    };
  }, [session.session_id, sessionEndMs]);

  void tick;
  const nowMs = now();
  const qrToken = credentials?.qr.token ?? '';
  const expiresAtMs = credentials ? Date.parse(credentials.qr.expires_at) : Number.NaN;
  const ended = clockSynchronized.current && Number.isFinite(sessionEndMs) && nowMs >= sessionEndMs;
  const valid = Boolean(credentials && qrToken && Number.isFinite(expiresAtMs) && expiresAtMs > nowMs && !ended);
  const remainingMs = valid ? Math.max(0, expiresAtMs - nowMs) : 0;
  const seconds = Math.ceil(remainingMs / 1000);
  const rotationSeconds = Math.max(1, credentials?.qr.rotation_seconds ?? 30);
  const progressPct = valid ? Math.min(100, Math.max(0, (remainingMs / (rotationSeconds * 1000)) * 100)) : 0;
  const reachesClassEnd = hasReachedSessionEnd(credentials);
  const cooldownSeconds = Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));

  async function regenerate() {
    if (inFlight.current || busy || cooldownSeconds > 0) return;
    const gen = generation.current;
    clearScheduledRefresh();
    inFlight.current = true;
    setBusy(true);
    try {
      const data = await api.attendance.regenerate(session.session_id);
      if (gen === generation.current) {
        const serverTime = Date.parse(data.server_time);
        if (Number.isFinite(serverTime)) { skew.current = serverTime - Date.now(); clockSynchronized.current = true; }
        credentialsRef.current = data;
        setCredentials(data);
        setError('');
        setConfirm(false);
        setCooldownUntil(Date.now() + REGENERATE_COOLDOWN_MS);
        scheduleNextRef.current?.(data);
      }
    } catch (e) {
      if (gen === generation.current) {
        const status = (e as { status?: number })?.status;
        setError(
          status === 429
            ? (e instanceof Error && e.message ? e.message : 'Too many QR regeneration requests. Please wait before trying again.')
            : (e instanceof Error ? e.message : 'QR regeneration failed.')
        );
        // The mutation may have reached the server even when its response failed.
        credentialsRef.current = null;
        setCredentials(null);
        const retrySeconds = (e as { retryAfterSeconds?: number }).retryAfterSeconds;
        const retryDelay = status === 429 && typeof retrySeconds === 'number' && Number.isFinite(retrySeconds) && retrySeconds > 0
          ? Math.max(ERROR_RETRY_DELAY_MS, retrySeconds * 1000)
          : ERROR_RETRY_DELAY_MS;
        retryNotBefore.current = Date.now() + retryDelay;
        if (status === 429) setCooldownUntil(Date.now() + Math.max(REGENERATE_COOLDOWN_MS, retryDelay));
        scheduleRetryRef.current?.(retryDelay);
        setConfirm(false);
      }
    } finally {
      if (gen === generation.current) {
        inFlight.current = false;
        if (refreshWhenAvailable.current && !document.hidden) { refreshWhenAvailable.current = false; refreshRef.current?.(); }
      }
      if (gen === generation.current) setBusy(false);
    }
  }

  return (
    <Card
      title="Live attendance QR"
      subtitle="Project this rotating QR code for students physically present in the room."
      actions={
        <Badge variant={valid ? (seconds <= 5 ? 'warning' : 'success') : 'neutral'}>
          {valid ? `Live · ${seconds}s` : (ended || reachesClassEnd) ? 'Session ended' : refreshing ? 'Refreshing…' : 'Unavailable'}
        </Badge>
      }
    >
      <div className="space-y-4">
        {error && <Notice error>{error}</Notice>}

        {valid && credentials ? (
          <div className="flex flex-col md:flex-row gap-6 items-start">
            <LoadingOverlay spinning={busy} label="Regenerating QR…">
              <div className="bg-white p-4 rounded-lg border border-line inline-flex shrink-0 max-w-full">
                <QRCodeSVG
                  value={qrToken}
                  size={280}
                  marginSize={4}
                  level="M"
                  title="Scan to record attendance"
                  style={{ maxWidth: '100%', height: 'auto' }}
                />
              </div>
            </LoadingOverlay>

            <div className="flex-1 min-w-0 space-y-4 w-full">
              <div className="space-y-2">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <p className="text-sm text-ink-2">
                    {reachesClassEnd ? 'Active until scheduled class end' : 'QR rotates automatically in'}
                  </p>
                  <span className="font-mono tabular-nums text-2xl font-semibold text-ink">
                    {seconds}s
                  </span>
                </div>
                <div
                  className="h-1 w-full rounded-full bg-surface-2 overflow-hidden"
                  role="progressbar"
                  aria-label="QR code validity remaining"
                  aria-valuemin={0}
                  aria-valuemax={rotationSeconds}
                  aria-valuenow={Math.min(seconds, rotationSeconds)}
                >
                  <div
                    className={`h-full transition-[width] duration-300 ${seconds <= 5 ? 'bg-late' : 'bg-ink'}`}
                    style={{ width: `${progressPct}%` }}
                  />
                </div>
              </div>

              <dl className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm border-t border-line pt-3">
                <div>
                  <dt className="text-xs text-ink-3">Token expires</dt>
                  <dd className="font-mono tabular-nums text-ink">{time(credentials.qr.expires_at)}</dd>
                </div>
                <div>
                  <dt className="text-xs text-ink-3">Rotation window</dt>
                  <dd className="font-mono tabular-nums text-ink">{rotationSeconds}s</dd>
                </div>
                <div>
                  <dt className="text-xs text-ink-3">Verification</dt>
                  <dd className="text-ink-2">Pending until tutor verifies</dd>
                </div>
                <div>
                  <dt className="text-xs text-ink-3">Sync status</dt>
                  <dd className="text-ink-2">
                    {reachesClassEnd
                      ? 'Final token for session'
                      : refreshing
                        ? 'Fetching next token…'
                        : 'Proactive refresh active'}
                  </dd>
                </div>
              </dl>

              <div className="pt-1 flex flex-wrap items-center gap-3">
                <Button
                  variant="secondary"
                  loading={busy}
                  disabled={busy || refreshing || cooldownSeconds > 0}
                  onClick={() => setConfirm(true)}
                >
                  {cooldownSeconds > 0 ? `Regenerate QR Now (${cooldownSeconds}s)` : 'Regenerate QR Now'}
                </Button>
                <span className="text-xs text-ink-3">
                  Immediately revokes previously projected QR codes.
                </span>
              </div>
            </div>
          </div>
        ) : !(ended || reachesClassEnd) && refreshing ? (
          <LoadingIndicator compact label="Refreshing live attendance QR code…" />
        ) : (
          <Notice>
            {(ended || reachesClassEnd)
              ? 'Session ended.'
              : 'QR code is hidden while expired, refreshing, or unavailable.'}
          </Notice>
        )}
      </div>

      <Modal
        isOpen={confirm}
        onClose={() => !busy && setConfirm(false)}
        title="Regenerate attendance QR?"
      >
        <p className="text-sm text-ink-2 mb-4">
          Regenerating immediately invalidates all previously displayed QR codes for this session. Any student attempting to scan an older screenshot or projected QR will be rejected.
        </p>
        <div className="flex flex-wrap gap-2 justify-end">
          <Button variant="secondary" disabled={busy} onClick={() => setConfirm(false)}>
            Cancel
          </Button>
          <Button loading={busy} disabled={busy} onClick={() => void regenerate()}>
            {busy ? 'Regenerating…' : 'Confirm regeneration'}
          </Button>
        </div>
      </Modal>
    </Card>
  );
}
