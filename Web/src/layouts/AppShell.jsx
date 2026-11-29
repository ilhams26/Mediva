import { useEffect, useState } from 'react';
import {
  Bars3Icon,
  XMarkIcon,
  UserCircleIcon,
  ArrowRightOnRectangleIcon,
} from '@heroicons/react/24/outline';
import { Sidebar } from '../components/Sidebar';
import { NavMenu } from '../components/NavMenu';
import { LogoutConfirmModal } from '../components/LogoutConfirmModal';
import { useAuth } from '../hooks/useAuth';
import { NAV } from '../config/nav';
import logo from '../assets/logo.png';

export function AppShell({ children }) {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [logoutModalOpen, setLogoutModalOpen] = useState(false);
  const { user, logout } = useAuth();
  const navItems = NAV[user?.role] || NAV.staf;
  const roleLabel = user?.role === 'admin' ? 'ADMIN' : 'STAF';

  useEffect(() => {
    if (!mobileMenuOpen) return undefined;

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setMobileMenuOpen(false);
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [mobileMenuOpen]);

  return (
    <div className="min-h-screen bg-mediva-page font-sans text-mediva-text">
      <Sidebar onLogoutClick={() => setLogoutModalOpen(true)} />

      <div className="flex min-h-screen flex-col lg:pl-[260px]">
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-mediva-border-soft bg-white/95 px-4 shadow-sm backdrop-blur lg:hidden">
          <button
            type="button"
            onClick={() => setMobileMenuOpen(true)}
            className="rounded-mediva-sm p-2 text-mediva-text transition-colors hover:bg-mediva-page focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary"
            aria-label="Buka menu navigasi"
          >
            <Bars3Icon className="h-6 w-6" aria-hidden="true" />
          </button>

          <img src={logo} alt="Mediva Logo" className="h-9 w-auto object-contain" />

          <div className="flex items-center gap-2">
            <span className="rounded-mediva-xs bg-mediva-chip px-2 py-0.5 text-[11px] font-bold text-mediva-primary">
              {roleLabel}
            </span>
            <UserCircleIcon className="h-7 w-7 text-mediva-primary" aria-hidden="true" />
          </div>
        </header>

        <main className="min-w-0 flex-1 p-4 sm:p-6 lg:p-8">
          <div className="mx-auto w-full max-w-[1440px]">{children}</div>
        </main>
      </div>

      {mobileMenuOpen && (
        <div
          className="fixed inset-0 z-40 lg:hidden"
          role="dialog"
          aria-modal="true"
          aria-label="Menu navigasi"
        >
          <div
            className="fixed inset-0 bg-mediva-text/45 backdrop-blur-[2px]"
            onClick={() => setMobileMenuOpen(false)}
            aria-hidden="true"
          />
          <aside className="fixed inset-y-0 left-0 z-50 flex w-[270px] max-w-[85vw] flex-col bg-mediva-sidebar shadow-mediva-modal">
            <div className="flex h-16 items-center justify-between border-b border-mediva-border/30 px-4">
              <img src={logo} alt="Mediva Logo" className="h-9 w-auto object-contain" />
              <button
                type="button"
                onClick={() => setMobileMenuOpen(false)}
                className="rounded-mediva-sm p-2 text-mediva-text transition-colors hover:bg-mediva-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary"
                aria-label="Tutup menu navigasi"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <NavMenu items={navItems} onItemClick={() => setMobileMenuOpen(false)} />

            <div className="border-t border-mediva-border/30 p-4">
              <button
                type="button"
                onClick={() => {
                  setMobileMenuOpen(false);
                  setLogoutModalOpen(true);
                }}
                className="flex w-full items-center gap-3 rounded-mediva-md px-4 py-2.5 text-[13px] font-semibold text-mediva-sidebar-text transition-colors hover:bg-red-50 hover:text-red-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500"
              >
                <ArrowRightOnRectangleIcon className="h-5 w-5 shrink-0" aria-hidden="true" />
                <span>Logout</span>
              </button>
            </div>
          </aside>
        </div>
      )}

      <LogoutConfirmModal
        isOpen={logoutModalOpen}
        onClose={() => setLogoutModalOpen(false)}
        onConfirm={() => {
          setLogoutModalOpen(false);
          logout();
        }}
      />
    </div>
  );
}
