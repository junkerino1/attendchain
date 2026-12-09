import type { AttendanceApiError, AttendanceCheckInErrorCode } from './attendance';

interface NavigatorUAData {
  mobile?: boolean;
  platform?: string;
}

type NavigatorWithUAData = Navigator & {
  userAgentData?: NavigatorUAData;
};

const TABLET_UA_RE = /\b(?:ipad|tablet|playbook|silk|kindle|nexus\s?(?:7|9|10)|kf[a-z]{2,4}wi|sm-[txp]\d+|gt-p\d+|mediapad|lenovo\s*tab|pixel\s*tablet|tab\s?\d)\b/i;
const DESKTOP_PLATFORM_RE = /^(?:windows|macos|mac os x|chrome os|chromium os|linux)$/i;
const DESKTOP_UA_RE = /(?:windows nt|win64|wow64|\bx11\b|\bcros\b|\bubuntu\b|\bx86_64\b|\bwin32\b)/i;
const IPHONE_OR_IPOD_RE = /\b(?:iphone|ipod)\b/i;
const PHONE_FALLBACK_RE = /\b(?:windows phone|blackberry|bb10|opera mini|opera mobi|fennec|iemobile|mobile safari)\b/i;

/**
 * Client-side mobile-phone check for QR check-in UX gating.
 * Authoritative enforcement always remains on the backend.
 */
export function isLikelyMobilePhone(): boolean {
  if (typeof navigator === 'undefined') return false;

  const nav = navigator as NavigatorWithUAData;
  const ua = (nav.userAgent || '').trim();
  const uaLower = ua.toLowerCase();
  const uaData = nav.userAgentData;
  const platform = (uaData?.platform || '').trim();
  const maxTouchPoints = typeof nav.maxTouchPoints === 'number' ? nav.maxTouchPoints : 0;

  if (typeof uaData?.mobile === 'boolean' && uaData.mobile === false) {
    return false;
  }

  if (platform && DESKTOP_PLATFORM_RE.test(platform)) {
    return false;
  }

  // Reject iPadOS desktop-mode Safari and explicit tablet identifiers.
  if (uaLower.includes('macintosh') && maxTouchPoints > 1) {
    return false;
  }
  if (TABLET_UA_RE.test(ua)) {
    return false;
  }
  if (/\bandroid\b/i.test(ua) && !/\bmobile\b/i.test(ua)) {
    return false;
  }

  // Reject desktop OS user agents while preserving iPhone's "like Mac OS X" string.
  const isIphoneOrIpod = IPHONE_OR_IPOD_RE.test(ua);
  if (DESKTOP_UA_RE.test(ua) && !/\b(?:windows phone|iemobile)\b/i.test(ua)) {
    return false;
  }
  if (!isIphoneOrIpod && /(?:macintosh|mac os x)/i.test(ua)) {
    return false;
  }

  const hasAndroidPhone = /\bandroid\b/i.test(ua) && /\bmobile\b/i.test(ua);
  const hasPhoneSignal =
    isIphoneOrIpod ||
    hasAndroidPhone ||
    PHONE_FALLBACK_RE.test(ua) ||
    (/\b(?:harmonyos|openharmony)\b/i.test(ua) && /\b(?:phone|mobile)\b/i.test(ua));

  if (!hasPhoneSignal) {
    return false;
  }

  // Coarse pointer sanity check when matchMedia is supported.
  if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
    const hasCoarse =
      window.matchMedia('(pointer: coarse)').matches ||
      window.matchMedia('(any-pointer: coarse)').matches;
    const hasFine = window.matchMedia('(pointer: fine)').matches;
    if (hasFine && !hasCoarse && maxTouchPoints === 0) {
      return false;
    }
  }

  return true;
}

export interface CapturedLocation {
  latitude: number;
  longitude: number;
  location_accuracy_meters: number | null;
}

const clampAccuracy = (raw: unknown): number | null => {
  if (typeof raw !== 'number' || !Number.isFinite(raw)) return null;
  if (raw < 0 || raw > 100000) return null;
  return Math.round(raw * 100) / 100;
};

/**
 * Best-effort browser geolocation capture for attendance check-in.
 * Resolves null silently when geolocation is unsupported, denied, or times out.
 */
export function captureBrowserLocation(): Promise<CapturedLocation | null> {
  if (
    typeof navigator === 'undefined' ||
    !navigator.geolocation ||
    typeof navigator.geolocation.getCurrentPosition !== 'function'
  ) {
    return Promise.resolve(null);
  }

  return new Promise((resolve) => {
    try {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const latitude = position?.coords?.latitude;
          const longitude = position?.coords?.longitude;
          if (
            typeof latitude !== 'number' ||
            !Number.isFinite(latitude) ||
            latitude < -90 ||
            latitude > 90 ||
            typeof longitude !== 'number' ||
            !Number.isFinite(longitude) ||
            longitude < -180 ||
            longitude > 180
          ) {
            resolve(null);
            return;
          }
          resolve({
            latitude,
            longitude,
            location_accuracy_meters: clampAccuracy(position?.coords?.accuracy),
          });
        },
        () => resolve(null),
        {
          enableHighAccuracy: true,
          timeout: 10000,
          maximumAge: 0,
        }
      );
    } catch {
      resolve(null);
    }
  });
}

