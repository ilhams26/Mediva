import api from "./api";

/**
 * Mengambil Laporan Pergerakan Stok langsung dari Database via API (untuk Staff)
 * params: { start_date, end_date, obat_id, tipe, per_page }
 */
export const getStockReport = async (params = {}) => {
  const response = await api.get("/stock/movements", { params });
  const body = response.data;

  let rows = [];
  let summary = null;
  let pagination = null;

  if (Array.isArray(body)) {
    rows = body;
  } else if (Array.isArray(body?.data)) {
    rows = body.data;
  } else if (body?.data && Array.isArray(body.data?.data)) {
    rows = body.data.data;
    summary = body.data.summary;
    pagination = body.data.pagination;
  }

  const normalizedRows = rows.map((row) => ({
    ...row,
    nama_obat: row.nama_obat || row.obat_nama || "-",
    batch_number: row.batch_number || "-",
    pemasukan: Number(row.pemasukan) || 0,
    pengeluaran: Number(row.pengeluaran) || 0,
    stok_akhir: Number(row.stok_real ?? row.stok_akhir ?? 0),
    stok_real: Number(row.stok_real ?? row.stok_akhir ?? 0),
  }));

  const uniqueObatMap = new Map();
  normalizedRows.forEach((row) => {
    const key = row.obat_id ?? row.nama_obat;
    if (!uniqueObatMap.has(key)) {
      uniqueObatMap.set(key, row.stok_real);
    }
  });

  const totalStokReal = Array.from(uniqueObatMap.values()).reduce((acc, val) => acc + val, 0);

  return {
    items: normalizedRows,
    summary: {
      total_pemasukan:
        summary?.total_pemasukan ??
        normalizedRows.reduce((acc, curr) => acc + curr.pemasukan, 0),
      total_pengeluaran:
        summary?.total_pengeluaran ??
        normalizedRows.reduce((acc, curr) => acc + curr.pengeluaran, 0),
      total_stok_akhir: summary?.total_stok_real ?? summary?.total_stok_akhir ?? totalStokReal,
      total_stok_real: summary?.total_stok_real ?? summary?.total_stok_akhir ?? totalStokReal,
      total_pergerakan: summary?.total_pergerakan ?? normalizedRows.length,
      total_obat: summary?.total_obat ?? uniqueObatMap.size,
    },
    pagination,
  };
};

/**
 * Mengambil Laporan Penjualan Obat langsung dari Database (untuk Admin)
 * params: { start_date, end_date, per_page }
 * Menghasilkan: No, Tanggal, Kode Pesanan, Nama Obat, Jumlah, Pemasukan, Stok Real
 */
export const getAdminSalesReport = async (params = {}) => {
  const response = await api.get("/stock/sales-report", { params });
  const body = response.data;

  let rows = [];
  let summary = null;
  let pagination = null;

  if (Array.isArray(body)) {
    rows = body;
  } else if (Array.isArray(body?.data)) {
    rows = body.data;
  } else if (body?.data && Array.isArray(body.data?.data)) {
    rows = body.data.data;
    summary = body.data.summary;
    pagination = body.data.pagination;
  }

  const normalizedRows = rows.map((row) => ({
    ...row,
    nama_obat: row.nama_obat || "-",
    kode_order: row.kode_order || (row.order_id ? `ORD-${row.order_id}` : "-"),
    jumlah: Number(row.jumlah) || 0,
    pemasukan: Number(row.pemasukan) || 0,
    stok_real: Number(row.stok_real) || 0,
  }));

  const uniqueOrders = new Set(normalizedRows.map((row) => row.order_id || row.kode_order)).size;
  const uniqueObatMap = new Map();
  normalizedRows.forEach((row) => {
    const key = row.obat_id ?? row.nama_obat;
    if (!uniqueObatMap.has(key)) {
      uniqueObatMap.set(key, row.stok_real);
    }
  });
  const totalStokReal = Array.from(uniqueObatMap.values()).reduce((acc, val) => acc + val, 0);

  return {
    items: normalizedRows,
    summary: {
      total_penjualan:
        summary?.total_penjualan ??
        normalizedRows.reduce((acc, curr) => acc + curr.pemasukan, 0),
      total_jumlah:
        summary?.total_jumlah ??
        normalizedRows.reduce((acc, curr) => acc + curr.jumlah, 0),
      total_transaksi: summary?.total_transaksi ?? uniqueOrders,
      total_stok_real: summary?.total_stok_real ?? totalStokReal,
    },
    pagination,
  };
};
