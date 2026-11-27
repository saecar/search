import createClient, { type Middleware } from 'openapi-fetch';
import { emitToast } from '@/components/ui/toastEmitter';
import {
  clearAuthToken,
  getAuthToken,
  setSessionExpiredNotice,
} from '@/lib/api/authStorage';
import { ApiError, type FieldErrors, parseRetryAfterHeader } from '@/lib/api/error';
import { setRateLimitCooldown } from '@/lib/api/rateLimitStore';
import type { paths } from '@/lib/api/schema';

export function resolveApiServerBaseUrl(): string {
  const configured =
    (import.meta.env.VITE_API_BASE_URL as string | undefined)?.trim() ||
    'http://localhost:8000/api/v1';
  const normalized = configured.replace(/\/+$/, '');
  return normalized.endsWith('/v1') ? normalized.slice(0, -3) : normalized;
}

export function resolveApiV1BaseUrl(): string {
  return `${resolveApiServerBaseUrl()}/v1`;
}

type UnauthorizedHandler = () => void;
let unauthorizedHandler: UnauthorizedHandler | null = null;

export function registerUnauthorizedHandler(handler: UnauthorizedHandler | null): void {
  unauthorizedHandler = handler;
}

function resolveCooldownScope(method: string, url: string): string {
  if (url.includes('/auth/login')) return 'auth.login';
  if (url.includes('/auth/register')) return 'auth.register';
  if (url.includes('/cv/scan')) return 'cv.scan';
  if (url.includes('/automation/imports')) return 'automation.import';
  if (url.includes('/automation/matches') && method === 'POST') return 'automation.ai';
  if (url.includes('/automation/drafts/generate')) return 'automation.ai';
  if (url.includes('/automation/queue/send-now')) return 'automation.send_now';
  return `${method.toLowerCase()}:${new URL(url, 'http://localhost').pathname}`;
}

export async function throwApiErrorFromResponse(
  response: Response,
  requestMethod = 'GET',
  requestUrl = response.url,
): Promise<never> {
  let payload: unknown = null;
  const contentType = response.headers.get('content-type') || '';

  if (contentType.includes('application/json')) {
    try {
      payload = await response.json();
    } catch {
      payload = null;
    }
  } else {
    try {
      const text = await response.text();
      if (text) {
        payload = { message: text };
      }
    } catch {
      payload = null;
    }
  }

  const record =
    payload && typeof payload === 'object' ? (payload as Record<string, unknown>) : null;
  const serverMessage =
    typeof record?.message === 'string' && record.message.trim()
      ? record.message
      : `Permintaan gagal dengan kode ${response.status}.`;
  const rawErrors = record?.errors;
  const fieldErrors: FieldErrors = {};

  if (rawErrors && typeof rawErrors === 'object') {
    for (const [key, val] of Object.entries(rawErrors as Record<string, unknown>)) {
      if (Array.isArray(val)) {
        fieldErrors[key] = val.map((item) => String(item));
      } else if (typeof val === 'string') {
        fieldErrors[key] = [val];
      }
    }
  }

  if (response.status === 401) {
    clearAuthToken();
    const expiredMessage = 'Sesi berakhir, silakan masuk lagi.';
    setSessionExpiredNotice(expiredMessage);
    unauthorizedHandler?.();
    throw new ApiError({
      status: 401,
      message: expiredMessage,
      rawBody: payload,
    });
  }

  if (response.status === 429) {
    const retryAfterSeconds = parseRetryAfterHeader(response.headers.get('Retry-After'));
    const scope = resolveCooldownScope(requestMethod, requestUrl);
    setRateLimitCooldown(scope, retryAfterSeconds);
    emitToast({
      title: 'Batas permintaan tercapai',
      description: `Terlalu banyak permintaan. Coba lagi dalam ${retryAfterSeconds} detik.`,
      tone: 'warning',
    });
    throw new ApiError({
      status: 429,
      message: `Terlalu banyak permintaan. Tunggu ${retryAfterSeconds} detik sebelum mencoba lagi.`,
      retryAfterSeconds,
      rawBody: payload,
    });
  }

  throw new ApiError({
    status: response.status,
    message: serverMessage,
    fieldErrors,
    rawBody: payload,
  });
}