export interface FormattedCheckInError {
  code?: string;
  message: string;
  action: 'rescan' | 'phone_only' | 'stop' | 'retry' | 'cooldown';
  retryAfterSeconds?: number;
}

const extractRetryAfter = (error: unknown): number | undefined => {
  if (!error || typeof error !== 'object') return undefined;
  const record = error as Record<string, unknown>;
  const raw = record.retryAfterSeconds ?? record.retry_after_seconds;
  if (typeof raw === 'number' && Number.isFinite(raw) && raw > 0) {
    return Math.ceil(raw);
  }
  return undefined;
};

export function formatCheckInError(error: unknown): FormattedCheckInError {
  const apiError = error && typeof error === 'object' ? (error as AttendanceApiError) : undefined;
  const code = typeof apiError?.code === 'string' ? apiError.code : undefined;
  const status = typeof apiError?.status === 'number' ? apiError.status : undefined;
  const retryAfterSeconds = extractRetryAfter(error);

  const buildCooldown = (resolvedCode: string): FormattedCheckInError => ({
    code: resolvedCode,
    action: 'cooldown',
    ...(retryAfterSeconds !== undefined ? { retryAfterSeconds } : {}),
    message:
      retryAfterSeconds !== undefined
        ? `Too many check-in attempts. Please wait ${retryAfterSeconds} seconds before trying again.`
        : 'Too many check-in attempts. Please wait a moment before trying again.',
  });

  switch (code as AttendanceCheckInErrorCode | undefined) {
    case 'QR_JWT_REQUIRED':
      return {
        code,
        action: 'rescan',
        message: 'Code-only check-in is disabled. Please scan the live QR code shown by your tutor.',
      };
    case 'INVALID_QR':
      return {
        code,
        action: 'rescan',
        message: 'This QR code is not valid for attendance. Please scan the live QR code shown by your tutor.',
      };
    case 'EXPIRED_CREDENTIAL':
      return {
        code,
        action: 'rescan',
        message: 'This QR code has expired. Please scan the refreshed QR code on screen.',
      };
    case 'MOBILE_DEVICE_REQUIRED':
      return {
        code,
        action: 'phone_only',
        message: 'Attendance QR check-in requires a mobile phone. Please open AttendChain on your phone to scan.',
      };
    case 'ALREADY_RECORDED':
      return {
        code,
        action: 'stop',
        message: 'Your attendance has already been recorded for this class session.',
      };
    case 'NOT_ELIGIBLE':
      return {
        code,
        action: 'stop',
        message: 'You are not enrolled in this class session. Please contact your tutor if this is unexpected.',
      };
    case 'ATTENDANCE_CLOSED':
      return {
        code,
        action: 'stop',
        message: 'Attendance for this class session is closed. Ask your tutor for manual assistance if needed.',
      };
    case 'ATTENDANCE_NOT_OPEN':
      return {
        code,
        action: 'retry',
        message: 'Attendance has not been opened yet for this session. Please wait for your tutor to open it.',
      };
    case 'SESSION_CANCELLED':
      return {
        code,
        action: 'stop',
        message: 'This class session has been cancelled.',
      };
    case 'SESSION_SUSPENDED':
      return {
        code,
        action: 'stop',
        message: 'This class session is currently suspended. Please check with your tutor.',
      };
    case 'SERVICE_UNAVAILABLE':
      return {
        code,
        action: 'retry',
        message: 'The attendance service is temporarily unavailable. Please try again in a moment.',
      };
    case 'RATE_LIMIT_EXCEEDED':
      return buildCooldown('RATE_LIMIT_EXCEEDED');
    case 'NO_ACTIVE_SESSION':
      return {
        code,
        action: 'rescan',
        message: 'No active attendance session was found for this QR code. Please scan the live QR code shown by your tutor.',
      };
    default:
      break;
  }

  if (status === 429) {
    return buildCooldown('RATE_LIMIT_EXCEEDED');
  }

  if (status === 422) {
    return { action: 'rescan', message: 'Check-in request could not be processed. Please scan the QR code again.' };
  }

  const rawMessage =
    error instanceof Error
      ? error.message
      : typeof error === 'string'
        ? error
        : typeof apiError?.message === 'string'
          ? apiError.message
          : '';

  return {
    ...(code ? { code } : {}),
    action: 'retry',
    message: rawMessage.trim() || 'Unable to submit attendance check-in. Please try again.',
  };
}
