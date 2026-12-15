import { useCallback, useEffect, useMemo, useState } from "react";
import {
  MagnifyingGlassIcon,
  PlusIcon,
  MinusIcon,
  TrashIcon,
  CheckCircleIcon,
  ExclamationTriangleIcon,
  BanknotesIcon,
  QrCodeIcon,
  ShoppingBagIcon,
<<<<<<< HEAD
=======
  PrinterIcon,
  EyeIcon,
  ArrowPathIcon,
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
} from "@heroicons/react/24/outline";
import { useAuth } from "../hooks/useAuth";
import { useToast } from "../hooks/useToast";
import { PageHeader } from "../components/PageHeader";
import { ModalPortal } from "../components/ModalPortal";
import { ProductGridSkeleton } from "../components/Skeleton";
<<<<<<< HEAD
import { extractApiError } from "../utils/errorHelper";
import { resolveStorageUrl } from "../utils/urlHelper";
=======
import { ReceiptThermal } from "../components/ReceiptThermal";
import { extractApiError } from "../utils/errorHelper";
import { resolveStorageUrl } from "../utils/urlHelper";
import {
  printThermalReceipt,
  changePrinterPort,
  isWebSerialSupported,
} from "../utils/thermalPrinter";
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
import { getMedicines, createPosTransaction } from "../services/cashierService";
import {
  getCart,
  addToCart,
  updateCartQuantity,
  removeFromCart,
  getCartTotal,
  clearCart,
} from "../services/cartService";

const QUICK_CASH_AMOUNTS = [20000, 50000, 100000, 200000];

const formatRupiah = (value) =>
  new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
  }).format(Number(value) || 0);

