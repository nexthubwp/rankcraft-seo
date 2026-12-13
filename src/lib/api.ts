export interface ApiConfig {
  restUrl: string;
  nonce: string;
}

let config: ApiConfig = { restUrl: '/wp-json/rankcraft-seo/v1/', nonce: '' };

export function configureApi(c: ApiConfig): void {
  config = c;
}

export class ApiError extends Error {
  status: number;
  code: string;
  constructor(message: string, status: number, code: string) {
    super(message);
    this.status = status;
    this.code = code;
  }
}

type Query = Record<string, string | number | boolean | undefined | null>;

function buildUrl(path: string, query?: Query): string {
  const base = path.startsWith('http') ? path : config.restUrl + path.replace(/^\//, '');
  const url = new URL(base, window.location.origin);
  if (query) {
    Object.entries(query).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, String(v));
    });
  }
  return url.toString();
}

async function request<T>(method: string, path: string, body?: unknown, query?: Query, signal?: AbortSignal): Promise<T> {
  const res = await fetch(buildUrl(path, query), {
    method,
    credentials: 'same-origin',
    signal,
    headers: {
      'X-WP-Nonce': config.nonce,
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  const text = await res.text();
  let data: unknown = null;
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    throw new ApiError('Unexpected response from the server.', res.status, 'invalid_json');
  }
  if (!res.ok) {
    const err = (data ?? {}) as { message?: string; code?: string };
    throw new ApiError(err.message || `Request failed (${res.status})`, res.status, err.code || 'error');
  }
  return data as T;
}

export const api = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) => request<T>('GET', path, undefined, query, signal),
  post: <T>(path: string, body: unknown = {}, signal?: AbortSignal) => request<T>('POST', path, body, undefined, signal),
  del: <T>(path: string, body?: unknown) => request<T>('DELETE', path, body),
};
