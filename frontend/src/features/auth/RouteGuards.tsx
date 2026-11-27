import * as React from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { useAuth } from '@/features/auth/AuthContext';

export function RequireAuth({ children }: { children: React.ReactElement }): React.ReactElement {
  const { isAuthenticated, isLoading, sessionExpired } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return (
      <div className="mx-auto max-w-[1200px] p-4 md:p-6">
        <CardListSkeleton rows={3} />
      </div>
    );
  }

  if (sessionExpired) {
    return <Navigate to="/sesi-berakhir" state={{ from: location }} replace />;
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  return children;
}

export function RequireRole({
  roles,
  children,
}: {
  roles: Array<'pelamar' | 'perusahaan' | 'admin'>;
  children: React.ReactElement;
}): React.ReactElement {
  const { user, isLoading, isAuthenticated, sessionExpired } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return (
      <div className="mx-auto max-w-[1200px] p-4 md:p-6">
        <CardListSkeleton rows={3} />
      </div>
    );
  }

  if (sessionExpired) {
    return <Navigate to="/sesi-berakhir" state={{ from: location }} replace />;
  }

  if (!isAuthenticated || !user) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  if (!roles.includes(user.role as 'pelamar' | 'perusahaan' | 'admin')) {
    return <Navigate to="/akses-ditolak" replace />;
  }

  return children;
}

export function RequireAutomation({
  children,
}: {
  children: React.ReactElement;
}): React.ReactElement {
  const { isAuthenticated, isLoading, canAccessAutomation, sessionExpired } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return (
      <div className="mx-auto max-w-[1200px] p-4 md:p-6">
        <CardListSkeleton rows={3} />
      </div>
    );
  }

  if (sessionExpired) {
    return <Navigate to="/sesi-berakhir" state={{ from: location }} replace />;
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  if (!canAccessAutomation) {
    return <Navigate to="/akses-ditolak" replace />;
  }

  return children;
}
