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
<<<<<<< HEAD
    <aside className="fixed inset-y-0 left-0 z-30 hidden w-[260px] flex-col bg-mediva-sidebar lg:flex">
      <div className="flex h-24 items-center justify-center border-b border-mediva-border/20 px-6">
        <img src={logo} alt="Mediva Logo" className="h-17 w-auto max-w-[200px] object-contain" />
      </div>
      
      <nav className="flex-1 space-y-1 p-4">
=======
    <aside className="fixed inset-y-0 left-0 z-30 hidden w-[205px] flex-col bg-mediva-sidebar lg:flex">
      <div className="flex h-20 items-center justify-center border-b border-mediva-border/20 px-4">
        <img src={logo} alt="Mediva Logo" className="h-12 w-auto max-w-[155px] object-contain" />
      </div>
      
      <nav className="flex-1 space-y-1 p-3">
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        {navItems.map((item) => {
          const isActive = location.pathname === item.to;
          const IconComponent = item.icon;
          
          return (
            <Link
              key={item.to}
              to={item.to}
<<<<<<< HEAD
              className={`group flex items-center gap-3 rounded-[12px] px-4 py-2.5 text-[13px] font-semibold transition-all duration-200 ${
=======
              className={`group flex items-center gap-2.5 rounded-[10px] px-3 py-2.5 text-[13px] font-semibold transition-all duration-200 ${
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                isActive
                  ? 'bg-mediva-primary text-white shadow-sm'
                  : 'text-mediva-sidebar-text hover:translate-x-1 hover:bg-mediva-primary/10'
              }`}
            >
              <IconComponent className="h-5 w-5 shrink-0 transition-transform duration-200 group-hover:scale-105" aria-hidden="true" />
<<<<<<< HEAD
              <span>{item.label}</span>
=======
              <span className="truncate">{item.label}</span>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
            </Link>
          );
        })}
      </nav>
      
<<<<<<< HEAD
      <div className="border-t border-mediva-border/20 p-4">
        <button
          onClick={handleLogout}
          type="button"
          className="flex w-full items-center gap-3 rounded-[12px] px-4 py-2.5 text-[13px] font-semibold text-mediva-sidebar-text transition-colors hover:bg-red-50 hover:text-red-600"
=======
      <div className="border-t border-mediva-border/20 p-3">
        <button
          onClick={handleLogout}
          type="button"
          className="flex w-full items-center gap-2.5 rounded-[10px] px-3 py-2.5 text-[13px] font-semibold text-mediva-sidebar-text transition-colors hover:bg-red-50 hover:text-red-600"
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        >
          <ArrowRightOnRectangleIcon className="h-5 w-5 shrink-0" aria-hidden="true" />
          <span>Logout</span>
        </button>
      </div>
    </aside>
  );
}
