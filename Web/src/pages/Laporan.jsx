import { useState, useEffect, useMemo } from "react";
import {
  ArrowDownTrayIcon,
  ArrowPathIcon,
  ArrowUpTrayIcon,
  BanknotesIcon,
  CalendarDaysIcon,
  ClipboardDocumentListIcon,
  CubeIcon,
  DocumentArrowDownIcon,
  DocumentTextIcon,
  PrinterIcon,
  ShoppingBagIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import { PageHeader } from "../components/PageHeader";
import { StatCard } from "../components/StatCard";
import { TableSkeletonRows } from "../components/Skeleton";
import { ModalPortal } from "../components/ModalPortal";
import { useAuth } from "../hooks/useAuth";
import { useToast } from "../hooks/useToast";
import { getStockReport, getAdminSalesReport } from "../services/reportService";
import { exportInventoryToExcel, exportInventoryToPdf } from "../utils/exportUtils";
import { extractApiError } from "../utils/errorHelper";

const formatRupiah = (val) => `Rp ${Math.round(Number(val) || 0).toLocaleString("id-ID")}`;

const formatDateShort = (dateStr) => {
  if (!dateStr) return "";
  const [y, m, d] = dateStr.split("-");
  if (!y || !m || !d) return dateStr;
  return `${d}/${m}/${y}`;
};

const TIPE_BADGE = {
  masuk: {
    label: "Masuk",
    className: "bg-emerald-50 text-emerald-700 border-emerald-200",
  },
  keluar: {
    label: "Keluar",
    className: "bg-red-50 text-red-700 border-red-200",
  },
  penyesuaian: {
    label: "Penyesuaian",
    className: "bg-amber-50 text-amber-700 border-amber-200",
  },
};

export function Laporan() {
  const { user } = useAuth();
  const toast = useToast();
  const roleName = user?.role === "admin" ? "Admin" : "Staf";
  const isAdmin = user?.role === "admin";

  const [data, setData] = useState([]);
  const [summary, setSummary] = useState(null);
  const [loading, setLoading] = useState(true);
  const [startDate, setStartDate] = useState("");
  const [endDate, setEndDate] = useState("");
  const [queryState, setQueryState] = useState({ startDate: "", endDate: "", reloadKey: 0 });

  // Modal konfirmasi ekspor ('excel' | 'pdf' | null)
  const [exportModal, setExportModal] = useState(null);
  const [exporting, setExporting] = useState(false);

  const periodLabel = useMemo(() => {
    if (queryState.startDate && queryState.endDate) {
      return `${formatDateShort(queryState.startDate)} s/d ${formatDateShort(queryState.endDate)}`;
    }
    if (queryState.startDate) return `Mulai ${formatDateShort(queryState.startDate)}`;
    if (queryState.endDate) return `Sampai ${formatDateShort(queryState.endDate)}`;
    return "Semua Periode";
  }, [queryState.startDate, queryState.endDate]);

  useEffect(() => {
    let cancelled = false;

    const loadReport = async () => {
      try {
        const params = { per_page: 200 };
        if (queryState.startDate) params.start_date = queryState.startDate;
        if (queryState.endDate) params.end_date = queryState.endDate;

        const res = isAdmin
          ? await getAdminSalesReport(params)
          : await getStockReport(params);

        if (cancelled) return;
        setData(res.items || []);
        setSummary(res.summary || null);
      } catch (err) {
        if (cancelled) return;
        toast.error(extractApiError(err, "Gagal memuat data laporan dari server."));
        setData([]);
        setSummary(null);
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    };

    loadReport();

    return () => {
      cancelled = true;
    };
  }, [queryState, isAdmin, toast]);

  const handleFilterSubmit = (e) => {
    e.preventDefault();
    if (startDate && endDate && startDate > endDate) {
      toast.warning("Tanggal mulai tidak boleh lebih besar dari tanggal akhir.");
      return;
    }
    setLoading(true);
    setQueryState((prev) => ({
      startDate,
      endDate,
      reloadKey: prev.reloadKey + 1,
    }));
  };

  const handleResetFilter = () => {
    setStartDate("");
    setEndDate("");
    setLoading(true);
    setQueryState((prev) => ({
      startDate: "",
      endDate: "",
      reloadKey: prev.reloadKey + 1,
    }));
  };

  const handleReload = () => {
    setLoading(true);
    setQueryState((prev) => ({
      ...prev,
      reloadKey: prev.reloadKey + 1,
    }));
  };

  const openExportConfirm = (format) => {
    if (loading) return;
    if (data.length === 0) {
      toast.warning("Tidak ada data laporan untuk diekspor.");
      return;
    }
    setExportModal(format);
  };

  const handleConfirmExport = async () => {
    if (!exportModal || data.length === 0) return;

    setExporting(true);
    const todayStr = new Date().toISOString().slice(0, 10);
    const baseName = isAdmin
      ? `Laporan_Penjualan_Mediva_${todayStr}`
      : `Laporan_Stok_Mediva_${todayStr}`;

    try {
      if (exportModal === "excel") {
        await exportInventoryToExcel({
          data,
          roleName,
          fileName: `${baseName}.xlsx`,
          periodLabel,
        });
        toast.success("Laporan Excel berhasil diunduh.");
      } else {
        exportInventoryToPdf({
          data,
          roleName,
          fileName: `${baseName}.pdf`,
          periodLabel,
        });
        toast.success("Laporan PDF berhasil dicetak.");
      }
      setExportModal(null);
    } catch (err) {
      console.error("Gagal mengekspor laporan:", err);
      toast.error("Gagal membuat file laporan. Silakan coba lagi.");
    } finally {
      setExporting(false);
    }
  };

  const adminStats = useMemo(() => {
    const totalPenjualan =
      summary?.total_penjualan ??
      data.reduce((acc, row) => acc + (Number(row.pemasukan) || 0), 0);
    const totalJumlah =
      summary?.total_jumlah ??
      data.reduce((acc, row) => acc + (Number(row.jumlah) || 0), 0);
    const totalTransaksi =
      summary?.total_transaksi ??
      new Set(data.map((row) => row.order_id || row.kode_order)).size;
    return { totalPenjualan, totalJumlah, totalTransaksi };
  }, [data, summary]);

  const staffStats = useMemo(() => {
    const totalPemasukan =
      summary?.total_pemasukan ??
      data.reduce((acc, row) => acc + (Number(row.pemasukan) || 0), 0);
    const totalPengeluaran =
      summary?.total_pengeluaran ??
      data.reduce((acc, row) => acc + (Number(row.pengeluaran) || 0), 0);
    const totalPergerakan = summary?.total_pergerakan ?? data.length;
    return { totalPemasukan, totalPengeluaran, totalPergerakan };
  }, [data, summary]);

  return (
    <div className="space-y-6">
      <PageHeader title={isAdmin ? "Laporan Penjualan" : "Laporan Pergerakan Stok"} />

      {/* RINGKASAN KPI REALTIME */}
      {isAdmin ? (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <StatCard
            label="Total Pemasukan"
            numericValue={adminStats.totalPenjualan}
            formatter={formatRupiah}
            loading={loading}
            icon={BanknotesIcon}
          />
          <StatCard
            label="Total Item Terjual"
            numericValue={adminStats.totalJumlah}
            loading={loading}
            icon={CubeIcon}
          />
          <StatCard
            label="Jumlah Transaksi"
            numericValue={adminStats.totalTransaksi}
            loading={loading}
            icon={ShoppingBagIcon}
          />
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <StatCard
            label="Total Stok Masuk"
            numericValue={staffStats.totalPemasukan}
            formatter={(val) => `+${Math.round(Number(val) || 0).toLocaleString("id-ID")}`}
            loading={loading}
            icon={ArrowDownTrayIcon}
          />
          <StatCard
            label="Total Stok Keluar"
            numericValue={staffStats.totalPengeluaran}
            formatter={(val) => `-${Math.round(Number(val) || 0).toLocaleString("id-ID")}`}
            loading={loading}
            icon={ArrowUpTrayIcon}
          />
          <StatCard
            label="Total Pergerakan"
            numericValue={staffStats.totalPergerakan}
            loading={loading}
            icon={ClipboardDocumentListIcon}
          />
        </div>
      )}

      {/* FILTER PERIODE & TOMBOL EKSPOR */}
      <div className="rounded-xl border border-mediva-border-soft bg-white p-4 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <form onSubmit={handleFilterSubmit} className="flex flex-wrap items-center gap-2.5">
            <div className="flex items-center gap-2 rounded-lg border border-mediva-border bg-slate-50/70 px-3 py-1.5">
              <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-muted" aria-hidden="true" />
              <label htmlFor="laporan-start-date" className="text-xs font-medium text-mediva-muted">
                Dari
              </label>
              <input
                id="laporan-start-date"
                type="date"
                value={startDate}
                onChange={(e) => setStartDate(e.target.value)}
                className="bg-transparent text-xs font-medium text-mediva-text outline-none"
              />
            </div>

            <div className="flex items-center gap-2 rounded-lg border border-mediva-border bg-slate-50/70 px-3 py-1.5">
              <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-muted" aria-hidden="true" />
              <label htmlFor="laporan-end-date" className="text-xs font-medium text-mediva-muted">
                Sampai
              </label>
              <input
                id="laporan-end-date"
                type="date"
                value={endDate}
                onChange={(e) => setEndDate(e.target.value)}
                className="bg-transparent text-xs font-medium text-mediva-text outline-none"
              />
            </div>

            <button
              type="submit"
              disabled={loading}
              className="rounded-lg bg-mediva-primary px-4 py-2 text-xs font-semibold text-white transition hover:bg-mediva-primary/90 disabled:opacity-60"
            >
              Terapkan
            </button>

            {(startDate || endDate) && (
              <button
                type="button"
                onClick={handleResetFilter}
                disabled={loading}
                className="rounded-lg border border-mediva-border px-3 py-2 text-xs font-semibold text-mediva-muted transition hover:bg-slate-50 hover:text-mediva-text"
              >
                Reset
              </button>
            )}

            <button
              type="button"
              onClick={handleReload}
              disabled={loading}
              className="inline-flex items-center gap-1.5 rounded-lg border border-mediva-border bg-white px-3 py-2 text-xs font-semibold text-mediva-text transition hover:bg-slate-50 disabled:opacity-60"
            >
              <ArrowPathIcon
                className={`h-4 w-4 text-mediva-primary ${loading ? "animate-spin" : ""}`}
                aria-hidden="true"
              />
              <span>Muat Ulang</span>
            </button>
          </form>

          <div className="flex flex-wrap items-center gap-2.5">
            <button
              type="button"
              onClick={() => openExportConfirm("excel")}
              disabled={loading || data.length === 0}
              className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <DocumentArrowDownIcon className="h-4 w-4" aria-hidden="true" />
              <span>Export Excel</span>
            </button>

            <button
              type="button"
              onClick={() => openExportConfirm("pdf")}
              disabled={loading || data.length === 0}
              className="inline-flex items-center gap-1.5 rounded-lg bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
              <PrinterIcon className="h-4 w-4" aria-hidden="true" />
              <span>Cetak PDF</span>
            </button>
          </div>
        </div>
      </div>

      {/* TABEL LAPORAN */}
      <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              {isAdmin ? (
                <tr className="bg-mediva-primary text-xs font-semibold text-white">
                  <th className="w-12 px-4 py-3.5 text-center">No</th>
                  <th className="px-4 py-3.5">Tanggal</th>
                  <th className="px-4 py-3.5">Kode Pesanan</th>
                  <th className="px-4 py-3.5">Nama Obat</th>
                  <th className="px-4 py-3.5 text-center">Jumlah</th>
                  <th className="px-4 py-3.5 text-right">Pemasukan</th>
                  <th className="px-4 py-3.5 text-center">Stok Real</th>
                </tr>
              ) : (
                <tr className="bg-mediva-primary text-xs font-semibold text-white">
                  <th className="w-12 px-4 py-3.5 text-center">No</th>
                  <th className="px-4 py-3.5">Tanggal</th>
                  <th className="px-4 py-3.5">Nama Obat</th>
                  <th className="px-4 py-3.5">Batch</th>
                  <th className="px-4 py-3.5 text-center">Tipe</th>
                  <th className="px-4 py-3.5 text-center">Masuk</th>
                  <th className="px-4 py-3.5 text-center">Keluar</th>
                  <th className="px-4 py-3.5 text-center">Stok Real</th>
                </tr>
              )}
            </thead>

            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <TableSkeletonRows rows={6} columns={isAdmin ? 7 : 8} />
              ) : data.length === 0 ? (
                <tr>
                  <td colSpan={isAdmin ? 7 : 8} className="px-6 py-12 text-center">
                    <div className="flex flex-col items-center justify-center text-mediva-muted">
                      <DocumentTextIcon className="mb-2 h-9 w-9 text-slate-300" aria-hidden="true" />
                      <p className="text-sm font-semibold text-slate-600">
                        Belum ada data laporan
                      </p>
                      <p className="mt-0.5 text-xs text-slate-400">
                        {startDate || endDate
                          ? `Tidak ditemukan data pada periode ${periodLabel}.`
                          : "Data akan tampil otomatis saat ada transaksi atau pergerakan stok."}
                      </p>
                    </div>
                  </td>
                </tr>
              ) : isAdmin ? (
                data.map((row, idx) => (
                  <tr
                    key={row.id || idx}
                    className="transition-colors hover:bg-blue-50/40"
                  >
                    <td className="px-4 py-3 text-center text-xs font-medium text-slate-500">
                      {idx + 1}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                      {row.tanggal || "-"}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-mediva-primary">
                      {row.kode_order || "-"}
                    </td>
                    <td className="px-4 py-3 text-sm font-medium text-slate-800">
                      {row.nama_obat || "-"}
                    </td>
                    <td className="px-4 py-3 text-center text-sm font-semibold tabular-nums text-slate-700">
                      {Number(row.jumlah || 0).toLocaleString("id-ID")}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right text-sm font-bold tabular-nums text-emerald-600">
                      {formatRupiah(row.pemasukan)}
                    </td>
                    <td className="px-4 py-3 text-center text-sm font-semibold tabular-nums text-slate-800">
                      {Number(row.stok_real || 0).toLocaleString("id-ID")}
                    </td>
                  </tr>
                ))
              ) : (
                data.map((row, idx) => {
                  const badge = TIPE_BADGE[row.tipe] || {
                    label: row.tipe || "-",
                    className: "bg-slate-100 text-slate-600 border-slate-200",
                  };
                  return (
                    <tr
                      key={row.id || idx}
                      className="transition-colors hover:bg-blue-50/40"
                    >
                      <td className="px-4 py-3 text-center text-xs font-medium text-slate-500">
                        {idx + 1}
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                        {row.tanggal || "-"}
                      </td>
                      <td className="px-4 py-3">
                        <div className="text-sm font-medium text-slate-800">
                          {row.nama_obat || "-"}
                        </div>
                        {row.keterangan && row.keterangan !== "-" && (
                          <div className="mt-0.5 line-clamp-1 text-[11px] text-slate-400">
                            {row.keterangan}
                          </div>
                        )}
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-600">
                        {row.batch_number || "-"}
                      </td>
                      <td className="px-4 py-3 text-center">
                        <span
                          className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${badge.className}`}
                        >
                          {badge.label}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-center text-sm font-semibold tabular-nums text-emerald-600">
                        {row.pemasukan > 0
                          ? `+${Number(row.pemasukan).toLocaleString("id-ID")}`
                          : "-"}
                      </td>
                      <td className="px-4 py-3 text-center text-sm font-semibold tabular-nums text-rose-600">
                        {row.pengeluaran > 0
                          ? `-${Number(row.pengeluaran).toLocaleString("id-ID")}`
                          : "-"}
                      </td>
                      <td className="px-4 py-3 text-center text-sm font-bold tabular-nums text-slate-800">
                        {Number(row.stok_real ?? row.stok_akhir ?? 0).toLocaleString("id-ID")}
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>

            {!loading && data.length > 0 && (
              <tfoot>
                {isAdmin ? (
                  <tr className="border-t-2 border-blue-200 bg-blue-50/70 font-bold text-slate-800">
                    <td colSpan={4} className="px-4 py-3 text-right text-xs uppercase tracking-wider">
                      Total Penjualan ({data.length} item)
                    </td>
                    <td className="px-4 py-3 text-center text-sm tabular-nums">
                      {adminStats.totalJumlah.toLocaleString("id-ID")}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right text-sm tabular-nums text-emerald-700">
                      {formatRupiah(adminStats.totalPenjualan)}
                    </td>
                    <td className="px-4 py-3 text-center text-xs text-slate-400">-</td>
                  </tr>
                ) : (
                  <tr className="border-t-2 border-blue-200 bg-blue-50/70 font-bold text-slate-800">
                    <td colSpan={5} className="px-4 py-3 text-right text-xs uppercase tracking-wider">
                      Total Pergerakan ({data.length} catatan)
                    </td>
                    <td className="px-4 py-3 text-center text-sm tabular-nums text-emerald-700">
                      +{staffStats.totalPemasukan.toLocaleString("id-ID")}
                    </td>
                    <td className="px-4 py-3 text-center text-sm tabular-nums text-rose-700">
                      -{staffStats.totalPengeluaran.toLocaleString("id-ID")}
                    </td>
                    <td className="px-4 py-3 text-center text-xs text-slate-400">-</td>
                  </tr>
                )}
              </tfoot>
            )}
          </table>
        </div>
      </div>

      {/* MODAL KONFIRMASI EKSPOR EXCEL / PDF */}
      {exportModal && (
        <ModalPortal
          destructive={false}
          onBackdropClick={() => !exporting && setExportModal(null)}
        >
          <div className="mediva-modal-in w-full max-w-md overflow-hidden rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div className="flex items-center gap-2.5">
                <div
                  className={`flex h-9 w-9 items-center justify-center rounded-lg ${
                    exportModal === "excel"
                      ? "bg-emerald-50 text-emerald-600"
                      : "bg-rose-50 text-rose-600"
                  }`}
                >
                  {exportModal === "excel" ? (
                    <DocumentArrowDownIcon className="h-5 w-5" aria-hidden="true" />
                  ) : (
                    <PrinterIcon className="h-5 w-5" aria-hidden="true" />
                  )}
                </div>
                <h3 className="text-base font-bold text-slate-800">
                  {exportModal === "excel"
                    ? "Konfirmasi Ekspor Excel"
                    : "Konfirmasi Cetak PDF"}
                </h3>
              </div>
              <button
                type="button"
                onClick={() => !exporting && setExportModal(null)}
                aria-label="Tutup modal konfirmasi ekspor"
                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <div className="space-y-4 px-5 py-4">
              <p className="text-xs leading-relaxed text-slate-600">
                Apakah Anda yakin ingin mengunduh laporan berikut dalam format{" "}
                <span className="font-semibold text-slate-800">
                  {exportModal === "excel" ? "Microsoft Excel (.xlsx)" : "Dokumen PDF (.pdf)"}
                </span>
                ?
              </p>

              <div className="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-slate-500">Jenis Laporan</span>
                  <span className="font-semibold text-slate-800">
                    {isAdmin ? "Laporan Penjualan Obat" : "Laporan Pergerakan Stok"}
                  </span>
                </div>
                <div className="flex items-center justify-between gap-2">
                  <span className="text-slate-500">Periode</span>
                  <span className="font-semibold text-slate-800">{periodLabel}</span>
                </div>
                <div className="flex items-center justify-between gap-2">
                  <span className="text-slate-500">Jumlah Data</span>
                  <span className="font-semibold text-slate-800">
                    {data.length.toLocaleString("id-ID")} baris
                  </span>
                </div>
                {isAdmin && (
                  <div className="flex items-center justify-between gap-2 border-t border-slate-200 pt-2">
                    <span className="text-slate-500">Total Pemasukan</span>
                    <span className="font-bold text-emerald-600">
                      {formatRupiah(adminStats.totalPenjualan)}
                    </span>
                  </div>
                )}
              </div>
            </div>

            <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
              <button
                type="button"
                onClick={() => setExportModal(null)}
                disabled={exporting}
                className="rounded-lg border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleConfirmExport}
                disabled={exporting}
                className={`inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold text-white transition disabled:opacity-60 ${
                  exportModal === "excel"
                    ? "bg-emerald-600 hover:bg-emerald-700"
                    : "bg-rose-600 hover:bg-rose-700"
                }`}
              >
                {exportModal === "excel" ? (
                  <DocumentArrowDownIcon className="h-4 w-4" aria-hidden="true" />
                ) : (
                  <PrinterIcon className="h-4 w-4" aria-hidden="true" />
                )}
                <span>
                  {exporting
                    ? "Memproses..."
                    : exportModal === "excel"
                      ? "Ya, Unduh Excel"
                      : "Ya, Cetak PDF"}
                </span>
              </button>
            </div>
          </div>
        </ModalPortal>
      )}
    </div>
  );
}

export default Laporan;
