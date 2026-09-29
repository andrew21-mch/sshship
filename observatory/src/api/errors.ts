export class ApiError extends Error {
  readonly status: number;
  readonly payload: unknown;

  constructor(message: string, status: number, payload: unknown = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.payload = payload;
  }

  get isUnauthorized(): boolean {
    return this.status === 401;
  }

  get isForbidden(): boolean {
    return this.status === 403;
  }
}

export function messageFromPayload(json: unknown, fallback: string): string {
  if (typeof json !== 'object' || json === null) {
    return fallback;
  }

  const obj = json as Record<string, unknown>;

  // Prefer field errors (Laravel 422) over the generic "The given data was invalid."
  const errors = obj.errors;
  if (typeof errors === 'object' && errors !== null) {
    for (const value of Object.values(errors as Record<string, unknown>)) {
      if (Array.isArray(value) && typeof value[0] === 'string' && value[0].trim() !== '') {
        return value[0];
      }
    }
  }

  if (typeof obj.message === 'string' && obj.message.trim() !== '') {
    return obj.message;
  }

  if (typeof obj.error === 'string' && obj.error.trim() !== '') {
    return obj.error;
  }

  return fallback;
}
