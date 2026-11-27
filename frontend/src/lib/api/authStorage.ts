const TOKEN_KEY = 'web_pkl_sanctum_token';
const EXPIRED_REASON_KEY = 'web_pkl_session_expired_reason';

export function getAuthToken(): string | null {
  try {
    return window.sessionStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setAuthToken(token: string): void {
  try {
    window.sessionStorage.setItem(TOKEN_KEY, token);
  } catch {
    // Abaikan jika sessionStorage tidak tersedia pada konteks uji tertentu.
  }
}

export function clearAuthToken(): void {
  try {
    window.sessionStorage.removeItem(TOKEN_KEY);
  } catch {
    // Abaikan jika sessionStorage tidak tersedia.
  }
}

export function setSessionExpiredNotice(message: string): void {
  try {
    window.sessionStorage.setItem(EXPIRED_REASON_KEY, message);
  } catch {
    // Abaikan.
  }
}

export function consumeSessionExpiredNotice(): string | null {
  try {
    const msg = window.sessionStorage.getItem(EXPIRED_REASON_KEY);
    if (msg) {
      window.sessionStorage.removeItem(EXPIRED_REASON_KEY);
    }
    return msg;
  } catch {
    return null;
  }
}
