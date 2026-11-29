import { ArrowRightOnRectangleIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { NAV } from '../config/nav';
import { NavMenu } from './NavMenu';
import logo from '../assets/logo.png';

export function Sidebar({ onLogoutClick }) {
  const { user, logout } = useAuth();
  const navItems = NAV[user?.role] || NAV.staf;

  const handleLogout = () => {
    if (onLogoutClick) {
      onLogoutClick();
    } else {
      logout();
    }
  };

  return (
    <aside className="fixed inset-y-0 left-0 z-30 hidden w-[260px] flex-col border-r border-mediva-border/40 bg-mediva-sidebar lg:flex">
      <div className="flex h-24 items-center justify-center border-b border-mediva-border/30 px-6">
        <img
          src={logo}
          alt="Mediva Logo"
          className="h-14 w-auto max-w-[190px] object-contain"
        />
      </div>

      <NavMenu items={navItems} />

      <div className="border-t border-mediva-border/30 p-4">
        <button
          onClick={handleLogout}
          type="button"
          className="flex w-full items-center gap-3 rounded-mediva-md px-4 py-2.5 text-[13px] font-semibold text-mediva-sidebar-text transition-colors hover:bg-red-50 hover:text-red-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500"
        >
          <ArrowRightOnRectangleIcon className="h-5 w-5 shrink-0" aria-hidden="true" />
          <span>Logout</span>
        </button>
      </div>
    </aside>
  );
}
