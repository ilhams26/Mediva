import { useCallback, useEffect, useState } from 'react';
import {
  ArrowPathIcon,
  ArrowTopRightOnSquareIcon,
  BanknotesIcon,
  CheckBadgeIcon,
  CheckCircleIcon,
  ClipboardDocumentListIcon,
  DocumentTextIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  LockClosedIcon,
  PhotoIcon,
  PrinterIcon,
  XCircleIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';
import medivaLogo from '../assets/logo.png';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { ModalPortal } from '../components/ModalPortal';
import { SearchInput } from '../components/SearchInput';
import { StatusBadge } from '../components/StatusBadge';
import { TableSkeletonRows } from '../components/Skeleton';
import { Button } from '../components/Button';
import {
  getOrders,
  updateOrderStatus,
  confirmOrderPayment,
  cancelOrder,
} from '../services/orderService';
import { getReseps, validateResep, fetchResepPhotoBlob } from '../services/resepService';
import { extractApiError } from '../utils/errorHelper';
import {
  formatReceiptDateTime,
  formatReceiptMethod,
  formatReceiptRupiah,
  printThermalReceipt,
} from '../utils/printReceipt';

const formatRupiah = (value) =>
  new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0);

const formatDateTime = (dateStr) => {
  if (!dateStr) return '-';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const formatPaymentMethod = (method) => {
  const key = (method || '').toLowerCase();
  if (key === 'cash') return 'Tunai';
  if (key === 'qris') return 'QRIS';
  if (key === 'midtrans') return 'Midtrans';
  return method || '-';
};

export default function Pesanan() {
  const { user } = useAuth();
  const toast = useToast();

  const [activeTab, setActiveTab] = useState('orders');

  // --- Orders State ---
  const [orders, setOrders] = useState([]);
  const [ordersLoading, setOrdersLoading] = useState(true);
  const [orderSearch, setOrderSearch] = useState('');
  const [sourceFilter, setSourceFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [orderPage, setOrderPage] = useState(1);
  const [orderPagination, setOrderPagination] = useState(null);
  const [detailOrder, setDetailOrder] = useState(null);
  const [receiptOrder, setReceiptOrder] = useState(null);
  const [printingReceipt, setPrintingReceipt] = useState(false);

  // --- Resep State (default: belum divalidasi / menunggu_validasi) ---
  const [reseps, setReseps] = useState([]);
  const [resepsLoading, setResepsLoading] = useState(true);
  const [resepSearch, setResepSearch] = useState('');
  const [resepStatusFilter, setResepStatusFilter] = useState('menunggu_validasi');
  const [resepPage, setResepPage] = useState(1);
  const [resepPagination, setResepPagination] = useState(null);
  const [pendingResepCount, setPendingResepCount] = useState(0);
  const [previewResep, setPreviewResep] = useState(null);
  const [previewBlobUrl, setPreviewBlobUrl] = useState(null);
  const [previewStatus, setPreviewStatus] = useState('idle');

  // Ambil foto resep terproteksi sebagai Blob menggunakan Bearer Token & bersihkan Object URL saat unmount/tutup
  useEffect(() => {
    if (!previewResep?.id) {
      setPreviewBlobUrl(null);
      setPreviewStatus('idle');
      return undefined;
    }

    const controller = new AbortController();
    let activeObjectUrl = null;

    setPreviewBlobUrl(null);
    setPreviewStatus('loading');

    fetchResepPhotoBlob(previewResep.id, { signal: controller.signal })
      .then((blob) => {
        if (controller.signal.aborted) return;
        if (!blob || blob.size === 0) {
          setPreviewStatus('error');
          return;
        }
        activeObjectUrl = URL.createObjectURL(blob);
        setPreviewBlobUrl(activeObjectUrl);
        setPreviewStatus('ready');
      })
      .catch((err) => {
        if (controller.signal.aborted || err?.code === 'ERR_CANCELED' || err?.name === 'CanceledError') {
          return;
        }
        const status = err?.response?.status;
        if (status === 401 || status === 403) {
          setPreviewStatus('unauthorized');
        } else {
          setPreviewStatus('error');
        }
      });

    return () => {
      controller.abort();
      if (activeObjectUrl) {
        URL.revokeObjectURL(activeObjectUrl);
      }
    };
  }, [previewResep?.id]);

  // --- Action Confirmation Modal State ---
  const [confirmAction, setConfirmAction] = useState(null);
  const [actionLoading, setActionLoading] = useState(false);

  const loadOrders = useCallback(async () => {
    setOrdersLoading(true);
    try {
      const result = await getOrders({
        search: orderSearch,
        order_source: sourceFilter,
        status: statusFilter,
        page: orderPage,
        per_page: 15,
      });
      setOrders(result.items ?? []);
      setOrderPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat daftar pesanan:', err);
      const parsed = extractApiError(err, 'Gagal memuat data pesanan. Pastikan server backend berjalan.');
      toast.error(parsed.message);
      setOrders([]);
    } finally {
      setOrdersLoading(false);
    }
  }, [orderSearch, sourceFilter, statusFilter, orderPage, toast]);

  const loadReseps = useCallback(async () => {
    setResepsLoading(true);
    try {
      const [listResult, pendingResult] = await Promise.all([
        getReseps({
          search: resepSearch,
          status: resepStatusFilter,
          page: resepPage,
        }),
        getReseps({ status: 'menunggu_validasi', page: 1 }),
      ]);
      setReseps(listResult.items ?? []);
      setResepPagination(listResult.pagination ?? null);
      setPendingResepCount(
        pendingResult.pagination?.total ?? pendingResult.items?.length ?? 0
      );
    } catch (err) {
      console.error('Gagal memuat daftar resep:', err);
      const parsed = extractApiError(err, 'Gagal memuat data resep. Pastikan server backend berjalan.');
      toast.error(parsed.message);
      setReseps([]);
    } finally {
      setResepsLoading(false);
    }
  }, [resepSearch, resepStatusFilter, resepPage, toast]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadOrders();
    }, 250);
    return () => clearTimeout(timer);
  }, [loadOrders]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadReseps();
    }, 250);
    return () => clearTimeout(timer);
  }, [loadReseps]);

  const executeConfirmedAction = async () => {
    if (!confirmAction) return;
    setActionLoading(true);

    try {
      if (confirmAction.kind === 'order_status') {
        await updateOrderStatus(confirmAction.target.id, confirmAction.nextStatus);
        const statusLabel =
          confirmAction.nextStatus === 'siap_diambil'
            ? 'Siap Diambil'
            : confirmAction.nextStatus === 'selesai'
              ? 'Selesai'
              : 'Dibatalkan';
        toast.success(
          `Status pesanan ${confirmAction.target.order_code} berhasil diubah menjadi ${statusLabel}.`
        );
        await loadOrders();
      } else if (confirmAction.kind === 'confirm_payment') {
        await confirmOrderPayment(confirmAction.target.id);
        toast.success(
          `Pembayaran pesanan ${confirmAction.target.order_code} berhasil dikonfirmasi lunas.`
        );
        await loadOrders();
      } else if (confirmAction.kind === 'cancel_order') {
        if (confirmAction.target.status === 'diproses') {
          await cancelOrder(confirmAction.target.id);
        } else {
          await updateOrderStatus(confirmAction.target.id, 'dibatalkan');
        }
        toast.success(`Pesanan ${confirmAction.target.order_code} berhasil dibatalkan.`);
        await loadOrders();
      } else if (confirmAction.kind === 'validate_resep') {
        await validateResep(confirmAction.target.id, confirmAction.nextStatus);
        const label = confirmAction.nextStatus === 'disetujui' ? 'disetujui' : 'ditolak';
        toast.success(`Resep RSP-${String(confirmAction.target.id).padStart(3, '0')} berhasil ${label}.`);
        await loadReseps();
      }
      setConfirmAction(null);
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal memproses aksi. Silakan coba lagi.');
      toast.error(parsed.message);
      setConfirmAction(null);
    } finally {
      setActionLoading(false);
    }
  };

  const openOrderStatusConfirm = (order, nextStatus) => {
    if (nextStatus === 'siap_diambil') {
      setConfirmAction({
        kind: 'order_status',
        target: order,
        nextStatus,
        title: 'Tandai Pesanan Siap Diambil',
        description: `Ubah status pesanan ${order.order_code} dari Diproses menjadi Siap Diambil? Pembeli akan mendapat informasi bahwa obat siap diambil di apotek.`,
        confirmLabel: 'Ya, Siap Diambil',
        tone: 'primary',
      });
    } else if (nextStatus === 'selesai') {
      setConfirmAction({
        kind: 'order_status',
        target: order,
        nextStatus,
        title: 'Selesaikan Pesanan',
        description: `Konfirmasi bahwa obat untuk pesanan ${order.order_code} telah diserahkan kepada pembeli dan pesanan dinyatakan Selesai?`,
        confirmLabel: 'Ya, Selesaikan',
        tone: 'success',
      });
    }
  };

  const openPaymentConfirm = (order) => {
    setConfirmAction({
      kind: 'confirm_payment',
      target: order,
      title: 'Konfirmasi Pembayaran Tunai',
      description: `Konfirmasi pembayaran sebesar ${formatRupiah(order.total_harga)} untuk pesanan ${order.order_code} sudah diterima? Stok fisik obat akan dipotong sesuai reservasi FEFO.`,
      confirmLabel: 'Ya, Pembayaran Lunas',
      tone: 'success',
    });
  };

  const openCancelConfirm = (order) => {
    setConfirmAction({
      kind: 'cancel_order',
      target: order,
      title: 'Batalkan Pesanan',
      description: `Yakin ingin membatalkan pesanan ${order.order_code}? Reservasi stok akan dilepaskan dan tindakan ini tidak dapat dibatalkan.`,
      confirmLabel: 'Ya, Batalkan Pesanan',
      tone: 'danger',
    });
  };

  const openResepConfirm = (resep, nextStatus) => {
    const code = `RSP-${String(resep.id).padStart(3, '0')}`;
    const isApprove = nextStatus === 'disetujui';
    setConfirmAction({
      kind: 'validate_resep',
      target: resep,
      nextStatus,
      title: isApprove ? 'Setujui Resep Dokter' : 'Tolak Resep Dokter',
      description: isApprove
        ? `Setujui resep ${code} milik ${resep.user?.username || 'pembeli'}? Setelah disetujui, pembeli dapat melanjutkan pemesanan obat keras dengan resep ini.`
        : `Tolak resep ${code} milik ${resep.user?.username || 'pembeli'}? Status resep yang sudah divalidasi tidak dapat diubah kembali.`,
      confirmLabel: isApprove ? 'Ya, Setujui Resep' : 'Ya, Tolak Resep',
      tone: isApprove ? 'success' : 'danger',
    });
  };

  const getOrderRowTone = (order) => {
    if (order.status === 'dibatalkan') return 'bg-[#FEE2E2]/60 hover:bg-[#FEE2E2]/85';
    if (order.status === 'siap_diambil') return 'bg-[#F3E8FF]/60 hover:bg-[#F3E8FF]/85';
    if (order.status === 'diproses' && order.order_source === 'mobile') {
      return 'bg-[#EFF6FF]/75 hover:bg-[#EFF6FF]';
    }
    return 'bg-white hover:bg-mediva-page/40';
  };

  const getResepRowTone = (resep) => {
    if (resep.status === 'menunggu_validasi') return 'bg-[#FEF3C7]/80 hover:bg-[#FEF3C7]';
    if (resep.status === 'ditolak') return 'bg-[#FEE2E2]/70 hover:bg-[#FEE2E2]';
    return 'bg-white hover:bg-mediva-page/40';
  };

  const handlePrintOrderReceipt = async (order) => {
    if (!order || printingReceipt) return;
    setPrintingReceipt(true);
    try {
      await printThermalReceipt({
        orderCode: order.kode_order || `ORD-${order.id}`,
        tanggal: order.created_at,
        orderSource: order.order_source,
        kasir: order.created_by_user?.username ?? 'Staf',
        pembeli: order.user?.username ?? 'Pembeli',
        metodePembayaran: order.metode_pembayaran,
        total: Number(order.total_harga || 0),
        items: (order.items ?? []).map((item) => ({
          nama: item.obat?.nama ?? 'Obat',
          qty: Number(item.qty || 0),
          harga: Number(item.harga || 0),
          subtotal: Number(item.subtotal ?? Number(item.qty || 0) * Number(item.harga || 0)),
        })),
      });
    } catch (err) {
      console.error('Gagal mencetak struk:', err);
      toast.error('Gagal menyiapkan cetak struk. Silakan coba lagi.');
    } finally {
      setPrintingReceipt(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader title="Pesanan & Validasi Resep" role={user?.role} />

      {/* Tab Navigation */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="inline-flex rounded-xl border border-mediva-border-soft bg-white p-1 shadow-sm">
          <button
            type="button"
            onClick={() => setActiveTab('orders')}
            className={`inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold transition ${
              activeTab === 'orders'
                ? 'bg-mediva-primary text-white shadow-sm'
                : 'text-mediva-muted hover:bg-mediva-page hover:text-mediva-text'
            }`}
          >
            <ClipboardDocumentListIcon className="h-4 w-4" aria-hidden="true" />
            <span>Daftar Pesanan</span>
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('resep')}
            className={`inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold transition ${
              activeTab === 'resep'
                ? 'bg-mediva-primary text-white shadow-sm'
                : 'text-mediva-muted hover:bg-mediva-page hover:text-mediva-text'
            }`}
          >
            <DocumentTextIcon className="h-4 w-4" aria-hidden="true" />
            <span>Validasi Resep</span>
            {pendingResepCount > 0 && (
              <span
                className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${
                  activeTab === 'resep'
                    ? 'bg-white/25 text-white'
                    : 'bg-amber-500 text-white'
                }`}
              >
                {pendingResepCount}
              </span>
            )}
          </button>
        </div>
      </div>

      {/* TAB 1: DAFTAR PESANAN */}
      {activeTab === 'orders' && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <SearchInput
              value={orderSearch}
              onChange={(val) => {
                setOrderSearch(val);
                setOrderPage(1);
              }}
              placeholder="Telusuri kode pesanan atau pembeli"
              className="w-full sm:w-80 lg:w-1/3"
            />

            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={loadOrders}
                className="inline-flex h-[38px] items-center gap-1.5 rounded-[5px] border border-mediva-border-soft bg-white px-3.5 text-xs font-semibold text-mediva-text transition hover:bg-mediva-page"
              >
                <ArrowPathIcon className="h-4 w-4 text-mediva-primary" aria-hidden="true" />
                <span>Muat Ulang</span>
              </button>

              <select
                aria-label="Filter sumber pesanan"
                value={sourceFilter}
                onChange={(e) => {
                  setSourceFilter(e.target.value);
                  setOrderPage(1);
                }}
                className="h-[38px] rounded-[5px] border border-mediva-border-soft bg-white px-3 text-xs font-medium text-mediva-text focus:border-mediva-primary focus:outline-none"
              >
                <option value="">Semua Sumber</option>
                <option value="mobile">Mobile Order</option>
                <option value="pos">POS Kasir</option>
              </select>

              <select
                aria-label="Filter status pesanan"
                value={statusFilter}
                onChange={(e) => {
                  setStatusFilter(e.target.value);
                  setOrderPage(1);
                }}
                className="h-[38px] rounded-[5px] border border-mediva-border-soft bg-white px-3 text-xs font-medium text-mediva-text focus:border-mediva-primary focus:outline-none"
              >
                <option value="">Semua Status</option>
                <option value="diproses">Diproses</option>
                <option value="siap_diambil">Siap Diambil</option>
                <option value="selesai">Selesai</option>
                <option value="dibatalkan">Dibatalkan</option>
              </select>
            </div>
          </div>

          <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm">
            <div className="overflow-x-auto">
              <table className="w-full border-collapse bg-white text-xs sm:text-[13px]">
                <thead className="bg-mediva-primary text-white">
                  <tr>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Kode Pesanan</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Sumber</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Pembeli / Kasir</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Total</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Pembayaran</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Status</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold">Detail</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 bg-white">
                  {ordersLoading ? (
                    <TableSkeletonRows columns={8} rows={6} />
                  ) : orders.length === 0 ? (
                    <tr>
                      <td colSpan={8} className="bg-white py-10 text-center text-xs text-mediva-muted">
                        Belum ada pesanan yang sesuai filter.
                      </td>
                    </tr>
                  ) : (
                    orders.map((order) => {
                      const isMobile = order.order_source === 'mobile';
                      const canConfirmCash =
                        isMobile &&
                        (order.status === 'diproses' || order.status === 'siap_diambil') &&
                        order.payment_status === 'unpaid' &&
                        order.metode_pembayaran === 'cash';
                      const canMarkReady = isMobile && order.status === 'diproses';
                      const canComplete =
                        isMobile &&
                        order.status === 'siap_diambil' &&
                        order.payment_status === 'paid';
                      const canCancel =
                        isMobile && (order.status === 'diproses' || order.status === 'siap_diambil');
                      const hasAnyAction = canConfirmCash || canMarkReady || canComplete || canCancel;

                      return (
                        <tr key={order.id} className={`transition-colors ${getOrderRowTone(order)}`}>
                          <td className="whitespace-nowrap px-4 py-3.5 font-mono font-semibold text-mediva-primary">
                            {order.order_code}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5">
                            <span
                              className={`inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase ${
                                isMobile
                                  ? 'bg-blue-100 text-blue-700'
                                  : 'bg-slate-200 text-slate-700'
                              }`}
                            >
                              {isMobile ? 'Mobile' : 'POS'}
                            </span>
                          </td>
                          <td className="px-4 py-3.5">
                            {isMobile ? (
                              <div>
                                <div className="font-medium text-slate-800">{order.user?.username ?? '-'}</div>
                                {order.user?.no_hp && (
                                  <div className="text-[11px] text-slate-500">{order.user.no_hp}</div>
                                )}
                              </div>
                            ) : (
                              <div className="text-slate-700">
                                Kasir: <span className="font-medium">{order.created_by_user?.username ?? 'Staf'}</span>
                              </div>
                            )}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5 font-semibold text-slate-800">
                            {formatRupiah(order.total_harga)}
                          </td>
                          <td className="px-4 py-3.5">
                            <div className="flex flex-col items-start gap-1">
                              <span className="text-[11px] font-semibold text-slate-600">
                                {formatPaymentMethod(order.metode_pembayaran)}
                              </span>
                              <StatusBadge status={order.payment_status} className="w-[116px]" />
                            </div>
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5">
                            <StatusBadge status={order.status} />
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5 text-center">
                            <button
                              type="button"
                              onClick={() => setDetailOrder(order)}
                              title="Lihat detail pesanan"
                              className="inline-flex h-8 shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg border border-mediva-border-soft bg-white px-2.5 text-[11px] font-semibold text-mediva-primary transition hover:bg-mediva-page"
                            >
                              <EyeIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                              <span>Detail</span>
                            </button>
                          </td>
                          <td className="px-4 py-3.5">
                            {hasAnyAction ? (
                              <div className="flex flex-col items-center justify-center gap-1.5">
                                {canConfirmCash && (
                                  <button
                                    type="button"
                                    onClick={() => openPaymentConfirm(order)}
                                    title="Konfirmasi pembayaran tunai diterima"
                                    className="inline-flex h-8 w-[116px] shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg bg-emerald-600 text-[11px] font-semibold text-white transition hover:bg-emerald-700"
                                  >
                                    <BanknotesIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span>Bayar</span>
                                  </button>
                                )}

                                {canMarkReady && (
                                  <button
                                    type="button"
                                    onClick={() => openOrderStatusConfirm(order, 'siap_diambil')}
                                    title="Ubah status menjadi Siap Diambil"
                                    className="inline-flex h-8 w-[116px] shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg bg-mediva-primary text-[11px] font-semibold text-white transition hover:bg-mediva-primary/90"
                                  >
                                    <CheckCircleIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span>Siap Diambil</span>
                                  </button>
                                )}

                                {canComplete && (
                                  <button
                                    type="button"
                                    onClick={() => openOrderStatusConfirm(order, 'selesai')}
                                    title="Tandai pesanan selesai"
                                    className="inline-flex h-8 w-[116px] shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg bg-green-600 text-[11px] font-semibold text-white transition hover:bg-green-700"
                                  >
                                    <CheckBadgeIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span>Selesai</span>
                                  </button>
                                )}

                                {canCancel && (
                                  <button
                                    type="button"
                                    onClick={() => openCancelConfirm(order)}
                                    title="Batalkan pesanan"
                                    className="inline-flex h-8 w-[116px] shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg border border-red-200 bg-red-50 text-[11px] font-semibold text-red-600 transition hover:bg-red-100"
                                  >
                                    <XCircleIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span>Batal</span>
                                  </button>
                                )}
                              </div>
                            ) : (
                              <div className="text-center text-[11px] text-slate-400">-</div>
                            )}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {orderPagination && orderPagination.last_page > 1 && (
            <div className="flex items-center justify-end gap-2">
              <Button
                variant="secondary"
                disabled={orderPage <= 1}
                onClick={() => setOrderPage((p) => Math.max(1, p - 1))}
              >
                Sebelumnya
              </Button>
              <span className="text-xs text-mediva-muted">
                Halaman {orderPage} dari {orderPagination.last_page}
              </span>
              <Button
                variant="secondary"
                disabled={orderPage >= orderPagination.last_page}
                onClick={() => setOrderPage((p) => p + 1)}
              >
                Berikutnya
              </Button>
            </div>
          )}
        </div>
      )}

      {/* TAB 2: VALIDASI RESEP */}
      {activeTab === 'resep' && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <SearchInput
              value={resepSearch}
              onChange={(val) => {
                setResepSearch(val);
                setResepPage(1);
              }}
              placeholder="Telusuri pembeli atau kode pesanan"
              className="w-full sm:w-80 lg:w-1/3"
            />

            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={loadReseps}
                className="inline-flex h-[38px] items-center gap-1.5 rounded-[5px] border border-mediva-border-soft bg-white px-3.5 text-xs font-semibold text-mediva-text transition hover:bg-mediva-page"
              >
                <ArrowPathIcon className="h-4 w-4 text-mediva-primary" aria-hidden="true" />
                <span>Muat Ulang</span>
              </button>

              <select
                aria-label="Filter status resep"
                value={resepStatusFilter}
                onChange={(e) => {
                  setResepStatusFilter(e.target.value);
                  setResepPage(1);
                }}
                className="h-[38px] rounded-[5px] border border-mediva-border-soft bg-white px-3 text-xs font-medium text-mediva-text focus:border-mediva-primary focus:outline-none"
              >
                <option value="">Semua Status Resep</option>
                <option value="menunggu_validasi">Menunggu Validasi</option>
                <option value="disetujui">Disetujui</option>
                <option value="ditolak">Ditolak</option>
              </select>
            </div>
          </div>

          <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm">
            <div className="overflow-x-auto">
              <table className="w-full border-collapse bg-white text-xs sm:text-[13px]">
                <thead className="bg-mediva-primary text-white">
                  <tr>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Kode Resep</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Pembeli</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Pesanan Terkait</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Foto Resep</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Status</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Validator</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold">Diunggah</th>
                    <th className="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 bg-white">
                  {resepsLoading ? (
                    <TableSkeletonRows columns={8} rows={5} />
                  ) : reseps.length === 0 ? (
                    <tr>
                      <td colSpan={8} className="bg-white py-10 text-center text-xs text-mediva-muted">
                        Belum ada resep dokter yang diunggah pembeli.
                      </td>
                    </tr>
                  ) : (
                    reseps.map((resep) => {
                      const isPending = resep.status === 'menunggu_validasi';
                      return (
                        <tr key={resep.id} className={`transition-colors ${getResepRowTone(resep)}`}>
                          <td className="whitespace-nowrap px-4 py-3.5 font-mono font-semibold text-mediva-primary">
                            RSP-{String(resep.id).padStart(3, '0')}
                          </td>
                          <td className="px-4 py-3.5">
                            <div className="font-medium text-slate-800">
                              {resep.user?.username ?? resep.user?.nama ?? '-'}
                            </div>
                            {resep.user?.no_hp && (
                              <div className="text-[11px] text-slate-500">{resep.user.no_hp}</div>
                            )}
                          </td>
                          <td className="px-4 py-3.5">
                            {resep.obat?.nama && (
                              <div className="mb-0.5 text-xs font-semibold text-mediva-primary">
                                {resep.obat.nama}
                              </div>
                            )}
                            {resep.order ? (
                              <div>
                                <div className="font-mono text-xs font-semibold text-slate-800">
                                  {resep.order.order_code}
                                </div>
                                <div className="text-[11px] text-slate-500">
                                  {formatRupiah(resep.order.total_harga)}
                                </div>
                              </div>
                            ) : (
                              <span className="text-xs text-slate-400">Belum ditautkan</span>
                            )}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5">
                            <button
                              type="button"
                              onClick={() => {
                                setPreviewResep(resep);
                              }}
                              className="inline-flex items-center gap-1.5 rounded-lg border border-mediva-border-soft bg-white px-3 py-1.5 text-xs font-semibold text-mediva-primary transition hover:bg-mediva-page"
                            >
                              <PhotoIcon className="h-4 w-4" aria-hidden="true" />
                              <span>Preview</span>
                            </button>
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5">
                            <StatusBadge status={resep.status} />
                          </td>
                          <td className="px-4 py-3.5 text-xs text-slate-600">
                            {resep.validator ? (
                              <div>
                                <div className="font-medium text-slate-800">
                                  {resep.validator.username ?? resep.validator.nama}
                                </div>
                                <div className="text-[11px] text-slate-500">
                                  {formatDateTime(resep.validated_at)}
                                </div>
                              </div>
                            ) : (
                              <span className="text-slate-400">Belum divalidasi</span>
                            )}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600">
                            {formatDateTime(resep.created_at)}
                          </td>
                          <td className="px-4 py-3.5">
                            {isPending ? (
                              <div className="flex items-center justify-center gap-1.5">
                                <button
                                  type="button"
                                  onClick={() => openResepConfirm(resep, 'disetujui')}
                                  className="inline-flex items-center gap-1 rounded-lg bg-green-600 px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-green-700"
                                >
                                  <CheckCircleIcon className="h-3.5 w-3.5" aria-hidden="true" />
                                  <span>Setujui</span>
                                </button>
                                <button
                                  type="button"
                                  onClick={() => openResepConfirm(resep, 'ditolak')}
                                  className="inline-flex items-center gap-1 rounded-lg bg-red-600 px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-red-700"
                                >
                                  <XCircleIcon className="h-3.5 w-3.5" aria-hidden="true" />
                                  <span>Tolak</span>
                                </button>
                              </div>
                            ) : (
                              <div className="text-center text-[11px] text-slate-400">Selesai</div>
                            )}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {resepPagination && resepPagination.last_page > 1 && (
            <div className="flex items-center justify-end gap-2">
              <Button
                variant="secondary"
                disabled={resepPage <= 1}
                onClick={() => setResepPage((p) => Math.max(1, p - 1))}
              >
                Sebelumnya
              </Button>
              <span className="text-xs text-mediva-muted">
                Halaman {resepPage} dari {resepPagination.last_page}
              </span>
              <Button
                variant="secondary"
                disabled={resepPage >= resepPagination.last_page}
                onClick={() => setResepPage((p) => p + 1)}
              >
                Berikutnya
              </Button>
            </div>
          )}
        </div>
      )}

      {/* MODAL DETAIL PESANAN */}
      {detailOrder && (
        <ModalPortal destructive={false} onBackdropClick={() => setDetailOrder(null)}>
          <div className="mediva-modal-in max-h-[90vh] w-full max-w-lg overflow-hidden rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex items-center justify-between border-b border-gray-100 px-6 py-4">
              <div>
                <h3 className="text-base font-bold text-slate-800">
                  Detail Pesanan {detailOrder.order_code}
                </h3>
                <p className="text-xs text-slate-500">
                  {detailOrder.order_source === 'mobile' ? 'Pesanan Mobile' : 'Transaksi POS Kasir'} ·{' '}
                  {formatDateTime(detailOrder.created_at)}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setDetailOrder(null)}
                aria-label="Tutup detail pesanan"
                className="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <div className="max-h-[70vh] space-y-4 overflow-y-auto px-6 py-5 text-sm">
              <div className="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3.5 text-xs">
                <div>
                  <span className="text-slate-500">Status Pesanan</span>
                  <div className="mt-1">
                    <StatusBadge status={detailOrder.status} />
                  </div>
                </div>
                <div>
                  <span className="text-slate-500">Status Pembayaran</span>
                  <div className="mt-1">
                    <StatusBadge status={detailOrder.payment_status} />
                  </div>
                </div>
                <div>
                  <span className="text-slate-500">Metode Pembayaran</span>
                  <p className="mt-0.5 font-semibold text-slate-800">
                    {formatPaymentMethod(detailOrder.metode_pembayaran)}
                  </p>
                </div>
                <div>
                  <span className="text-slate-500">
                    {detailOrder.order_source === 'mobile' ? 'Pembeli' : 'Kasir'}
                  </span>
                  <p className="mt-0.5 font-semibold text-slate-800">
                    {detailOrder.order_source === 'mobile'
                      ? `${detailOrder.user?.username ?? '-'} (${detailOrder.user?.no_hp ?? '-'})`
                      : detailOrder.created_by_user?.username ?? 'Staf'}
                  </p>
                </div>
                <div className="col-span-2">
                  <span className="text-slate-500">Waktu Pesanan</span>
                  <p className="mt-0.5 font-semibold text-slate-800">
                    {formatDateTime(detailOrder.created_at)}
                  </p>
                </div>
              </div>

              {detailOrder.resep_detail && (
                <div className="flex items-center justify-between rounded-lg border border-blue-100 bg-blue-50/70 px-3.5 py-2.5 text-xs">
                  <div>
                    <span className="font-semibold text-blue-900">
                      Resep Terlampir: RSP-{String(detailOrder.resep_detail.id).padStart(3, '0')}
                    </span>
                    <div className="mt-1">
                      <StatusBadge status={detailOrder.resep_detail.status} />
                    </div>
                  </div>
                  {detailOrder.resep_detail.foto_resep && (
                    <button
                      type="button"
                      onClick={() => {
                        setPreviewResep({
                          id: detailOrder.resep_detail.id,
                          foto_resep: detailOrder.resep_detail.foto_resep,
                          status: detailOrder.resep_detail.status,
                          user: detailOrder.user,
                        });
                      }}
                      className="rounded-lg bg-white px-3 py-1.5 font-semibold text-mediva-primary shadow-sm hover:bg-mediva-page"
                    >
                      Lihat Foto
                    </button>
                  )}
                </div>
              )}

              <div>
                <h4 className="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">
                  Daftar Item
                </h4>
                <div className="divide-y divide-slate-100 rounded-lg border border-slate-200">
                  {(detailOrder.items ?? []).map((item) => (
                    <div key={item.id} className="flex items-center justify-between px-3.5 py-2.5 text-xs">
                      <div>
                        <p className="font-semibold text-slate-800">{item.obat?.nama ?? 'Obat'}</p>
                        <p className="text-slate-500">
                          {item.qty} x {formatRupiah(item.harga)}
                          {item.obat?.jenis === 'keras' ? ' · Obat Keras' : ''}
                        </p>
                      </div>
                      <span className="font-semibold text-slate-800">
                        {formatRupiah(item.subtotal)}
                      </span>
                    </div>
                  ))}
                </div>
              </div>

              <div className="flex items-center justify-between border-t border-slate-200 pt-3">
                <span className="text-sm font-semibold text-slate-600">Total Pembayaran</span>
                <span className="text-base font-bold text-mediva-primary">
                  {formatRupiah(detailOrder.total_harga)}
                </span>
              </div>
            </div>

            <div className="flex items-center justify-between gap-3 border-t border-gray-100 px-6 py-3.5">
              <button
                type="button"
                onClick={() => setReceiptOrder(detailOrder)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-mediva-primary/30 bg-blue-50/70 px-3.5 py-2 text-xs font-semibold text-mediva-primary transition hover:bg-blue-100/80"
              >
                <DocumentTextIcon className="h-4 w-4" aria-hidden="true" />
                <span>Riwayat Struk</span>
              </button>
              <button
                type="button"
                onClick={() => setDetailOrder(null)}
                className="rounded-lg bg-mediva-primary px-4 py-2 text-xs font-semibold text-white hover:bg-mediva-primary/90"
              >
                Tutup
              </button>
            </div>
          </div>
        </ModalPortal>
      )}

      {/* MODAL PREVIEW RIWAYAT STRUK DIGITAL */}
      {receiptOrder && (
        <ModalPortal destructive={false} onBackdropClick={() => setReceiptOrder(null)}>
          <div className="mediva-modal-in flex max-h-[90vh] w-full max-w-sm flex-col overflow-hidden rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-3.5">
              <div>
                <h3 className="text-sm font-bold text-slate-800">Riwayat Struk Digital</h3>
                <p className="text-[11px] text-slate-500">
                  {receiptOrder.kode_order || `ORD-${receiptOrder.id}`}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setReceiptOrder(null)}
                aria-label="Tutup riwayat struk"
                className="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto bg-slate-50/80 p-4">
              <div className="mx-auto rounded-lg border border-dashed border-slate-300 bg-white px-5 py-5 font-mono text-[11.5px] leading-relaxed text-slate-800 shadow-sm">
                <div className="text-center">
                  <img
                    src={medivaLogo}
                    alt="Mediva Logo"
                    className="mx-auto mb-1.5 h-9 w-auto object-contain"
                  />
                  <p className="text-[13px] font-bold tracking-wide text-slate-900">
                    APOTEK MEDIVA
                  </p>
                  <p className="text-[10.5px] text-slate-500">Smart Medicine Platform</p>
                  <p className="text-[10.5px] text-slate-500">Indramayu, Jawa Barat</p>
                </div>

                <hr className="my-3 border-0 border-t border-dashed border-slate-300" />

                <div className="space-y-1 text-[11px]">
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">No. Struk</span>
                    <span className="text-right font-semibold text-slate-900">
                      {receiptOrder.kode_order || `ORD-${receiptOrder.id}`}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">Waktu</span>
                    <span className="text-right text-slate-800">
                      {formatReceiptDateTime(receiptOrder.created_at)}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">Sumber</span>
                    <span className="text-right text-slate-800">
                      {receiptOrder.order_source === 'mobile' ? 'Aplikasi Mobile' : 'POS Kasir'}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">
                      {receiptOrder.order_source === 'mobile' ? 'Pembeli' : 'Kasir'}
                    </span>
                    <span className="text-right text-slate-800">
                      {receiptOrder.order_source === 'mobile'
                        ? receiptOrder.user?.username ?? '-'
                        : receiptOrder.created_by_user?.username ?? 'Staf'}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">Metode</span>
                    <span className="text-right text-slate-800">
                      {formatReceiptMethod(receiptOrder.metode_pembayaran)}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500">Status</span>
                    <span
                      className={`text-right font-bold uppercase ${
                        receiptOrder.payment_status === 'paid'
                          ? 'text-emerald-700'
                          : receiptOrder.status === 'dibatalkan'
                            ? 'text-rose-600'
                            : 'text-amber-600'
                      }`}
                    >
                      {receiptOrder.status === 'dibatalkan'
                        ? 'Dibatalkan'
                        : receiptOrder.payment_status === 'paid'
                          ? 'Lunas'
                          : 'Belum Lunas'}
                    </span>
                  </div>
                </div>

                <hr className="my-3 border-0 border-t border-dashed border-slate-300" />

                <div className="space-y-2">
                  {(receiptOrder.items ?? []).map((item) => {
                    const qty = Number(item.qty || 0);
                    const harga = Number(item.harga || 0);
                    const subtotal = Number(item.subtotal ?? qty * harga);
                    return (
                      <div key={item.id}>
                        <p className="font-bold text-slate-900">{item.obat?.nama ?? 'Obat'}</p>
                        <div className="flex justify-between gap-2 text-[11px] text-slate-600">
                          <span>
                            {qty} x {formatReceiptRupiah(harga)}
                          </span>
                          <span className="font-semibold text-slate-800">
                            {formatReceiptRupiah(subtotal)}
                          </span>
                        </div>
                      </div>
                    );
                  })}
                </div>

                <hr className="my-3 border-0 border-t border-dashed border-slate-300" />

                <div className="flex items-center justify-between text-[13px] font-bold text-slate-900">
                  <span>TOTAL</span>
                  <span>{formatReceiptRupiah(receiptOrder.total_harga)}</span>
                </div>

                <hr className="my-3 border-0 border-t border-dashed border-slate-300" />

                <div className="text-center text-[10.5px] text-slate-500">
                  <p>Terima kasih atas kunjungan</p>
                  <p>Semoga lekas sembuh!</p>
                </div>
              </div>
            </div>

            <div className="flex shrink-0 items-center justify-between gap-2 border-t border-gray-100 px-5 py-3">
              <button
                type="button"
                disabled={printingReceipt}
                onClick={() => handlePrintOrderReceipt(receiptOrder)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-mediva-border bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
              >
                <PrinterIcon className="h-4 w-4 text-mediva-primary" aria-hidden="true" />
                <span>{printingReceipt ? 'Menyiapkan...' : 'Cetak Struk'}</span>
              </button>
              <button
                type="button"
                onClick={() => setReceiptOrder(null)}
                className="rounded-lg bg-mediva-primary px-4 py-2 text-xs font-semibold text-white hover:bg-mediva-primary/90"
              >
                Tutup
              </button>
            </div>
          </div>
        </ModalPortal>
      )}

      {/* MODAL PREVIEW FOTO RESEP */}
      {previewResep && (
        <ModalPortal destructive={false} onBackdropClick={() => setPreviewResep(null)}>
          <div className="mediva-modal-in flex max-h-[90vh] w-full max-w-xl flex-col overflow-hidden rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-3">
              <div>
                <h3 className="text-base font-bold text-slate-800">
                  Foto Resep RSP-{String(previewResep.id).padStart(3, '0')}
                </h3>
                <p className="text-xs text-slate-500">
                  Pembeli: {previewResep.user?.username ?? previewResep.user?.nama ?? '-'}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setPreviewResep(null)}
                aria-label="Tutup preview resep"
                className="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <div className="flex min-h-0 flex-1 items-center justify-center overflow-hidden p-4">
              {previewStatus === 'loading' ? (
                <div className="flex w-full flex-col items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50 py-14 text-center text-xs text-slate-500">
                  <ArrowPathIcon className="mb-2 h-8 w-8 animate-spin text-mediva-primary" aria-hidden="true" />
                  <p className="font-medium text-slate-700">Memuat foto resep terproteksi...</p>
                </div>
              ) : previewStatus === 'ready' && previewBlobUrl ? (
                <img
                  src={previewBlobUrl}
                  alt={`Resep RSP-${previewResep.id}`}
                  onError={() => setPreviewStatus('error')}
                  className="max-h-[calc(90vh-148px)] w-auto max-w-full rounded-lg border border-slate-200 bg-slate-50 object-contain"
                />
              ) : previewStatus === 'unauthorized' ? (
                <div className="flex w-full flex-col items-center justify-center rounded-lg border border-dashed border-amber-300 bg-amber-50 py-10 text-center text-xs text-amber-800">
                  <LockClosedIcon className="mb-2 h-10 w-10 text-amber-500" aria-hidden="true" />
                  <p className="font-semibold text-amber-900">Akses Ditolak</p>
                  <p className="mt-1 px-4 text-amber-700">
                    Anda tidak memiliki izin untuk melihat dokumen resep ini.
                  </p>
                </div>
              ) : (
                <div className="flex w-full flex-col items-center justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50 py-10 text-center text-xs text-slate-500">
                  <PhotoIcon className="mb-2 h-10 w-10 text-slate-400" aria-hidden="true" />
                  <p className="font-medium text-slate-700">Gambar resep tidak dapat dimuat</p>
                </div>
              )}
            </div>

            <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-gray-100 px-5 py-3">
              <StatusBadge status={previewResep.status} />
              <div className="flex items-center gap-2">
                {previewStatus === 'ready' && previewBlobUrl && (
                  <a
                    href={previewBlobUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1.5 rounded-lg bg-mediva-primary px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-mediva-primary/90"
                  >
                    <ArrowTopRightOnSquareIcon className="h-4 w-4" aria-hidden="true" />
                    <span>Lihat Resep</span>
                  </a>
                )}
                <button
                  type="button"
                  onClick={() => setPreviewResep(null)}
                  className="rounded-lg border border-gray-200 px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-50"
                >
                  Tutup
                </button>
              </div>
            </div>
          </div>
        </ModalPortal>
      )}

      {/* MODAL KONFIRMASI AKSI */}
      {confirmAction && (
        <ModalPortal
          destructive={confirmAction.tone === 'danger'}
          onBackdropClick={() => !actionLoading && setConfirmAction(null)}
        >
          <div
            className={`mediva-modal-in w-full max-w-sm rounded-xl bg-white p-6 ${
              confirmAction.tone === 'danger'
                ? 'shadow-xl'
                : 'border border-mediva-border shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]'
            }`}
          >
            <div className="mb-4 flex items-center justify-center">
              <div
                className={`flex h-12 w-12 items-center justify-center rounded-full ${
                  confirmAction.tone === 'danger'
                    ? 'bg-red-100 text-red-600'
                    : confirmAction.tone === 'success'
                      ? 'bg-green-100 text-green-600'
                      : 'bg-blue-100 text-mediva-primary'
                }`}
              >
                {confirmAction.tone === 'danger' ? (
                  <ExclamationTriangleIcon className="h-6 w-6" aria-hidden="true" />
                ) : (
                  <CheckCircleIcon className="h-6 w-6" aria-hidden="true" />
                )}
              </div>
            </div>
            <h3 className="mb-2 text-center text-base font-semibold text-slate-800">
              {confirmAction.title}
            </h3>
            <p className="mb-6 text-center text-sm text-slate-500">{confirmAction.description}</p>
            <div className="flex justify-center gap-3">
              <button
                type="button"
                disabled={actionLoading}
                onClick={() => setConfirmAction(null)}
                className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={actionLoading}
                onClick={executeConfirmedAction}
                className={`rounded-lg px-4 py-2 text-sm font-medium text-white transition disabled:opacity-50 ${
                  confirmAction.tone === 'danger'
                    ? 'bg-red-600 hover:bg-red-700'
                    : confirmAction.tone === 'success'
                      ? 'bg-green-600 hover:bg-green-700'
                      : 'bg-mediva-primary hover:bg-mediva-primary/90'
                }`}
              >
                {actionLoading ? 'Memproses...' : confirmAction.confirmLabel}
              </button>
            </div>
          </div>
        </ModalPortal>
      )}
    </div>
  );
}
