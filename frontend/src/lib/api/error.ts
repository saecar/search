export type FieldErrors = Record<string, string[]>;

export class ApiError extends Error {
  public readonly status: number;
  public readonly fieldErrors: FieldErrors;
  public readonly retryAfterSeconds: number | null;
  public readonly rawBody: unknown;

  constructor(options: {
    status: number;
    message: string;
    fieldErrors?: FieldErrors;
    retryAfterSeconds?: number | null;
    rawBody?: unknown;
  }) {
    super(options.message);
    this.name = 'ApiError';
    this.status = options.status;
    this.fieldErrors = options.fieldErrors ?? {};
    this.retryAfterSeconds = options.retryAfterSeconds ?? null;
    this.rawBody = options.rawBody ?? null;
  }
}

export function parseRetryAfterHeader(headerValue: string | null): number {
  if (!headerValue) {
    return 30;
  }
  const seconds = Number.parseInt(headerValue, 10);
  if (Number.isFinite(seconds) && seconds > 0) {
    return seconds;
  }
  const parsedDate = Date.parse(headerValue);
  if (!Number.isNaN(parsedDate)) {
    const diff = Math.ceil((parsedDate - Date.now()) / 1000);
    return diff > 0 ? diff : 1;
  }
  return 30;
}

export function extractFieldError(error: unknown, field: string): string | undefined {
  if (!(error instanceof ApiError)) {
    return undefined;
  }
  const messages = error.fieldErrors[field];
  return messages && messages.length > 0 ? messages[0] : undefined;
}