const authMiddleware: Middleware = {
  async onRequest({ request }) {
    const token = getAuthToken();
    request.headers.set('Accept', 'application/json');
    if (token) {
      request.headers.set('Authorization', `Bearer ${token}`);
    }
    return request;
  },
};

export const apiClient = createClient<paths>({
  baseUrl: resolveApiServerBaseUrl(),
  credentials: 'include',
  fetch: (request) => globalThis.fetch(request),
});

apiClient.use(authMiddleware);

export function assertApiSuccess<T>(result: { data?: T; error?: unknown; response: Response }): T {
  if (result.data !== undefined && result.response.ok) {
    return result.data;
  }

  throw new ApiError({
    status: result.response.status,
    message: 'Respons API tidak valid.',
    rawBody: result.error,
  });
}

export async function callApi<T>(
  promise: Promise<{ data?: T; error?: unknown; response: Response }>,
  method = 'GET',
): Promise<T> {
  const result = await promise;
  if (result.response.ok && result.data !== undefined) {
    return result.data;
  }

  const errPayload = result.error as Record<string, unknown> | undefined;
  if (result.response.status === 401) {
    clearAuthToken();
    const expiredMessage = 'Sesi berakhir, silakan masuk lagi.';
    setSessionExpiredNotice(expiredMessage);
    unauthorizedHandler?.();
    throw new ApiError({ status: 401, message: expiredMessage, rawBody: errPayload });
  }

  if (result.response.status === 429) {
    const retryAfterSeconds = parseRetryAfterHeader(result.response.headers.get('Retry-After'));
    const scope = resolveCooldownScope(method, result.response.url);
    setRateLimitCooldown(scope, retryAfterSeconds);
    emitToast({
      title: 'Batas permintaan tercapai',
      description: `Terlalu banyak permintaan. Coba lagi dalam ${retryAfterSeconds} detik.`,
      tone: 'warning',
    });
    throw new ApiError({
      status: 429,
      message: `Terlalu banyak permintaan. Tunggu ${retryAfterSeconds} detik sebelum mencoba lagi.`,
      retryAfterSeconds,
      rawBody: errPayload,
    });
  }

  const serverMessage =
    typeof errPayload?.message === 'string' && errPayload.message.trim()
      ? errPayload.message
      : `Permintaan gagal dengan kode ${result.response.status}.`;
  const rawErrors = errPayload?.errors;
  const fieldErrors: FieldErrors = {};

  if (rawErrors && typeof rawErrors === 'object') {
    for (const [key, val] of Object.entries(rawErrors as Record<string, unknown>)) {
      if (Array.isArray(val)) {
        fieldErrors[key] = val.map((item) => String(item));
      } else if (typeof val === 'string') {
        fieldErrors[key] = [val];
      }
    }
  }

  throw new ApiError({
    status: result.response.status,
    message: serverMessage,
    fieldErrors,
    rawBody: errPayload,
  });
}

export async function fetchV1Json<T>(
  pathWithLeadingSlash: string,
  options?: {
    method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    query?: Record<string, string | number | boolean | undefined | null>;
    body?: FormData | Record<string, unknown>;
  },
): Promise<T> {
  const base = resolveApiV1BaseUrl();
  const url = new URL(`${base}${pathWithLeadingSlash}`);

  if (options?.query) {
    for (const [key, val] of Object.entries(options.query)) {
      if (val !== undefined && val !== null && val !== '') {
        url.searchParams.set(key, String(val));
      }
    }
  }

  const token = getAuthToken();
  const headers = new Headers({
    Accept: 'application/json',
  });
  if (token) {
    headers.set('Authorization', `Bearer ${token}`);
  }

  let requestBody: BodyInit | undefined;
  if (options?.body instanceof FormData) {
    requestBody = options.body;
  } else if (options?.body !== undefined) {
    headers.set('Content-Type', 'application/json');
    requestBody = JSON.stringify(options.body);
  }

  const method = options?.method ?? 'GET';
  const response = await fetch(url.toString(), {
    method,
    headers,
    body: requestBody,
    credentials: 'include',
  });

  if (!response.ok) {
    return throwApiErrorFromResponse(response, method, url.toString());
  }

  if (response.status === 204) {
    return undefined as T;
  }

  return (await response.json()) as T;
}
