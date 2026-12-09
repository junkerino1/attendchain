export class HttpError extends Error {
  constructor(message: string, public status: number, public fields: Record<string, string[]> = {}, public retryAt = 0) {
    super(message); this.name = 'HttpError';
  }
}

export async function responseError(response: Response): Promise<HttpError> {
  const raw = await response.json().catch(() => ({}));
  const candidate = raw?.data?.errors ?? raw?.errors;
  const fields: Record<string, string[]> = {};
  if (candidate && typeof candidate === 'object') for (const [key, value] of Object.entries(candidate)) {
    if (Array.isArray(value)) fields[key] = value.filter((message): message is string => typeof message === 'string');
  }
  const retry = response.headers.get('Retry-After');
  const retryAt = response.status === 429 ? retry && /^\d+$/.test(retry)
    ? Date.now() + Number(retry) * 1000 : retry && Number.isFinite(Date.parse(retry)) ? Date.parse(retry) : Date.now() + 60_000 : 0;
  const message = typeof raw?.message === 'string' ? raw.message : typeof raw?.desc === 'string' ? raw.desc : 'Request failed.';
  return new HttpError(response.status === 403 ? `Access denied. ${message}` : Object.values(fields).flat()[0] ?? message, response.status, fields, retryAt);
}
