import * as React from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
  clearAuthToken,
  getAuthToken,
  setAuthToken,
} from '@/lib/api/authStorage';
import { apiClient, callApi, registerUnauthorizedHandler } from '@/lib/api/client';
import type { LoginResponse, MeResponse, RegisterResponse, UserResource } from '@/lib/api/types';

export interface LoginPayload {
  email: string;
  password: string;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  role: 'pelamar' | 'perusahaan';
}

export interface AuthContextValue {
  token: string | null;
  user: UserResource | null;
  canAccessAutomation: boolean;
  isLoading: boolean;
  isAuthenticated: boolean;
  sessionExpired: boolean;
  clearSessionExpiredFlag: () => void;
  login: (payload: LoginPayload) => Promise<LoginResponse>;
  register: (payload: RegisterPayload) => Promise<RegisterResponse>;
  logout: () => Promise<void>;
  refreshMe: () => Promise<MeResponse | null>;
}

const AuthContext = React.createContext<AuthContextValue | null>(null);

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth(): AuthContextValue {
  const ctx = React.useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth harus dipakai di dalam AuthProvider.');
  }
  return ctx;
}

export function AuthProvider({ children }: { children: React.ReactNode }): React.ReactElement {
  const queryClient = useQueryClient();
  const [token, setToken] = React.useState<string | null>(() => getAuthToken());
  const [user, setUser] = React.useState<UserResource | null>(null);
  const [canAccessAutomation, setCanAccessAutomation] = React.useState<boolean>(false);
  const [isLoading, setIsLoading] = React.useState<boolean>(() => Boolean(getAuthToken()));
  const [sessionExpired, setSessionExpired] = React.useState<boolean>(false);

  const resetLocalAuth = React.useCallback(
    (expired = false) => {
      clearAuthToken();
      setToken(null);
      setUser(null);
      setCanAccessAutomation(false);
      setSessionExpired(expired);
      queryClient.clear();
    },
    [queryClient],
  );

  React.useEffect(() => {
    registerUnauthorizedHandler(() => {
      resetLocalAuth(true);
    });
    return () => {
      registerUnauthorizedHandler(null);
    };
  }, [resetLocalAuth]);

  const refreshMe = React.useCallback(async (): Promise<MeResponse | null> => {
    const activeToken = getAuthToken();
    if (!activeToken) {
      setIsLoading(false);
      return null;
    }

    setIsLoading(true);
    try {
      const data = await callApi(apiClient.GET('/v1/me'));
      setUser(data.user);
      setCanAccessAutomation(Boolean(data.can_access_automation));
      setSessionExpired(false);
      return data;
    } catch {
      return null;
    } finally {
      setIsLoading(false);
    }
  }, []);

  React.useEffect(() => {
    if (token && !user) {
      void refreshMe();
    } else if (!token) {
      setIsLoading(false);
    }
  }, [token, user, refreshMe]);

  const login = React.useCallback(async (payload: LoginPayload): Promise<LoginResponse> => {
    const data = await callApi(
      apiClient.POST('/v1/auth/login', { body: payload }),
      'POST',
    );
    setAuthToken(data.access_token);
    setToken(data.access_token);
    setUser(data.user);
    setCanAccessAutomation(Boolean(data.user.can_access_automation));
    setSessionExpired(false);
    return data;
  }, []);

  const register = React.useCallback(async (payload: RegisterPayload): Promise<RegisterResponse> => {
    const data = await callApi(
      apiClient.POST('/v1/auth/register', { body: payload }),
      'POST',
    );
    setAuthToken(data.access_token);
    setToken(data.access_token);
    setUser(data.user);
    setCanAccessAutomation(Boolean(data.user.can_access_automation));
    setSessionExpired(false);
    return data;
  }, []);

  const logout = React.useCallback(async (): Promise<void> => {
    try {
      if (getAuthToken()) {
        await callApi(apiClient.POST('/v1/auth/logout'), 'POST');
      }
    } catch {
      // Tetap bersihkan sesi lokal walau server mengembalikan error.
    } finally {
      resetLocalAuth(false);
    }
  }, [resetLocalAuth]);

  const clearSessionExpiredFlag = React.useCallback(() => {
    setSessionExpired(false);
  }, []);

  return (
    <AuthContext.Provider
      value={{
        token,
        user,
        canAccessAutomation,
        isLoading,
        isAuthenticated: Boolean(token && user),
        sessionExpired,
        clearSessionExpiredFlag,
        login,
        register,
        logout,
        refreshMe,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}
