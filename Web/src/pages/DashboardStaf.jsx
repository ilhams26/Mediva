import { useState, useEffect, useCallback } from 'react';
import {
  ArchiveBoxIcon,
  ClipboardDocumentListIcon,
  CubeIcon,
  ExclamationTriangleIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { StatCard } from '../components/StatCard';
import { Panel } from '../components/Panel';
import { ChartDateFilter } from '../components/ChartDateFilter';
import { DashboardNotifications } from '../components/DashboardNotifications';
import { BarChartSkeleton } from '../components/Skeleton';
import { getDashboardStats } from '../services/dashboardService';
import { extractApiError } from '../utils/errorHelper';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer } from 'recharts';

const EMPTY_STATS = {
  total_obat: 0,
  antrean_pesanan: 0,
  obat_masuk: 0,
  obat_menipis: 0,
  chart_transactions: [],
  notifications: {
    low_stock: [],
    expiring_soon: [],
    expired: [],
  },
};

export function DashboardStaf() {
  const { user } = useAuth();
  const [stats, setStats] = useState(EMPTY_STATS);
  const [loading, setLoading] = useState(true);
  const [chartVersion, setChartVersion] = useState(0);
  const [error, setError] = useState('');

  const loadDashboard = useCallback(async (dateRange = {}) => {
    setLoading(true);
    setError('');
    try {
      const data = await getDashboardStats(dateRange);
      setStats(data);
      setChartVersion((v) => v + 1);
    } catch (err) {
      console.error('Gagal memuat dashboard staf:', err);
      const parsed = extractApiError(err, 'Gagal memuat data dashboard. Pastikan server backend berjalan.');
      setError(parsed.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadDashboard();
    }, 0);
    return () => clearTimeout(timer);
  }, [loadDashboard]);

  const handleFilter = (startStr, endStr) => {
    loadDashboard({ start_date: startStr, end_date: endStr });
  };

  const handleReset = () => {
    loadDashboard();
  };

  const statCards = [
    { label: 'Jumlah Obat', numericValue: stats.total_obat, icon: ArchiveBoxIcon },
    { label: 'Antrean Pesanan', numericValue: stats.antrean_pesanan, icon: ClipboardDocumentListIcon },
    { label: 'Obat Masuk Hari Ini', numericValue: stats.obat_masuk, icon: CubeIcon },
    { label: 'Obat Menipis', numericValue: stats.obat_menipis, icon: ExclamationTriangleIcon },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Dashboard Staff"
        subtitle="Pantauan aktivitas operasional dari database"
        role={user?.role}
      />

      {error && (
        <div className="flex items-center gap-2 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          <ExclamationTriangleIcon className="h-5 w-5 shrink-0 text-yellow-600" aria-hidden="true" />
          <span>{error}</span>
        </div>
      )}

      <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
        {statCards.map((stat) => (
          <StatCard
            key={stat.label}
            label={stat.label}
            numericValue={stat.numericValue}
            loading={loading}
            icon={stat.icon}
          />
        ))}
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Panel
          title="Grafik Transaksi"
          action={<ChartDateFilter onFilter={handleFilter} onReset={handleReset} />}
          className="lg:col-span-2"
        >
          {loading ? (
            <BarChartSkeleton />
          ) : (
            <ResponsiveContainer width="100%" height={240}>
              <BarChart key={`staf-bar-${chartVersion}`} data={stats.chart_transactions}>
                <CartesianGrid strokeDasharray="3 3" stroke="#d6e8fa" vertical={false} />
                <XAxis dataKey="tanggal" tick={{ fontSize: 11, fill: '#4a6f9c' }} axisLine={false} tickLine={false} />
                <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: '#4a6f9c' }} axisLine={false} tickLine={false} />
                <Tooltip
                  cursor={{ fill: 'rgba(66, 165, 245, 0.08)' }}
                  contentStyle={{
                    borderRadius: '12px',
                    border: '1px solid #d6e8fa',
                    boxShadow: '0 10px 24px -8px rgba(21, 101, 192, 0.18)',
                    fontSize: '12px',
                  }}
                  formatter={(value, name) =>
                    name === 'transaksi' ? [`${value} transaksi`, 'Transaksi'] : [value, name]
                  }
                />
                <Bar
                  dataKey="transaksi"
                  fill="#42a5f5"
                  radius={[8, 8, 0, 0]}
                  isAnimationActive
                  animationBegin={60}
                  animationDuration={750}
                  animationEasing="ease-out"
                />
              </BarChart>
            </ResponsiveContainer>
          )}
        </Panel>

        <Panel title="Notifikasi" className="lg:col-span-1">
          <DashboardNotifications
            notifications={stats.notifications}
            loading={loading}
            role="staf"
          />
        </Panel>
      </div>
    </div>
  );
}
