import { useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  ExclamationTriangleIcon,
  ClockIcon,
  XCircleIcon,
} from '@heroicons/react/24/outline';
import { EmptyState } from './EmptyState';
import { NotificationSkeleton } from './Skeleton';

const formatDateId = (dateStr) => {
  if (!dateStr) return '-';
  const d = new Date(`${dateStr}T00:00:00`);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
};

export function DashboardNotifications({ notifications, loading = false, role = 'staf' }) {
  const navigate = useNavigate();

  const items = useMemo(() => {
    const lowStock = notifications?.low_stock ?? [];
    const expiringSoon = notifications?.expiring_soon ?? [];
    const expired = notifications?.expired ?? [];

    return [
      ...expired.map((item) => ({
        id: item.id,
        category: 'expired',
        title: item.nama_obat,
        detail: `Batch ${item.batch_number} · Kedaluwarsa ${formatDateId(item.expired_date)}`,
        badge: 'Kedaluwarsa',
        targetRoute: role === 'staf' ? '/stok' : '/obat/data',
      })),
      ...expiringSoon.map((item) => ({
        id: item.id,
        category: 'expiring_soon',
        title: item.nama_obat,
        detail: `Batch ${item.batch_number} · Kedaluwarsa ${formatDateId(item.expired_date)}`,
        badge: item.days_left === 0 ? 'Hari ini' : `H-${item.days_left} hari`,
        targetRoute: role === 'staf' ? '/stok' : '/obat/data',
      })),
      ...lowStock.map((item) => ({
        id: item.id,
        category: item.stok_total <= 0 ? 'out_of_stock' : 'low_stock',
        title: item.nama_obat,
        detail: item.batch_number
          ? `Batch ${item.batch_number} · Sisa stok ${item.stok_total}`
          : `Sisa stok ${item.stok_total}`,
        badge: item.stok_total <= 0 ? 'Habis' : 'Menipis',
        targetRoute: role === 'staf' ? '/obat' : '/obat/data',
      })),
    ];
  }, [notifications, role]);

  const getStyle = (category) => {
    switch (category) {
      case 'expired':
      case 'out_of_stock':
        return {
          container: 'border-red-200/90 bg-[#FEE2E2]/65 hover:bg-[#FEE2E2]',
          iconWrap: 'bg-red-100 text-[#F44336]',
          badge: 'bg-[#F44336] text-white',
          Icon: XCircleIcon,
        };
      case 'expiring_soon':
        return {
          container: 'border-amber-200/90 bg-[#FEF3C7]/70 hover:bg-[#FEF3C7]',
          iconWrap: 'bg-amber-100 text-amber-700',
          badge: 'bg-[#FF9800] text-white',
          Icon: ClockIcon,
        };
      default:
        return {
          container: 'border-amber-200/90 bg-[#FEF3C7]/70 hover:bg-[#FEF3C7]',
          iconWrap: 'bg-amber-100 text-amber-700',
          badge: 'bg-[#FF9800] text-white',
          Icon: ExclamationTriangleIcon,
        };
    }
  };

  if (loading) {
    return <NotificationSkeleton rows={4} />;
  }

  if (items.length === 0) {
    return <EmptyState message="Tidak ada notifikasi baru" />;
  }

  return (
    <div className="max-h-[260px] space-y-2 overflow-y-auto pr-1">
      {items.map((notif) => {
        const { container, iconWrap, badge, Icon } = getStyle(notif.category);
        return (
          <button
            key={notif.id}
            type="button"
            onClick={() => navigate(notif.targetRoute)}
            className={`flex w-full items-start gap-2.5 rounded-xl border p-2.5 text-left transition-all duration-200 hover:-translate-y-0.5 hover:shadow-sm active:scale-[0.99] ${container}`}
          >
            <span className={`mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg ${iconWrap}`}>
              <Icon className="h-4 w-4" aria-hidden="true" />
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center justify-between gap-1.5">
                <p className="text-xs font-semibold text-slate-800">{notif.title}</p>
                <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${badge}`}>
                  {notif.badge}
                </span>
              </div>
              <p className="mt-1 text-[11px] text-slate-600">{notif.detail}</p>
            </div>
          </button>
        );
      })}
    </div>
  );
}
