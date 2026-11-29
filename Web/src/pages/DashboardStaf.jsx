import { useState } from 'react';
import {
  ArchiveBoxIcon,
  ClipboardDocumentListIcon,
  CubeIcon,
  ExclamationTriangleIcon,
  BellIcon,
} from '@heroicons/react/24/outline';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
} from 'recharts';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { StatCard } from '../components/StatCard';
import { Panel } from '../components/Panel';
import { EmptyState } from '../components/EmptyState';
import { ChartDateFilter } from '../components/ChartDateFilter';

const previewStatsStaf = [
  {
    label: 'Jumlah Obat',
    value: '128',
    icon: ArchiveBoxIcon,
    tone: 'primary',
    helperText: 'Data simulasi (Fase 9)',
  },
  {
    label: 'Antrean Pesanan',
    value: '5',
    icon: ClipboardDocumentListIcon,
    tone: 'primary',
    helperText: 'Menunggu diproses',
  },
  {
    label: 'Obat Masuk',
    value: '23',
    icon: CubeIcon,
    tone: 'success',
    helperText: 'Penerimaan batch hari ini',
  },
  {
    label: 'Obat Menipis',
    value: '8',
    icon: ExclamationTriangleIcon,
    tone: 'warning',
    helperText: 'Stok mendekati batas minimum',
  },
];

const defaultChartData = [
  { tanggal: '21 Sep', transaksi: 120 },
  { tanggal: '22 Sep', transaksi: 200 },
  { tanggal: '23 Sep', transaksi: 150 },
  { tanggal: '24 Sep', transaksi: 280 },
  { tanggal: '25 Sep', transaksi: 190 },
  { tanggal: '26 Sep', transaksi: 240 },
  { tanggal: '27 Sep', transaksi: 220 },
];

const notifications = [];

export function DashboardStaf() {
  const { user } = useAuth();
  const [chartData, setChartData] = useState(defaultChartData);

  const handleFilter = (startStr, endStr) => {
    const start = new Date(startStr);
    const end = new Date(endStr);
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays === 0) {
      setChartData([
        { tanggal: '08:00', transaksi: 25 },
        { tanggal: '10:00', transaksi: 64 },
        { tanggal: '12:00', transaksi: 95 },
        { tanggal: '14:00', transaksi: 52 },
        { tanggal: '16:00', transaksi: 110 },
        { tanggal: '18:00', transaksi: 78 },
        { tanggal: '20:00', transaksi: 35 },
      ]);
      return;
    }

    const step = diffDays > 14 ? Math.ceil(diffDays / 10) : 1;
    const result = [];
    const curr = new Date(start);

    while (curr <= end) {
      const label = curr.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
      const seed = curr.getDate() * 17 + (curr.getMonth() + 1) * 31;
      const value = 90 + (seed % 150);
      result.push({ tanggal: label, transaksi: value });
      curr.setDate(curr.getDate() + step);
    }

    setChartData(result.length > 0 ? result : defaultChartData);
  };

  const handleReset = () => {
    setChartData(defaultChartData);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Dashboard Staf"
        subtitle="Pantauan operasional apotek hari ini"
        role={user?.role}
      />

      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {previewStatsStaf.map((stat) => (
          <StatCard
            key={stat.label}
            label={stat.label}
            value={stat.value}
            icon={stat.icon}
            tone={stat.tone}
            helperText={stat.helperText}
          />
        ))}
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Panel
          title="Grafik Transaksi"
          subtitle="Ringkasan aktivitas transaksi operasional"
          action={<ChartDateFilter onFilter={handleFilter} onReset={handleReset} />}
          className="lg:col-span-2"
        >
          <div className="h-[240px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={chartData} margin={{ top: 8, right: 8, left: -16, bottom: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="#d6e8fa" vertical={false} />
                <XAxis
                  dataKey="tanggal"
                  tick={{ fontSize: 11, fill: '#4a6f9c' }}
                  axisLine={{ stroke: '#d6e8fa' }}
                  tickLine={false}
                />
                <YAxis
                  tick={{ fontSize: 11, fill: '#4a6f9c' }}
                  axisLine={false}
                  tickLine={false}
                />
                <Tooltip
                  contentStyle={{
                    borderRadius: '10px',
                    border: '1px solid #d6e8fa',
                    boxShadow: '0 8px 20px rgba(15, 51, 102, 0.08)',
                    fontSize: '12px',
                    color: '#0d2f5e',
                  }}
                />
                <Bar
                  dataKey="transaksi"
                  name="Transaksi"
                  fill="#42a5f5"
                  radius={[8, 8, 0, 0]}
                  maxBarSize={42}
                />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </Panel>

        <Panel
          title="Notifikasi"
          subtitle="Pemberitahuan stok & pesanan terbaru"
          className="lg:col-span-1"
        >
          {notifications.length === 0 ? (
            <EmptyState
              icon={BellIcon}
              message="Belum ada notifikasi"
              description="Notifikasi pesanan masuk dan peringatan stok akan muncul di sini."
            />
          ) : (
            <div className="space-y-3">
              {notifications.map((notif, index) => (
                <div
                  key={index}
                  className="flex items-start gap-3 rounded-mediva-md bg-mediva-chip p-3"
                >
                  <div className="text-sm font-medium text-mediva-text">{notif.title}</div>
                  <div className="text-xs text-mediva-muted">{notif.time}</div>
                </div>
              ))}
            </div>
          )}
        </Panel>
      </div>
    </div>
  );
}
