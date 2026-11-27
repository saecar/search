import * as React from 'react';
import { NavLink, Link, useLocation, useNavigate } from 'react-router-dom';
import {
  Bot,
  BriefcaseBusiness,
  Building2,
  ClipboardCheck,
  FileSpreadsheet,
  FileText,
  Home,
  LayoutDashboard,
  LogIn,
  LogOut,
  Mail,
  Menu,
  Search,
  Sparkles,
  UserPlus,
} from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Sheet } from '@/components/ui/Sheet';
import { useAuth } from '@/features/auth/AuthContext';
import { cn } from '@/lib/cn';

interface NavItem {
  to: string;
  label: string;
  shortLabel?: string;
  icon: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  end?: boolean;
}

interface NavGroup {
  title: string;
  items: NavItem[];
}

export function AppShell({ children }: { children: React.ReactNode }): React.ReactElement {
  const { user, isAuthenticated, canAccessAutomation, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [mobileMenuOpen, setMobileMenuOpen] = React.useState(false);

  React.useEffect(() => {
    setMobileMenuOpen(false);
  }, [location.pathname]);

  const navGroups: NavGroup[] = React.useMemo(() => {
    const groups: NavGroup[] = [
      {
        title: 'Publik',
        items: [
          { to: '/', label: 'Beranda', icon: Home, end: true },
          { to: '/cari-pkl', label: 'Cari PKL', icon: Search },
        ],
      },
    ];

    if (isAuthenticated && user?.role === 'pelamar') {
      groups.push({
        title: 'Pelamar',
        items: [
          { to: '/pelamar', label: 'Dashboard Pelamar', shortLabel: 'Dashboard', icon: LayoutDashboard, end: true },
          { to: '/pelamar/lamaran', label: 'Lamaran Saya', shortLabel: 'Lamaran', icon: BriefcaseBusiness },
        ],
      });
    }

    if (isAuthenticated && user?.role === 'perusahaan') {
      groups.push({
        title: 'Perusahaan',
        items: [
          { to: '/perusahaan', label: 'Portal Perusahaan', shortLabel: 'Portal', icon: Building2, end: true },
        ],
      });
    }

    if (isAuthenticated && user?.role === 'admin') {
      groups.push({
        title: 'Admin',
        items: [
          { to: '/admin/perusahaan', label: 'Verifikasi Perusahaan', shortLabel: 'Verifikasi', icon: ClipboardCheck },
        ],
      });
    }

    if (isAuthenticated && canAccessAutomation) {
      groups.push({
        title: 'Automation',
        items: [
          { to: '/automation', label: 'Ringkasan', icon: Bot, end: true },
          { to: '/automation/imports', label: 'Import Excel', shortLabel: 'Import', icon: FileSpreadsheet },
          { to: '/automation/matches', label: 'Review Kecocokan', shortLabel: 'Cocok', icon: Sparkles },
          { to: '/automation/drafts', label: 'Draft & Antrean', shortLabel: 'Draft', icon: FileText },
          { to: '/automation/gmail', label: 'Koneksi Gmail', shortLabel: 'Gmail', icon: Mail },
        ],
      });
    }

    return groups;
  }, [isAuthenticated, user?.role, canAccessAutomation]);

  // Maksimal 5 item untuk bottom tab bar mobile (< 768px)
  const mobileTabItems: NavItem[] = React.useMemo(() => {
    if (!isAuthenticated || !user) {
      return [
        { to: '/', label: 'Beranda', icon: Home, end: true },
        { to: '/cari-pkl', label: 'Cari PKL', icon: Search },
        { to: '/login', label: 'Masuk', icon: LogIn },
        { to: '/register', label: 'Daftar', icon: UserPlus },
      ];
    }

    const items: NavItem[] = [
      { to: '/', label: 'Beranda', icon: Home, end: true },
      { to: '/cari-pkl', label: 'Cari PKL', icon: Search },
    ];

    if (user.role === 'pelamar') {
      items.push({ to: '/pelamar', label: 'Dashboard', icon: LayoutDashboard, end: true });
      if (!canAccessAutomation) {
        items.push({ to: '/pelamar/lamaran', label: 'Lamaran', icon: BriefcaseBusiness });
      }
    } else if (user.role === 'perusahaan') {
      items.push({ to: '/perusahaan', label: 'Portal', icon: Building2, end: true });
    } else if (user.role === 'admin') {
      items.push({ to: '/admin/perusahaan', label: 'Verifikasi', icon: ClipboardCheck });
    }

    if (canAccessAutomation) {
      items.push({ to: '/automation', label: 'Automation', icon: Bot, end: true });
    }

    return items.slice(0, 4);
  }, [isAuthenticated, user, canAccessAutomation]);

  const handleLogout = async (): Promise<void> => {
    await logout();
    navigate('/login');
  };

  return (
    <div className="min-h-screen bg-[var(--bg-page)] text-[var(--text-primary)]">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-3 focus:z-50 focus:rounded-[var(--radius-md)] focus:bg-[var(--accent-primary)] focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white"
      >
        Lewati ke konten utama
      </a>

      <div className="flex min-h-screen">
        {/* Sidebar Desktop 240px */}
        <aside
          aria-label="Navigasi utama"
          className="hidden md:flex md:w-[240px] md:shrink-0 md:flex-col md:border-r md:border-[var(--border-default)] md:bg-[var(--bg-surface)]"
        >
          <div className="flex h-14 items-center border-b border-[var(--border-default)] px-4">
            <Link
              to="/"
              className="flex items-center gap-2 text-base font-semibold text-[var(--text-primary)] no-underline"
            >
              <span className="flex h-7 w-7 items-center justify-center rounded-[var(--radius-sm)] bg-[var(--accent-primary)] text-xs font-semibold text-white">
                WP
              </span>
              <span>Web PKL</span>
            </Link>
          </div>

          <nav className="flex-1 overflow-y-auto p-3 flex flex-col gap-5">
            {navGroups.map((group) => (
              <div key={group.title} className="flex flex-col gap-1">
                <p className="px-3 text-xs leading-4 font-medium text-[var(--text-secondary)]">
                  {group.title}
                </p>
                {group.items.map((item) => {
                  const Icon = item.icon;
                  return (
                    <NavLink
                      key={item.to}
                      to={item.to}
                      end={item.end}
                      className={({ isActive }) =>
                        cn(
                          'flex min-h-11 items-center gap-2.5 rounded-[var(--radius-md)] px-3 py-2 text-sm leading-5 font-medium no-underline ui-transition',
                          isActive
                            ? 'bg-[var(--accent-tint)] text-[var(--accent-primary)]'
                            : 'text-[var(--text-primary)] hover:bg-[var(--bg-subtle)]',
                        )
                      }
                    >
                      <Icon className="h-4 w-4 shrink-0" aria-hidden />
                      <span className="truncate">{item.label}</span>
                    </NavLink>
                  );
                })}
              </div>
            ))}
          </nav>

          {isAuthenticated && user ? (
            <div className="border-t border-[var(--border-default)] p-3">
              <div className="mb-2 px-2">
                <p className="truncate text-sm font-medium text-[var(--text-primary)]">{user.name}</p>
                <p className="truncate text-xs text-[var(--text-secondary)]">{user.email}</p>
              </div>
              <Button
                variant="secondary"
                size="sm"
                className="w-full justify-start"
                onClick={handleLogout}
              >
                <LogOut className="h-4 w-4" aria-hidden="true" />
                <span>Keluar</span>
              </Button>
            </div>
          ) : null}
        </aside>

        {/* Area Kanan (Top bar + Main) */}
        <div className="flex min-w-0 flex-1 flex-col">
          <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-[var(--border-default)] bg-[var(--bg-surface)] px-4 md:px-6">
            <div className="flex items-center gap-2 md:hidden">
              <Link
                to="/"
                className="flex items-center gap-2 text-base font-semibold text-[var(--text-primary)] no-underline"
              >
                <span className="flex h-7 w-7 items-center justify-center rounded-[var(--radius-sm)] bg-[var(--accent-primary)] text-xs font-semibold text-white">
                  WP
                </span>
                <span>Web PKL</span>
              </Link>
            </div>

            <div className="hidden md:block text-sm text-[var(--text-secondary)]">
              Portal Pencarian Praktik Kerja Lapangan
            </div>

            <div className="flex items-center gap-2">
              {isAuthenticated && user ? (
                <div className="flex items-center gap-2">
                  <span className="hidden sm:inline text-sm font-medium text-[var(--text-primary)]">
                    {user.name}
                  </span>
                  <span className="rounded-[var(--radius-sm)] border border-[var(--border-default)] bg-[var(--bg-subtle)] px-2 py-0.5 text-xs font-medium text-[var(--text-secondary)]">
                    {user.role}
                  </span>
                  <Button
                    variant="ghost"
                    size="sm"
                    className="md:hidden"
                    aria-label="Buka menu navigasi"
                    onClick={() => setMobileMenuOpen(true)}
                  >
                    <Menu className="h-5 w-5" aria-hidden="true" />
                  </Button>
                </div>
              ) : (
                <div className="flex items-center gap-2">
                  <Button asChild variant="secondary" size="sm">
                    <Link to="/login">Masuk</Link>
                  </Button>
                  <Button asChild variant="primary" size="sm">
                    <Link to="/register">Daftar</Link>
                  </Button>
                </div>
              )}
            </div>
          </header>

          <main
            id="main-content"
            tabIndex={-1}
            className="mx-auto w-full max-w-[1200px] flex-1 p-4 pb-20 md:p-6 md:pb-8 focus:outline-none"
          >
            {children}
          </main>
        </div>
      </div>

      {/* Bottom Tab Bar Mobile (< 768px, maksimal 5 item) */}
      <nav
        aria-label="Navigasi bawah"
        className="fixed bottom-0 left-0 right-0 z-30 flex h-14 items-center border-t border-[var(--border-default)] bg-[var(--bg-surface)] md:hidden"
      >
        {mobileTabItems.map((item) => {
          const Icon = item.icon;
          return (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.end}
              className={({ isActive }) =>
                cn(
                  'flex min-h-11 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 px-1 text-[11px] leading-4 font-medium no-underline ui-transition',
                  isActive
                    ? 'bg-[var(--accent-tint)] text-[var(--accent-primary)]'
                    : 'text-[var(--text-secondary)]',
                )
              }
            >
              <Icon className="h-4 w-4 shrink-0" aria-hidden />
              <span className="max-w-full truncate">{item.shortLabel ?? item.label}</span>
            </NavLink>
          );
        })}

        {isAuthenticated ? (
          <button
            type="button"
            onClick={() => setMobileMenuOpen(true)}
            className="flex min-h-11 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 px-1 text-[11px] leading-4 font-medium text-[var(--text-secondary)] cursor-pointer"
          >
            <Menu className="h-4 w-4 shrink-0" aria-hidden="true" />
            <span className="max-w-full truncate">Menu</span>
          </button>
        ) : null}
      </nav>

      {/* Sheet Menu Mobile */}
      <Sheet
        open={mobileMenuOpen}
        onOpenChange={setMobileMenuOpen}
        title="Menu Navigasi"
        description={user ? `${user.name} (${user.email})` : undefined}
        mode="side-drawer"
      >
        <div className="flex flex-col gap-5">
          {navGroups.map((group) => (
            <div key={group.title} className="flex flex-col gap-1">
              <p className="px-2 text-xs font-medium text-[var(--text-secondary)]">
                {group.title}
              </p>
              {group.items.map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    className={({ isActive }) =>
                      cn(
                        'flex min-h-11 items-center gap-2.5 rounded-[var(--radius-md)] px-3 py-2 text-sm font-medium no-underline',
                        isActive
                          ? 'bg-[var(--accent-tint)] text-[var(--accent-primary)]'
                          : 'text-[var(--text-primary)] hover:bg-[var(--bg-subtle)]',
                      )
                    }
                  >
                    <Icon className="h-4 w-4 shrink-0" aria-hidden />
                    <span>{item.label}</span>
                  </NavLink>
                );
              })}
            </div>
          ))}

          {isAuthenticated ? (
            <div className="border-t border-[var(--border-default)] pt-4">
              <Button variant="secondary" className="w-full" onClick={handleLogout}>
                <LogOut className="h-4 w-4" aria-hidden="true" />
                <span>Keluar dari akun</span>
              </Button>
            </div>
          ) : null}
        </div>
      </Sheet>
    </div>
  );
}
