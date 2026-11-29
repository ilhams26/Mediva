import api from "./api";

/**
 * Mengambil daftar obat aktif untuk katalog POS Kasir: GET /api/obat
 */
export const getMedicines = async (params = {}) => {
  const query =
    typeof params === "string"
      ? { search: params.trim() || undefined }
      : {
          search: params.search?.trim() || undefined,
          jenis: params.jenis || undefined,
        };

  const response = await api.get("/obat", {
    params: {
      ...query,
      is_active: true,
      per_page: 100,
    },
  });

  const payload = response.data?.data ?? response.data;
  const rows = Array.isArray(payload) ? payload : payload?.data ?? [];

  return rows.map((item) => ({
    ...item,
    id: item.id ?? item.obat_id,
    nama: item.nama ?? item.name ?? "Obat tanpa nama",
    kategori:
      typeof item.kategori === "object"
        ? item.kategori?.nama ?? "-"
        : item.kategori ?? "-",
    jenis: item.jenis ?? "biasa",
    harga: Number(item.harga ?? item.price ?? 0),
    stok: Number(item.stok ?? item.stok_total ?? item.stock ?? 0),
    stok_minimum: Number(item.stok_minimum ?? 0),
    foto: item.foto ?? item.image ?? null,
  }));
};

/**
 * Menyimpan transaksi POS Kasir (Tunai atau QRIS Manual): POST /api/kasir/transaksi
 */
export const createPosTransaction = async (payload) => {
  const response = await api.post("/kasir/transaksi", payload);
  const raw = response.data?.data ?? response.data;

  return {
    ...raw,
    order_code: raw?.order_code ?? raw?.transaction_code ?? raw?.id ?? "-",
    order_source: raw?.order_source ?? "pos",
    metode_pembayaran: raw?.metode_pembayaran ?? payload.metode_pembayaran,
    total_harga: Number(raw?.total_harga ?? raw?.total ?? 0),
    uang_diterima:
      raw?.uang_diterima !== undefined && raw?.uang_diterima !== null
        ? Number(raw.uang_diterima)
        : null,
    kembalian:
      raw?.kembalian !== undefined && raw?.kembalian !== null
        ? Number(raw.kembalian)
        : null,
    items: Array.isArray(raw?.items) ? raw.items : [],
  };
};

// Alias kompatibilitas untuk caller yang merujuk nama fungsi lama
export const createCashierTransaction = createPosTransaction;
