import { afterEach, describe, expect, it, vi } from 'vitest';
import { captureBrowserLocation, formatCheckInError, isLikelyMobilePhone } from '../../src/services/attendanceDevice';

afterEach(() => vi.unstubAllGlobals());
function device(userAgent: string, userAgentData?: { mobile: boolean; platform?: string }, maxTouchPoints = 5) {
  vi.stubGlobal('navigator', { userAgent, userAgentData, maxTouchPoints });
  vi.stubGlobal('matchMedia', (query: string) => ({ matches: query.includes('coarse') }));
}

describe('phone-only check-in guard', () => {
  it.each([
    ['iPhone Safari', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile Safari', true],
    ['Android Chrome', 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit Chrome Mobile Safari', true],
    ['Android tablet', 'Mozilla/5.0 (Linux; Android 14; Pixel Tablet) AppleWebKit Chrome Safari', false],
    ['Samsung tablet with mobile token', 'Mozilla/5.0 (Linux; Android 14; SM-T970) Chrome Mobile Safari', false],
    ['iPad Safari', 'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) Mobile Safari', false],
    ['iPad desktop mode', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) Safari', false],
    ['Windows desktop', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome Safari', false],
    ['Linux desktop', 'Mozilla/5.0 (X11; Linux x86_64) Chrome Safari', false],
    ['CLI', 'curl/8.0', false],
    ['missing user agent', '', false],
  ])('%s', (_name, ua, expected) => {
    device(ua);
    expect(isLikelyMobilePhone()).toBe(expected);
  });
  it('does not let a mobile client hint override a desktop or tablet user agent', () => {
    device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Mobile', { mobile: true, platform: 'Windows' });
    expect(isLikelyMobilePhone()).toBe(false);
    device('Mozilla/5.0 (Linux; Android 14; SM-T970) Mobile Safari', { mobile: true, platform: 'Android' });
    expect(isLikelyMobilePhone()).toBe(false);
  });
  it('rejects an explicit non-mobile client hint and a fine-pointer desktop', () => {
    device('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile Safari', { mobile: false, platform: 'iOS' });
    expect(isLikelyMobilePhone()).toBe(false);
    device('Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome Mobile Safari', undefined, 0);
    vi.stubGlobal('matchMedia', (query: string) => ({ matches: query === '(pointer: fine)' }));
    expect(isLikelyMobilePhone()).toBe(false);
  });
});

describe('check-in error and location policy', () => {
  it.each([
    ['QR_JWT_REQUIRED', 'rescan'], ['INVALID_QR', 'rescan'], ['EXPIRED_CREDENTIAL', 'rescan'],
    ['MOBILE_DEVICE_REQUIRED', 'phone_only'], ['ALREADY_RECORDED', 'stop'], ['NOT_ELIGIBLE', 'stop'],
    ['ATTENDANCE_CLOSED', 'stop'], ['ATTENDANCE_NOT_OPEN', 'retry'], ['SESSION_CANCELLED', 'stop'],
    ['SESSION_SUSPENDED', 'stop'], ['SERVICE_UNAVAILABLE', 'retry'], ['RATE_LIMIT_EXCEEDED', 'cooldown'],
    ['NO_ACTIVE_SESSION', 'rescan'],
  ])('maps %s before HTTP status', (code, action) => {
    expect(formatCheckInError({ code, status: 422 }).action).toBe(action);
    expect(formatCheckInError({ code, status: 409 }).action).toBe(action);
  });
  it('honours a body retry delay without requiring cross-origin Retry-After headers', () => {
    expect(formatCheckInError({ status: 429, retryAfterSeconds: 12.2 })).toMatchObject({ action: 'cooldown', retryAfterSeconds: 13 });
  });
  it('omits unavailable or invalid GPS instead of blocking check-in', async () => {
    vi.stubGlobal('navigator', {});
    await expect(captureBrowserLocation()).resolves.toBeNull();
    vi.stubGlobal('navigator', { geolocation: { getCurrentPosition: (_ok: PositionCallback, fail: PositionErrorCallback) => fail({} as GeolocationPositionError) } });
    await expect(captureBrowserLocation()).resolves.toBeNull();
    vi.stubGlobal('navigator', { geolocation: { getCurrentPosition: (ok: PositionCallback) => ok({ coords: { latitude: 91, longitude: 100, accuracy: 5 } } as GeolocationPosition) } });
    await expect(captureBrowserLocation()).resolves.toBeNull();
  });
  it('retains paired coordinates while omitting an invalid accuracy', async () => {
    vi.stubGlobal('navigator', { geolocation: { getCurrentPosition: (ok: PositionCallback) => ok({ coords: { latitude: 3, longitude: 101, accuracy: 100001 } } as GeolocationPosition) } });
    await expect(captureBrowserLocation()).resolves.toEqual({ latitude: 3, longitude: 101, location_accuracy_meters: null });
  });
});
