import { useState } from 'react';
import {
  BanknotesIcon,
  CubeIcon,
  CheckCircleIcon,
  ExclamationTriangleIcon,
} from '@heroicons/react/24/outline';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  PieChart,
  Pie,
  Cell,
} from 'recharts';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { StatCard } from '../components/StatCard';
import { Panel } from '../components/Panel';
import { ChartDateFilter } from '../components/ChartDateFilter';

const previewStatsAdmin = [
  {
    label: 'Pendapatan Bulan Ini',
    value: 'Rp 12.400.000',
    icon: BanknotesIcon,
    tone: 'primary',
    helperText: 'Data simulasi (Fase 9)',
  },
  {
    label: 'Total Obat Real',
    value: '1.240',
    icon: CubeIcon,
    tone: 'primary',
    helperText: 'Unit tersedia di batch aktif',
  },
  {
    label: 'Pesanan Selesai',
    value: '89',
    icon: CheckCircleIcon,
    tone: 'success',
    helperText: 'Mobile & POS terkonfirmasi',
  },
  {
    label: 'Obat Menipis',
    value: '8',
    icon: ExclamationTriangleIcon,
    tone: 'warning',
    helperText: 'Perlu perhatian pengadaan',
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

const donutData = [
  { name: 'Midtrans', value: 45, fill: '#1565c0' },
  { name: 'Tunai', value: 35, fill: '#42a5f5' },
  { name: 'QRIS Manual', value: 20, fill: '#90caf9' },
];

export function DashboardAdmin() {
  const { user } = useAuth();
  const [chartData, setChartData] = useState(defaultChartData);

  const handleFilter = (startStr, endStr) => {
    const start = new Date(startStr);
    const end = new Date(endStr);
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays === 0) {
      setChartData([
        { tanggal: '08:00', transaksi: 38 },
        { tanggal: '10:00', transaksi: 82 },
        { tanggal: '12:00', transaksi: 124 },
        { tanggal: '14:00', transaksi: 65 },
        { tanggal: '16:00', transaksi: 148 },
        { tanggal: '18:00', transaksi: 92 },
        { tanggal: '20:00', transaksi: 45 },
      ]);
      return;
    }

    const step = diffDays > 14 ? Math.ceil(diffDays / 10) : 1;
    const result = [];
    const curr = new Date(start);

    while (curr <= end) {
      const label = curr.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
      const seed = curr.getDate() * 19 + (curr.getMonth() + 1) * 37;
      const value = 110 + (seed % 170);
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
        title="Dashboard Admin"
        subtitle="Pantauan ringkasan operasional dan metode pembayaran"
        role={user?.role}
      />

      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {previewStatsAdmin.map((stat) => (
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
          subtitle="Tren jumlah transaksi berdasarkan rentang tanggal"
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
          title="Metode Pembayaran"
          subtitle="Proporsi pembayaran transaksi"
          className="lg:col-span-1"
        >
          <div className="h-[180px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={donutData}
                  cx="50%"
                  cy="50%"
                  innerRadius={52}
                  outerRadius={80}
                  paddingAngle={2}
                  dataKey="value"
                  label={false}
                >
                  {donutData.map((entry, index) => (
                    <Cell key={`cell-${index}`} fill={entry.fill} />
                  ))}
                </Pie>
                <Tooltip
                  formatter={(value) => [`${value}%`, 'Proporsi']}
                  contentStyle={{
                    borderRadius: '10px',
                    border: '1px solid #d6e8fa',
                    fontSize: '12px',
                  }}
                />
              </PieChart>
            </ResponsiveContainer>
          </div>

          <div className="mt-4 space-y-2.5 border-t border-mediva-border-soft pt-4">
            {donutData.map((item) => (
              <div key={item.name} className="flex items-center gap-2.5 text-xs">
                <span
                  className="h-3 w-3 shrink-0 rounded-full"
                  style={{ backgroundColor: item.fill }}
                  aria-hidden="true"
                />
                <span className="font-medium text-mediva-muted">{item.name}</span>
                <span className="ml-auto font-bold text-mediva-text">{item.value}%</span>
              </div>
            ))}
          </div>
        </Panel>
      </div>
    </div>
  );
}
