import api from './api';

export const getDashboardStats = async (params = {}) => {
  const query = {};
  if (params.start_date) query.start_date = params.start_date;
  if (params.end_date) query.end_date = params.end_date;

  const response = await api.get('/dashboard/stats', { params: query });
  const data = response.data?.data ?? {};

  return {
    total_obat: Number(data.total_obat ?? 0),
    antrean_pesanan: Number(data.antrean_pesanan ?? 0),
    obat_masuk: Number(data.obat_masuk ?? 0),
    obat_menipis: Number(data.obat_menipis ?? 0),
    pendapatan_bulan_ini: Number(data.pendapatan_bulan_ini ?? 0),
    pesanan_selesai: Number(data.pesanan_selesai ?? 0),
    resep_menunggu: Number(data.resep_menunggu ?? 0),
    obat_mendekati_kedaluwarsa: Number(data.obat_mendekati_kedaluwarsa ?? 0),
    obat_kedaluwarsa: Number(data.obat_kedaluwarsa ?? 0),
    chart_range: data.chart_range ?? null,
    chart_transactions: Array.isArray(data.chart_transactions) ? data.chart_transactions : [],
    payment_methods: Array.isArray(data.payment_methods) ? data.payment_methods : [],
    total_transaksi_pembayaran: Number(data.total_transaksi_pembayaran ?? 0),
    notifications: {
      low_stock: Array.isArray(data.notifications?.low_stock) ? data.notifications.low_stock : [],
      expiring_soon: Array.isArray(data.notifications?.expiring_soon)
        ? data.notifications.expiring_soon
        : [],
      expired: Array.isArray(data.notifications?.expired) ? data.notifications.expired : [],
    },
  };
};