export default function Kasir() {
  const { user } = useAuth();
  const toast = useToast();

  const [medicines, setMedicines] = useState([]);
  const [cart, setCart] = useState(() => getCart());
  const [search, setSearch] = useState("");
  const [jenisFilter, setJenisFilter] = useState("");

  const [paymentMethod, setPaymentMethod] = useState("cash");
  const [amountReceived, setAmountReceived] = useState("");

  const [loadingMedicines, setLoadingMedicines] = useState(true);
  const [loadingPayment, setLoadingPayment] = useState(false);
<<<<<<< HEAD
  const [success, setSuccess] = useState(null);
=======
  const [lastTransaction, setLastTransaction] = useState(null);
  const [printingReceipt, setPrintingReceipt] = useState(false);
  const [changingPort, setChangingPort] = useState(false);
  const [showReceiptPreview, setShowReceiptPreview] = useState(false);
  const webSerialSupported = isWebSerialSupported();
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

  const loadMedicines = useCallback(async () => {
    setLoadingMedicines(true);
    try {
      const items = await getMedicines({ search, jenis: jenisFilter });
      setMedicines(items);
    } catch (err) {
      const parsed = extractApiError(
        err,
        "Katalog obat belum dapat dimuat. Pastikan server backend berjalan."
      );
      toast.error(parsed.message);
    } finally {
      setLoadingMedicines(false);
    }
  }, [search, jenisFilter, toast]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadMedicines();
    }, 250);

    return () => clearTimeout(timer);
  }, [loadMedicines]);

  const cartQtyByObatId = useMemo(() => {
    const map = new Map();
    cart.forEach((item) => {
      map.set(String(item.obat_id), Number(item.qty || 0));
    });
    return map;
  }, [cart]);

  const total = useMemo(() => getCartTotal(cart), [cart]);
  const totalItems = useMemo(
    () => cart.reduce((sum, item) => sum + Number(item.qty || 0), 0),
    [cart]
  );
  const hasHardMedicine = useMemo(
    () => cart.some((item) => String(item.jenis || "").toLowerCase() === "keras"),
    [cart]
  );

  const received = Number(amountReceived) || 0;
  const change = Math.max(0, received - total);
  const cashPaymentEnough = total > 0 && received >= total;

  const canSubmit =
    !loadingPayment &&
    cart.length > 0 &&
    (paymentMethod === "cash" ? cashPaymentEnough : true);

  const refreshCart = () => setCart(getCart());

  const handleSelectMethod = (method) => {
    setPaymentMethod(method);
    if (method === "qris") {
      setAmountReceived("");
    }
  };

  const handleAddMedicine = (medicine) => {
    try {
      if (!medicine.id) throw new Error("ID obat tidak ditemukan.");
      if (medicine.stok < 1) throw new Error("Stok obat sedang kosong.");
      addToCart(medicine, 1);
      refreshCart();
    } catch (err) {
      toast.error(err.message || "Obat gagal ditambahkan ke keranjang.");
    }
  };

  const handleQuantity = (id, qty) => {
    const item = cart.find((row) => String(row.obat_id) === String(id));
    if (!item || qty < 1) return;

    if (qty > Number(item.stok)) {
      toast.warning(`Jumlah obat melebihi stok yang tersedia (${item.stok}).`);
      return;
    }

    updateCartQuantity(id, qty);
    refreshCart();
  };

  const handleRemove = (id) => {
    removeFromCart(id);
    refreshCart();
  };

  const handleClearCart = () => {
    clearCart();
    setCart([]);
    setAmountReceived("");
  };

  const handlePayment = async (event) => {
    event.preventDefault();

    if (cart.length === 0) {
      toast.warning("Keranjang masih kosong. Pilih obat terlebih dahulu.");
      return;
    }

    const invalidItem = cart.some(
      (item) =>
        !item.obat_id ||
        Number(item.qty) < 1 ||
        Number(item.qty) > Number(item.stok)
    );
    if (invalidItem) {
      toast.warning("Periksa kembali jumlah dan stok obat di keranjang.");
      return;
    }

    if (paymentMethod === "cash") {
      if (!amountReceived || received <= 0) {
        toast.warning("Masukkan nominal uang yang diterima.");
        return;
      }
      if (received < total) {
        toast.warning("Uang yang diterima belum mencukupi total pembayaran.");
        return;
      }
    }

    const snapshotItems = cart.map((item) => ({
      nama: item.nama,
      qty: Number(item.qty),
<<<<<<< HEAD
=======
      harga: Number(item.harga),
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
      subtotal: Number(item.harga) * Number(item.qty),
    }));

    const payload = {
      items: cart.map((item) => ({
        obat_id: Number(item.obat_id),
        qty: Number(item.qty),
      })),
      metode_pembayaran: paymentMethod,
      ...(paymentMethod === "cash"
        ? { uang_diterima: received }
        : { payment_confirmed: true }),
    };

    try {
      setLoadingPayment(true);
      const data = await createPosTransaction(payload);

<<<<<<< HEAD
      setSuccess({
        code: data.order_code,
        metode: data.metode_pembayaran,
        total: data.total_harga || total,
        received: paymentMethod === "cash" ? (data.uang_diterima ?? received) : null,
        change: paymentMethod === "cash" ? (data.kembalian ?? change) : null,
        items: snapshotItems,
      });
=======
      const resolvedMethod = data.metode_pembayaran || paymentMethod;
      const resolvedTotal = data.total_harga || total;
      const resolvedReceived =
        resolvedMethod === "cash" ? (data.uang_diterima ?? received) : null;
      const resolvedChange =
        resolvedMethod === "cash" ? (data.kembalian ?? change) : null;
      const resolvedCreatedAt = data.created_at || new Date().toISOString();
      const resolvedCashier = user?.username || user?.name || "Kasir";

      setLastTransaction({
        orderCode: data.order_code,
        code: data.order_code,
        tanggal: resolvedCreatedAt,
        createdAt: resolvedCreatedAt,
        kasir: resolvedCashier,
        cashierName: resolvedCashier,
        metode: resolvedMethod,
        metodePembayaran: resolvedMethod === "qris" ? "QRIS" : "Tunai",
        total: resolvedTotal,
        uangDiterima: resolvedReceived,
        received: resolvedReceived,
        kembalian: resolvedChange,
        change: resolvedChange,
        items: snapshotItems,
      });
      setShowReceiptPreview(false);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

      clearCart();
      setCart([]);
      setAmountReceived("");
      await loadMedicines();
    } catch (err) {
      const parsed = extractApiError(
        err,
        "Transaksi gagal disimpan. Periksa kembali koneksi dan stok obat."
      );
      toast.error(parsed.message);
    } finally {
      setLoadingPayment(false);
    }
  };

  return (
    <div className="min-h-[calc(100vh-4rem)] w-full text-mediva-text">
      <PageHeader title="Kasir Offline" role={user?.role} />

      <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_370px]">
        {/* KATALOG OBAT */}
        <section className="rounded-[20px] border-2 border-mediva-border bg-white p-5 shadow-mediva-panel">
          <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-base font-semibold text-mediva-text">Katalog Obat</h2>

            <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
              <div className="relative flex-1 sm:w-52 sm:flex-none">
                <MagnifyingGlassIcon
                  className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mediva-muted"
                  aria-hidden="true"
                />
                <input
                  type="search"
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                  placeholder="Cari nama obat..."
                  className="h-9 w-full rounded-lg border border-mediva-border-soft bg-white pl-9 pr-3 text-xs text-mediva-text outline-none placeholder:text-mediva-muted focus:border-mediva-primary focus:ring-2 focus:ring-mediva-primary/20"
                />
              </div>
              <select
                aria-label="Filter jenis obat"
                value={jenisFilter}
                onChange={(e) => setJenisFilter(e.target.value)}
                className="h-9 rounded-lg border border-mediva-border-soft bg-white px-2.5 text-xs text-mediva-text outline-none focus:border-mediva-primary"
              >
                <option value="">Semua Jenis</option>
                <option value="biasa">Obat Biasa</option>
                <option value="keras">Obat Keras</option>
              </select>
            </div>
          </div>

          {loadingMedicines ? (
            <ProductGridSkeleton count={6} />
          ) : medicines.length === 0 ? (
            <div className="py-16 text-center text-sm text-mediva-muted">
              Obat tidak ditemukan.
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
              {medicines.map((medicine) => {
                const qtyInCart = cartQtyByObatId.get(String(medicine.id)) || 0;
                const isOutOfStock = medicine.stok < 1;

                return (
                  <button
                    type="button"
                    key={medicine.id}
                    onClick={() => handleAddMedicine(medicine)}
                    disabled={isOutOfStock}
                    className={`group flex flex-col justify-between rounded-xl border p-4 text-left transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 disabled:hover:shadow-none ${
                      qtyInCart > 0
                        ? "border-mediva-primary bg-mediva-page/60 shadow-sm"
                        : "border-mediva-border-soft bg-white hover:border-mediva-primary/60 hover:bg-mediva-page/30"
                    }`}
                  >
                    <div className="mb-3 flex items-start justify-between gap-2">
                      {medicine.foto ? (
                        <img
                          src={resolveStorageUrl(medicine.foto)}
                          alt={medicine.nama}
                          className="h-9 w-9 rounded-lg object-cover"
                        />
                      ) : (
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-mediva-chip text-mediva-primary group-hover:bg-mediva-primary group-hover:text-white transition-colors">
                          <PlusIcon className="h-5 w-5" aria-hidden="true" />
                        </span>
                      )}

                      <div className="flex flex-wrap justify-end gap-1">
                        {qtyInCart > 0 && (
                          <span className="rounded-full bg-mediva-primary px-2 py-0.5 text-[10px] font-bold text-white">
                            {qtyInCart}x
                          </span>
                        )}
                        {medicine.jenis === "keras" && (
                          <span className="rounded-full bg-[#F44336] px-2 py-0.5 text-[10px] font-bold uppercase text-white">
                            Keras
                          </span>
                        )}
                      </div>
                    </div>

                    <div>
                      <span className="block truncate text-[13px] font-semibold text-mediva-text">
                        {medicine.nama}
                      </span>
                      <span className="mt-1 block text-[13px] font-bold text-[#25ad4b]">
                        {formatRupiah(medicine.harga)}
                      </span>
                      <span className="mt-1 block text-[11px] text-mediva-muted">
                        Stok: {medicine.stok}
                      </span>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </section>

        {/* KERANJANG & PEMBAYARAN */}
        <form
          onSubmit={handlePayment}
          className="flex flex-col rounded-[20px] border-2 border-mediva-border bg-white p-5 shadow-mediva-panel lg:sticky lg:top-6"
        >
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-base font-semibold text-mediva-text">
              Keranjang {totalItems > 0 && `(${totalItems})`}
            </h2>
            {cart.length > 0 && (
              <button
                type="button"
                onClick={handleClearCart}
                className="text-xs font-medium text-red-600 hover:underline"
              >
                Kosongkan
              </button>
            )}
          </div>

          {hasHardMedicine && (
            <div className="mb-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
              <ExclamationTriangleIcon className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
              <span>
                Terdapat <strong>obat keras</strong> — pastikan staf sudah memeriksa resep fisik pelanggan.
              </span>
            </div>
          )}

          {/* DAFTAR ITEM KERANJANG */}
          <div className="max-h-[260px] flex-1 space-y-3 overflow-y-auto pr-1">
            {cart.length === 0 ? (
              <div className="flex flex-col items-center justify-center py-12 text-center text-xs text-mediva-muted">
                <ShoppingBagIcon className="mb-2 h-9 w-9 text-mediva-border" aria-hidden="true" />
                <span>Keranjang Kosong</span>
              </div>
            ) : (
              cart.map((item) => (
                <div
                  key={item.obat_id}
                  className="border-b border-mediva-border-soft pb-3"
                >
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="truncate text-xs font-semibold text-mediva-text">
                        {item.nama}
                      </p>
                      <p className="mt-0.5 text-[11px] text-mediva-muted">
                        {formatRupiah(item.harga)} / item
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => handleRemove(item.obat_id)}
                      className="rounded p-1 text-red-500 hover:bg-red-50 hover:text-red-700"
                      aria-label={`Hapus ${item.nama}`}
                    >
                      <TrashIcon className="h-4 w-4" aria-hidden="true" />
                    </button>
                  </div>

                  <div className="mt-2 flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => handleQuantity(item.obat_id, item.qty - 1)}
                        disabled={item.qty <= 1}
                        aria-label={`Kurangi ${item.nama}`}
                        className="rounded-md border border-mediva-border p-1 text-mediva-primary hover:bg-mediva-chip disabled:opacity-40"
                      >
                        <MinusIcon className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                      <span className="min-w-5 text-center text-xs font-semibold">
                        {item.qty}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleQuantity(item.obat_id, item.qty + 1)}
                        disabled={item.qty >= item.stok}
                        aria-label={`Tambah ${item.nama}`}
                        className="rounded-md border border-mediva-border p-1 text-mediva-primary hover:bg-mediva-chip disabled:opacity-40"
                      >
                        <PlusIcon className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                    </div>

                    <span className="text-xs font-semibold text-mediva-text">
                      {formatRupiah(item.harga * item.qty)}
                    </span>
                  </div>
                </div>
              ))
            )}
          </div>

          {/* TOTAL DAN PEMBAYARAN */}
          <div className="mt-4 space-y-3 border-t border-mediva-border-soft pt-4">
            <div className="flex items-center justify-between text-sm font-semibold text-mediva-text">
              <span>Total {totalItems > 0 && `(${totalItems} item)`}</span>
              <span className="text-base font-bold text-mediva-primary">
                {formatRupiah(total)}
              </span>
            </div>

            {/* PILIH METODE PEMBAYARAN: TUNAI ATAU QRIS */}
            <div className="grid grid-cols-2 gap-2">
              <button
                type="button"
                onClick={() => handleSelectMethod("cash")}
                className={`flex items-center justify-center gap-1.5 rounded-lg border py-2 text-xs font-semibold transition ${
                  paymentMethod === "cash"
                    ? "border-mediva-primary bg-mediva-primary text-white"
                    : "border-mediva-border-soft bg-white text-mediva-text hover:bg-mediva-page/60"
                }`}
              >
                <BanknotesIcon className="h-4 w-4" aria-hidden="true" />
                <span>Tunai</span>
              </button>
              <button
                type="button"
                onClick={() => handleSelectMethod("qris")}
                className={`flex items-center justify-center gap-1.5 rounded-lg border py-2 text-xs font-semibold transition ${
                  paymentMethod === "qris"
                    ? "border-mediva-primary bg-mediva-primary text-white"
                    : "border-mediva-border-soft bg-white text-mediva-text hover:bg-mediva-page/60"
                }`}
              >
                <QrCodeIcon className="h-4 w-4" aria-hidden="true" />
                <span>QRIS</span>
              </button>
            </div>

            {paymentMethod === "cash" ? (
              <div className="space-y-2.5">
                <div>
                  <label
                    htmlFor="cashReceived"
                    className="mb-1 block text-xs font-medium text-mediva-muted"
                  >
                    Uang Diterima (Rp)
                  </label>
                  <input
                    id="cashReceived"
                    type="number"
                    min="1"
                    step="1"
                    value={amountReceived}
                    onChange={(event) => setAmountReceived(event.target.value)}
                    placeholder="Masukkan nominal uang"
                    className="h-10 w-full rounded-lg border border-mediva-border px-3 text-sm text-mediva-text outline-none focus:border-mediva-primary focus:ring-2 focus:ring-mediva-primary/20"
                  />
                </div>

                {total > 0 && (
                  <div className="flex flex-wrap gap-1.5">
                    <button
                      type="button"
                      onClick={() => setAmountReceived(String(total))}
                      className="rounded-md border border-mediva-primary bg-mediva-chip px-2 py-1 text-[11px] font-semibold text-mediva-primary hover:bg-mediva-primary hover:text-white transition"
                    >
                      Uang Pas
                    </button>
                    {QUICK_CASH_AMOUNTS.map((val) => (
                      <button
                        key={val}
                        type="button"
                        onClick={() => setAmountReceived(String(val))}
                        className="rounded-md border border-mediva-border-soft bg-white px-2 py-1 text-[11px] text-mediva-text hover:bg-mediva-page transition"
                      >
                        {formatRupiah(val)}
                      </button>
                    ))}
                  </div>
                )}

                {amountReceived && received < total && (
                  <p className="text-xs font-medium text-red-600">
                    Uang kurang {formatRupiah(total - received)}
                  </p>
                )}

                {amountReceived && cashPaymentEnough && (
                  <p className="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                    Kembalian: {formatRupiah(change)}
                  </p>
                )}
              </div>
            ) : (
              <div className="rounded-lg border border-mediva-border-soft bg-mediva-page/60 p-3 text-xs text-mediva-muted">
                <p className="font-semibold text-mediva-text">
                  Pembayaran QRIS Manual — {formatRupiah(total)}
                </p>
                <p className="mt-1">
                  Pastikan pembayaran QRIS pelanggan sudah masuk di aplikasi merchant apotek sebelum menekan tombol konfirmasi di bawah.
                </p>
              </div>
            )}

            <button
              type="submit"
              disabled={!canSubmit}
              className="flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-mediva-primary text-xs font-semibold text-white transition hover:bg-mediva-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {loadingPayment ? (
                <span>Memproses...</span>
              ) : paymentMethod === "cash" ? (
                <>
                  <BanknotesIcon className="h-4 w-4" aria-hidden="true" />
                  <span>Bayar Sekarang</span>
                </>
              ) : (
                <>
                  <QrCodeIcon className="h-4 w-4" aria-hidden="true" />
                  <span>Konfirmasi QRIS Masuk</span>
                </>
              )}
            </button>
          </div>
        </form>
      </div>

      {/* MODAL TRANSAKSI BERHASIL */}
<<<<<<< HEAD
      {success && (
        <ModalPortal destructive={false} onBackdropClick={() => setSuccess(null)}>
=======
      {lastTransaction && (
        <ModalPortal
          destructive={false}
          onBackdropClick={() => {
            setLastTransaction(null);
            setShowReceiptPreview(false);
          }}
        >
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
          <div className="mediva-modal-in max-h-[90vh] w-full max-w-sm overflow-y-auto rounded-2xl border border-mediva-border bg-white p-7 text-center shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <CheckCircleIcon className="mx-auto mb-3 h-14 w-14 text-emerald-500" aria-hidden="true" />

            <h2 className="text-xl font-bold text-mediva-text">Transaksi Berhasil!</h2>
            <p className="mt-1 text-sm text-mediva-muted">Transaksi berhasil disimpan.</p>

            <div className="my-5 space-y-2.5 rounded-xl bg-mediva-page/70 p-4 text-left text-sm">
              <div className="flex justify-between gap-3">
                <span className="text-mediva-muted">Kode Transaksi</span>
<<<<<<< HEAD
                <strong className="font-mono text-mediva-primary">{success.code}</strong>
=======
                <strong className="font-mono text-mediva-primary">{lastTransaction.code}</strong>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              </div>

              <div className="flex justify-between">
                <span className="text-mediva-muted">Metode</span>
<<<<<<< HEAD
                <strong>{success.metode === "qris" ? "QRIS Manual" : "Tunai"}</strong>
=======
                <strong>{lastTransaction.metode === "qris" ? "QRIS Manual" : "Tunai"}</strong>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              </div>

              <div className="flex justify-between">
                <span className="text-mediva-muted">Total</span>
<<<<<<< HEAD
                <strong>{formatRupiah(success.total)}</strong>
              </div>

              {success.metode === "cash" && (
                <>
                  <div className="flex justify-between">
                    <span className="text-mediva-muted">Uang Diterima</span>
                    <strong>{formatRupiah(success.received)}</strong>
=======
                <strong>{formatRupiah(lastTransaction.total)}</strong>
              </div>

              {lastTransaction.metode === "cash" && (
                <>
                  <div className="flex justify-between">
                    <span className="text-mediva-muted">Uang Diterima</span>
                    <strong>{formatRupiah(lastTransaction.received)}</strong>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                  </div>
                  <div className="flex justify-between border-t border-mediva-border-soft pt-2.5">
                    <span className="font-semibold">Kembalian</span>
                    <strong className="text-emerald-600">
<<<<<<< HEAD
                      {formatRupiah(success.change)}
=======
                      {formatRupiah(lastTransaction.change)}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                    </strong>
                  </div>
                </>
              )}
            </div>

            <button
              type="button"
<<<<<<< HEAD
              onClick={() => setSuccess(null)}
=======
              onClick={() => {
                setLastTransaction(null);
                setShowReceiptPreview(false);
              }}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              className="w-full rounded-xl bg-mediva-primary py-3 text-sm font-semibold text-white transition hover:bg-mediva-primary/90"
            >
              Transaksi Berikutnya
            </button>
<<<<<<< HEAD
=======

            <button
              type="button"
              disabled={printingReceipt || changingPort}
              onClick={async () => {
                try {
                  setPrintingReceipt(true);
                  const res = await printThermalReceipt(lastTransaction);
                  if (res?.mode === "serial") {
                    toast.success("Struk berhasil dikirim ke printer thermal.");
                  } else {
                    toast.info("Browser tidak mendukung Web Serial; membuka dialog cetak 58 mm.");
                  }
                } catch (err) {
                  if (err?.code === "PORT_CANCELLED") {
                    toast.warning(err.message);
                  } else {
                    toast.error(err?.message || "Gagal mencetak struk ke printer.");
                  }
                } finally {
                  setPrintingReceipt(false);
                }
              }}
              className="mt-2.5 flex w-full items-center justify-center gap-2 rounded-xl border border-mediva-primary bg-white py-3 text-sm font-semibold text-mediva-primary transition hover:bg-mediva-page disabled:cursor-not-allowed disabled:opacity-60"
            >
              {printingReceipt ? (
                <span
                  className="h-4 w-4 animate-spin rounded-full border-2 border-mediva-primary border-t-transparent"
                  aria-hidden="true"
                />
              ) : (
                <PrinterIcon className="h-4 w-4" aria-hidden="true" />
              )}
              <span>{printingReceipt ? "Mencetak Struk..." : "Cetak Struk"}</span>
            </button>

            {webSerialSupported && (
              <button
                type="button"
                disabled={printingReceipt || changingPort}
                onClick={async () => {
                  try {
                    setChangingPort(true);
                    await changePrinterPort();
                    toast.success(
                      "Port printer baru berhasil terhubung. Klik Cetak Struk untuk mencetak."
                    );
                  } catch (err) {
                    if (err?.code === "PORT_CANCELLED") {
                      toast.warning(err.message);
                    } else {
                      toast.error(err?.message || "Gagal mengganti port printer.");
                    }
                  } finally {
                    setChangingPort(false);
                  }
                }}
                className="mt-2 flex w-full items-center justify-center gap-1.5 rounded-xl border border-mediva-border-soft bg-slate-50 py-2 text-xs font-medium text-mediva-muted transition hover:border-mediva-border hover:bg-mediva-page hover:text-mediva-primary disabled:cursor-not-allowed disabled:opacity-60"
              >
                <ArrowPathIcon
                  className={`h-3.5 w-3.5 ${changingPort ? "animate-spin" : ""}`}
                  aria-hidden="true"
                />
                <span>{changingPort ? "Menghubungkan Port..." : "Ganti Port Printer"}</span>
              </button>
            )}

            <button
              type="button"
              onClick={() => setShowReceiptPreview((prev) => !prev)}
              className="mt-2.5 inline-flex items-center justify-center gap-1.5 text-xs font-medium text-mediva-muted transition hover:text-mediva-primary"
            >
              <EyeIcon className="h-3.5 w-3.5" aria-hidden="true" />
              <span>{showReceiptPreview ? "Sembunyikan Pratinjau Struk" : "Lihat Pratinjau Struk"}</span>
            </button>

            {showReceiptPreview && (
              <div className="mt-3 border-t border-mediva-border-soft pt-3">
                <ReceiptThermal transaction={lastTransaction} />
              </div>
            )}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
          </div>
        </ModalPortal>
      )}
    </div>
  );
}
