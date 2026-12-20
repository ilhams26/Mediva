import { Link, useLocation } from 'react-router-dom';
import { ArrowRightOnRectangleIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { NAV } from '../config/nav';
import logo from '../assets/logo.png';

export function Sidebar({ onLogoutClick }) {
  const { user, logout } = useAuth();
  const location = useLocation();
  const navItems = NAV[user?.role] || NAV.staf;

  const handleLogout = () => {
    if (onLogoutClick) {
      onLogoutClick();
    } else {
      logout();
    }
  };

  return (
    <aside className="fixed inset-y-0 left-0 z-30 hidden w-[172px] flex-col bg-mediva-sidebar lg:flex">
      <div className="flex h-20 items-center justify-center border-b border-mediva-border/20 px-2.5">
        <img src={logo} alt="Mediva Logo" className="h-10 w-auto max-w-[136px] object-contain" />
      </div>
      
      <nav className="flex-1 space-y-1 p-2.5">
        {navItems.map((item) => {
          const isActive = location.pathname === item.to;
          const IconComponent = item.icon;
          
          return (
            <Link
              key={item.to}
              to={item.to}
              className={`group flex items-center gap-2 rounded-[10px] px-2.5 py-2 text-[13px] font-semibold transition-all duration-200 ${
                isActive
                  ? 'bg-mediva-primary text-white shadow-sm'
                  : 'text-mediva-sidebar-text hover:translate-x-1 hover:bg-mediva-primary/10'
              }`}
            >
              <IconComponent className="h-5 w-5 shrink-0 transition-transform duration-200 group-hover:scale-105" aria-hidden="true" />
              <span className="truncate">{item.label}</span>
            </Link>
          );
        })}
      </nav>
      
      <div className="border-t border-mediva-border/20 p-2.5">
        <button
          onClick={handleLogout}
          type="button"
          className="flex w-full items-center gap-2 rounded-[10px] px-2.5 py-2 text-[13px] font-semibold text-mediva-sidebar-text transition-colors hover:bg-red-50 hover:text-red-600"
        >
          <ArrowRightOnRectangleIcon className="h-5 w-5 shrink-0" aria-hidden="true" />
          <span>Logout</span>
        </button>
      </div>
    </aside>
  );
}
