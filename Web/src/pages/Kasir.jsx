import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  PlusIcon,
  MinusIcon,
  TrashIcon,
  CheckCircleIcon,
  BanknotesIcon,
  QrCodeIcon,
  ShoppingBagIcon,
  BeakerIcon,
  ShieldCheckIcon,
  ReceiptPercentIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { SearchInput } from '../components/SearchInput';
import { SelectInput, TextInput, CheckboxField } from '../components/FormField';
import { Button } from '../components/Button';
import { StatusBadge } from '../components/StatusBadge';
import { Alert } from '../components/Alert';
import { Modal } from '../components/Modal';
import { EmptyState } from '../components/EmptyState';
import { LoadingSpinner } from '../components/LoadingSpinner';
import { getMedicines, createPosTransaction } from '../services/cashierService';
import {
  getCart,
  addToCart,
  updateCartQuantity,
  removeFromCart,
  getCartTotal,
  clearCart,
} from '../services/cartService';
import { formatRupiah, getMedicineStockStatus } from '../utils/format';

// Asset QRIS statis apotek belum tersedia di repository Web/src/assets maupun Web/public.
// Isi path/import gambar QRIS resmi apotek di sini setelah asset disediakan pemilik proyek.
const OFFICIAL_QRIS_ASSET_URL = null;

const QUICK_CASH_AMOUNTS = [20000, 50000, 100000, 200000];

export default function Kasir() {
  const { user } = useAuth();

  const [medicines, setMedicines] = useState([]);
  const [cart, setCart] = useState(() => getCart());
  const [search, setSearch] = useState('');
  const [jenisFilter, setJenisFilter] = useState('');

  const [paymentMethod, setPaymentMethod] = useState('cash');
  const [amountReceived, setAmountReceived] = useState('');
  const [qrisConfirmed, setQrisConfirmed] = useState(false);

  const [loadingMedicines, setLoadingMedicines] = useState(true);
  const [loadingPayment, setLoadingPayment] = useState(false);
  const [error, setError] = useState('');
  const [successReceipt, setSuccessReceipt] = useState(null);

  const loadMedicines = useCallback(async () => {
    setLoadingMedicines(true);
    try {
      const items = await getMedicines({
        search,
        jenis: jenisFilter,
      });
      setMedicines(items);
    } catch (err) {
      setError(
        err?.response?.data?.message ||
          'Katalog obat belum dapat dimuat. Pastikan server backend berjalan.'
      );
    } finally {
      setLoadingMedicines(false);
    }
  }, [search, jenisFilter]);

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
    () => cart.some((item) => String(item.jenis || '').toLowerCase() === 'keras'),
    [cart]
  );

  const received = Number(amountReceived) || 0;
  const change = Math.max(0, received - total);
  const cashPaymentEnough = total > 0 && received >= total;

  const canSubmit =
    !loadingPayment &&
    cart.length > 0 &&
    (paymentMethod === 'cash' ? cashPaymentEnough : qrisConfirmed);

  const refreshCart = () => setCart(getCart());

  const handleSelectMethod = (method) => {
    setPaymentMethod(method);
    setError('');
    if (method === 'cash') {
      setQrisConfirmed(false);
    } else {
      setAmountReceived('');
    }
  };

  const handleAddMedicine = (medicine) => {
    setError('');
    try {
      if (!medicine.id) throw new Error('ID obat tidak ditemukan.');
      if (medicine.stok < 1) throw new Error('Stok obat sedang habis.');
      addToCart(medicine, 1);
      refreshCart();
    } catch (err) {
      setError(err.message || 'Obat gagal ditambahkan ke keranjang.');
    }
  };

  const handleQuantity = (id, qty) => {
    const item = cart.find((row) => String(row.obat_id) === String(id));
    if (!item || qty < 1) return;

    if (qty > Number(item.stok)) {
      setError(`Jumlah melebihi stok tersedia (${item.stok}).`);
      return;
    }

    updateCartQuantity(id, qty);
    refreshCart();
    setError('');
  };

  const handleRemove = (id) => {
    removeFromCart(id);
    refreshCart();
    setError('');
  };

  const handleClearCart = () => {
    clearCart();
    setCart([]);
    setAmountReceived('');
    setQrisConfirmed(false);
    setError('');
  };

  const handlePayment = async (event) => {
    event.preventDefault();
    setError('');

    if (cart.length === 0) {
      setError('Keranjang masih kosong. Pilih obat terlebih dahulu.');
      return;
    }

    const invalidItem = cart.some(
      (item) =>
        !item.obat_id ||
        Number(item.qty) < 1 ||
        Number(item.qty) > Number(item.stok)
    );
    if (invalidItem) {
      setError('Periksa kembali jumlah dan stok obat di keranjang.');
      return;
    }

    if (paymentMethod === 'cash') {
      if (!amountReceived || received <= 0) {
        setError('Masukkan nominal uang tunai yang diterima.');
        return;
      }
      if (received < total) {
        setError('Uang yang diterima belum mencukupi total pembayaran.');
        return;
      }
    } else if (!qrisConfirmed) {
      setError('Konfirmasi terlebih dahulu bahwa dana QRIS telah diterima di akun merchant.');
      return;
    }

    const snapshotItems = cart.map((item) => ({
      nama: item.nama,
      qty: Number(item.qty),
      harga: Number(item.harga),
      subtotal: Number(item.harga) * Number(item.qty),
    }));

    const payload = {
      items: cart.map((item) => ({
        obat_id: Number(item.obat_id),
        qty: Number(item.qty),
      })),
      metode_pembayaran: paymentMethod,
      ...(paymentMethod === 'cash'
        ? { uang_diterima: received }
        : { payment_confirmed: true }),
    };

    try {
      setLoadingPayment(true);
      const result = await createPosTransaction(payload);

      setSuccessReceipt({
        code: result.order_code,
        metode: result.metode_pembayaran,
        total: result.total_harga || total,
        received: paymentMethod === 'cash' ? (result.uang_diterima ?? received) : null,
        change: paymentMethod === 'cash' ? (result.kembalian ?? change) : null,
        items: snapshotItems,
      });

      clearCart();
      setCart([]);
      setAmountReceived('');
      setQrisConfirmed(false);
      await loadMedicines();
    } catch (err) {
      const validationErrors = err?.response?.data?.errors;
      const firstValidationError = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;

      setError(
        firstValidationError ||
          err?.response?.data?.message ||
          'Transaksi POS gagal disimpan. Periksa koneksi dan ketersediaan stok.'
      );
    } finally {
      setLoadingPayment(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Kasir POS"
        subtitle="Penjualan langsung di apotek (Tunai & QRIS Manual)"
        role={user?.role}
      />

      {error && (
        <Alert variant="error" onDismiss={() => setError('')}>
          {error}
        </Alert>
      )}

      <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_390px]">
        {/* KATALOG OBAT */}
        <Panel
          title="Katalog Obat"
          subtitle="Klik produk untuk menambahkan langsung ke keranjang transaksi"
          action={
            <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
              <SearchInput
                value={search}
                onChange={setSearch}
                placeholder="Cari nama obat..."
                className="w-full sm:w-56"
              />
              <SelectInput
                aria-label="Filter jenis obat"
                value={jenisFilter}
                onChange={(e) => setJenisFilter(e.target.value)}
                className="h-10 w-full py-0 sm:w-36"
              >
                <option value="">Semua Jenis</option>
                <option value="biasa">Obat Biasa</option>
                <option value="keras">Obat Keras</option>
              </SelectInput>
            </div>
          }
        >
          {loadingMedicines ? (
            <div className="flex flex-col items-center justify-center gap-3 py-16 text-sm text-mediva-muted">
              <LoadingSpinner size="lg" className="text-mediva-primary" />
              <span>Memuat katalog obat...</span>
            </div>
          ) : medicines.length === 0 ? (
            <EmptyState
              icon={BeakerIcon}
              message="Obat tidak ditemukan."
              description="Coba kata kunci lain atau pastikan obat aktif tersedia di katalog."
            />
          ) : (
            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
              {medicines.map((medicine) => {
                const stockStatus = getMedicineStockStatus(medicine);
                const qtyInCart = cartQtyByObatId.get(String(medicine.id)) || 0;
                const isOutOfStock = medicine.stok < 1;

                return (
                  <button
                    type="button"
                    key={medicine.id}
                    onClick={() => handleAddMedicine(medicine)}
                    disabled={isOutOfStock}
                    className={`group relative flex flex-col justify-between rounded-mediva-md border p-4 text-left transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary disabled:cursor-not-allowed disabled:opacity-55 ${
                      qtyInCart > 0
                        ? 'border-mediva-primary bg-mediva-page/55 shadow-sm'
                        : 'border-mediva-border-soft bg-white hover:border-mediva-border hover:bg-mediva-page/30'
                    }`}
                  >
                    <div className="flex items-start justify-between gap-2">
                      {medicine.foto ? (
                        <img
                          src={medicine.foto}
                          alt={medicine.nama}
                          className="h-10 w-10 rounded-mediva-sm border border-mediva-border-soft object-cover"
                        />
                      ) : (
                        <span className="flex h-10 w-10 items-center justify-center rounded-mediva-sm bg-mediva-chip text-mediva-primary transition-colors group-hover:bg-mediva-primary group-hover:text-white">
                          <PlusIcon className="h-5 w-5" aria-hidden="true" />
                        </span>
                      )}

                      <div className="flex flex-wrap items-center justify-end gap-1.5">
                        {qtyInCart > 0 && (
                          <span className="rounded-mediva-xs bg-mediva-primary px-2 py-0.5 text-[11px] font-bold text-white">
                            {qtyInCart} di keranjang
                          </span>
                        )}
                        {medicine.jenis === 'keras' && (
                          <StatusBadge status="keras" label="Keras" showDot={false} />
                        )}
                      </div>
                    </div>

                    <div className="mt-3 min-w-0">
                      <p className="truncate text-sm font-semibold text-mediva-text">
                        {medicine.nama}
                      </p>
                      <p className="mt-0.5 truncate text-xs text-mediva-muted">
                        {medicine.kategori}
                      </p>
                    </div>

                    <div className="mt-3 flex items-center justify-between gap-2 border-t border-mediva-border-soft/70 pt-2.5">
                      <span className="text-sm font-bold text-mediva-primary">
                        {formatRupiah(medicine.harga)}
                      </span>
                      <span
                        className={`text-xs font-semibold ${
                          stockStatus === 'Habis'
                            ? 'text-mediva-danger-text'
                            : stockStatus === 'Menipis'
                              ? 'text-mediva-warning-text'
                              : 'text-mediva-muted'
                        }`}
                      >
                        Stok: {medicine.stok}
                      </span>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </Panel>

        {/* KERANJANG & PEMBAYARAN SATU HALAMAN */}
        <Panel
          title="Keranjang & Pembayaran"
          subtitle={
            totalItems > 0
              ? `${totalItems} item dipilih untuk transaksi ini`
              : 'Belum ada item dipilih'
          }
          action={
            cart.length > 0 && (
              <Button variant="ghost" size="sm" onClick={handleClearCart}>
                Kosongkan
              </Button>
            )
          }
          className="lg:sticky lg:top-6"
        >
          <form onSubmit={handlePayment} className="space-y-4">
            {hasHardMedicine && (
              <Alert variant="warning" title="Pemeriksaan Resep Fisik">
                Keranjang mengandung obat keras. Pastikan staf telah memeriksa resep
                fisik pelanggan secara langsung (tidak perlu upload resep pada POS).
              </Alert>
            )}

            {/* DAFTAR ITEM KERANJANG */}
            <div className="max-h-[280px] space-y-2.5 overflow-y-auto pr-1">
              {cart.length === 0 ? (
                <EmptyState
                  icon={ShoppingBagIcon}
                  message="Keranjang masih kosong"
                  description="Pilih obat di sebelah kiri untuk memulai transaksi."
                />
              ) : (
                cart.map((item) => (
                  <div
                    key={item.obat_id}
                    className="rounded-mediva-md border border-mediva-border-soft bg-mediva-page/30 p-3"
                  >
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <p className="truncate text-xs font-semibold text-mediva-text sm:text-sm">
                          {item.nama}
                        </p>
                        <p className="mt-0.5 text-[11px] text-mediva-muted">
                          {formatRupiah(item.harga)} / item · Stok: {item.stok}
                        </p>
                      </div>
                      <button
                        type="button"
                        onClick={() => handleRemove(item.obat_id)}
                        aria-label={`Hapus ${item.nama}`}
                        className="rounded-mediva-xs p-1 text-red-600 transition-colors hover:bg-mediva-danger-bg"
                      >
                        <TrashIcon className="h-4 w-4" aria-hidden="true" />
                      </button>
                    </div>

                    <div className="mt-2.5 flex items-center justify-between">
                      <div className="flex items-center gap-1.5">
                        <button
                          type="button"
                          onClick={() => handleQuantity(item.obat_id, item.qty - 1)}
                          disabled={item.qty <= 1}
                          aria-label={`Kurangi jumlah ${item.nama}`}
                          className="flex h-7 w-7 items-center justify-center rounded-mediva-xs border border-mediva-border bg-white text-mediva-primary transition-colors hover:bg-mediva-chip disabled:opacity-40"
                        >
                          <MinusIcon className="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                        <span className="min-w-[28px] text-center text-xs font-bold text-mediva-text">
                          {item.qty}
                        </span>
                        <button
                          type="button"
                          onClick={() => handleQuantity(item.obat_id, item.qty + 1)}
                          disabled={item.qty >= item.stok}
                          aria-label={`Tambah jumlah ${item.nama}`}
                          className="flex h-7 w-7 items-center justify-center rounded-mediva-xs border border-mediva-border bg-white text-mediva-primary transition-colors hover:bg-mediva-chip disabled:opacity-40"
                        >
                          <PlusIcon className="h-3.5 w-3.5" aria-hidden="true" />
                        </button>
                      </div>

                      <span className="text-xs font-bold text-mediva-text sm:text-sm">
                        {formatRupiah(item.harga * item.qty)}
                      </span>
                    </div>
                  </div>
                ))
              )}
            </div>

            {/* RINGKASAN TOTAL */}
            <div className="rounded-mediva-md border border-mediva-border-soft bg-mediva-page/70 p-3.5">
              <div className="flex items-center justify-between text-xs text-mediva-muted">
                <span>Total Item</span>
                <span className="font-semibold text-mediva-text">{totalItems} item</span>
              </div>
              <div className="mt-2 flex items-center justify-between border-t border-mediva-border-soft pt-2">
                <span className="text-sm font-semibold text-mediva-text">Total Pembayaran</span>
                <span className="text-lg font-bold text-mediva-primary">
                  {formatRupiah(total)}
                </span>
              </div>
            </div>

            {/* PILIHAN METODE PEMBAYARAN POS: TUNAI ATAU QRIS MANUAL */}
            <div>
              <p className="mb-2 text-xs font-semibold text-mediva-text">
                Metode Pembayaran POS
              </p>
              <div className="grid grid-cols-2 gap-2.5">
                <button
                  type="button"
                  onClick={() => handleSelectMethod('cash')}
                  className={`flex items-center justify-center gap-2 rounded-mediva-sm border px-3 py-2.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary ${
                    paymentMethod === 'cash'
                      ? 'border-mediva-primary bg-mediva-primary text-white shadow-sm'
                      : 'border-mediva-border-soft bg-white text-mediva-text hover:border-mediva-border hover:bg-mediva-page/50'
                  }`}
                >
                  <BanknotesIcon className="h-4 w-4 shrink-0" aria-hidden="true" />
                  <span>Tunai</span>
                </button>
                <button
                  type="button"
                  onClick={() => handleSelectMethod('qris')}
                  className={`flex items-center justify-center gap-2 rounded-mediva-sm border px-3 py-2.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary ${
                    paymentMethod === 'qris'
                      ? 'border-mediva-primary bg-mediva-primary text-white shadow-sm'
                      : 'border-mediva-border-soft bg-white text-mediva-text hover:border-mediva-border hover:bg-mediva-page/50'
                  }`}
                >
                  <QrCodeIcon className="h-4 w-4 shrink-0" aria-hidden="true" />
                  <span>QRIS Manual</span>
                </button>
              </div>
            </div>

            {/* FORM PEMBAYARAN TUNAI */}
            {paymentMethod === 'cash' ? (
              <div className="space-y-3 rounded-mediva-md border border-mediva-border-soft bg-white p-3.5">
                <div>
                  <label
                    htmlFor="cashReceived"
                    className="mb-1.5 block text-xs font-semibold text-mediva-text"
                  >
                    Uang Diterima (Rp)
                  </label>
                  <TextInput
                    id="cashReceived"
                    type="number"
                    min="0"
                    step="1"
                    value={amountReceived}
                    onChange={(event) => setAmountReceived(event.target.value)}
                    placeholder="Masukkan nominal uang tunai"
                  />
                </div>

                {total > 0 && (
                  <div className="flex flex-wrap gap-1.5">
                    <button
                      type="button"
                      onClick={() => setAmountReceived(String(total))}
                      className="rounded-mediva-xs border border-mediva-primary bg-mediva-chip px-2.5 py-1 text-[11px] font-semibold text-mediva-primary transition-colors hover:bg-mediva-primary hover:text-white"
                    >
                      Uang Pas
                    </button>
                    {QUICK_CASH_AMOUNTS.map((val) => (
                      <button
                        key={val}
                        type="button"
                        onClick={() => setAmountReceived(String(val))}
                        className="rounded-mediva-xs border border-mediva-border-soft bg-white px-2.5 py-1 text-[11px] font-medium text-mediva-text transition-colors hover:border-mediva-border hover:bg-mediva-page"
                      >
                        {formatRupiah(val)}
                      </button>
                    ))}
                  </div>
                )}

                {amountReceived && received < total && (
                  <p className="text-xs font-medium text-mediva-danger-text">
                    Uang kurang {formatRupiah(total - received)}
                  </p>
                )}

                {amountReceived && cashPaymentEnough && (
                  <div className="flex items-center justify-between rounded-mediva-sm bg-mediva-success-bg/70 px-3 py-2 text-xs font-semibold text-mediva-success-text">
                    <span>Kembalian</span>
                    <span className="text-sm font-bold">{formatRupiah(change)}</span>
                  </div>
                )}
              </div>
            ) : (
              /* ALUR PEMBAYARAN QRIS MANUAL STATIS */
              <div className="space-y-3 rounded-mediva-md border border-mediva-border-soft bg-white p-3.5">
                <div className="flex items-center justify-between rounded-mediva-sm bg-mediva-chip px-3 py-2">
                  <span className="text-xs font-medium text-mediva-muted">
                    Nominal Transfer QRIS
                  </span>
                  <span className="text-sm font-bold text-mediva-primary">
                    {formatRupiah(total)}
                  </span>
                </div>

                {/* Slot Gambar QRIS Statis Apotek */}
                <div className="flex flex-col items-center justify-center rounded-mediva-md border-2 border-dashed border-mediva-border bg-mediva-page/40 p-4 text-center">
                  {OFFICIAL_QRIS_ASSET_URL ? (
                    <img
                      src={OFFICIAL_QRIS_ASSET_URL}
                      alt="QRIS Statis Apotek Mediva"
                      className="max-h-52 w-auto rounded-mediva-sm object-contain"
                    />
                  ) : (
                    <>
                      <div className="mb-2 flex h-12 w-12 items-center justify-center rounded-mediva-md bg-white text-mediva-primary shadow-sm">
                        <QrCodeIcon className="h-7 w-7" aria-hidden="true" />
                      </div>
                      <p className="text-xs font-semibold text-mediva-text">
                        Slot Gambar QRIS Statis Apotek
                      </p>
                      <p className="mt-1 text-[11px] leading-relaxed text-mediva-muted">
                        Asset gambar QRIS resmi apotek belum tersedia di repository.
                        Tunjukkan QRIS fisik apotek kepada pelanggan dan masukkan asset
                        asli setelah tersedia.
                      </p>
                    </>
                  )}
                </div>

                <ol className="list-inside list-decimal space-y-1 text-[11px] leading-relaxed text-mediva-muted">
                  <li>Pelanggan memindai QRIS statis milik apotek.</li>
                  <li>Pelanggan memasukkan nominal tepat sebesar {formatRupiah(total)}.</li>
                  <li>Staf memeriksa dana masuk pada aplikasi merchant QRIS apotek.</li>
                </ol>

                <CheckboxField
                  checked={qrisConfirmed}
                  onChange={(e) => setQrisConfirmed(e.target.checked)}
                  label="Pembayaran QRIS telah diterima"
                  description="Centang hanya setelah staf memverifikasi dana masuk di aplikasi merchant."
                />
              </div>
            )}

            <Button
              type="submit"
              size="lg"
              className="w-full"
              disabled={!canSubmit}
              loading={loadingPayment}
            >
              {paymentMethod === 'cash' ? (
                <>
                  <BanknotesIcon className="h-5 w-5" aria-hidden="true" />
                  <span>Bayar Tunai Sekarang</span>
                </>
              ) : (
                <>
                  <ShieldCheckIcon className="h-5 w-5" aria-hidden="true" />
                  <span>Konfirmasi Pembayaran QRIS</span>
                </>
              )}
            </Button>
          </form>
        </Panel>
      </div>

      {/* MODAL RINGKASAN TRANSAKSI BERHASIL */}
      <Modal
        isOpen={Boolean(successReceipt)}
        onClose={() => setSuccessReceipt(null)}
        size="md"
        hideCloseButton
      >
        {successReceipt && (
          <div className="text-center">
            <div className="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-mediva-success-bg text-mediva-success-text">
              <CheckCircleIcon className="h-8 w-8" aria-hidden="true" />
            </div>

            <h3 className="text-lg font-bold text-mediva-text">Transaksi Berhasil!</h3>
            <p className="mt-1 text-xs text-mediva-muted">
              Stok obat telah dikurangi secara atomik (FEFO) dan transaksi tercatat di riwayat POS.
            </p>

            <div className="my-5 space-y-3 rounded-mediva-md border border-mediva-border-soft bg-mediva-page/60 p-4 text-left text-xs sm:text-sm">
              <div className="flex items-center justify-between gap-2 border-b border-mediva-border-soft pb-2.5">
                <span className="flex items-center gap-1.5 font-semibold text-mediva-text">
                  <ReceiptPercentIcon className="h-4 w-4 text-mediva-primary" aria-hidden="true" />
                  Ringkasan Struk
                </span>
                <span className="font-mono text-xs font-bold text-mediva-primary">
                  {successReceipt.code}
                </span>
              </div>

              <div className="flex justify-between">
                <span className="text-mediva-muted">Metode Pembayaran</span>
                <strong className="text-mediva-text">
                  {successReceipt.metode === 'qris' ? 'QRIS Manual' : 'Tunai'}
                </strong>
              </div>

              {successReceipt.items.length > 0 && (
                <div className="space-y-1.5 border-y border-mediva-border-soft py-2.5 text-xs">
                  {successReceipt.items.map((item, idx) => (
                    <div key={idx} className="flex justify-between gap-3">
                      <span className="truncate text-mediva-text">
                        {item.qty}× {item.nama}
                      </span>
                      <span className="shrink-0 font-medium text-mediva-text">
                        {formatRupiah(item.subtotal)}
                      </span>
                    </div>
                  ))}
                </div>
              )}

              <div className="flex justify-between">
                <span className="text-mediva-muted">Total Pembayaran</span>
                <strong className="text-mediva-primary">
                  {formatRupiah(successReceipt.total)}
                </strong>
              </div>

              {successReceipt.metode === 'cash' && (
                <>
                  <div className="flex justify-between">
                    <span className="text-mediva-muted">Uang Diterima</span>
                    <strong className="text-mediva-text">
                      {formatRupiah(successReceipt.received)}
                    </strong>
                  </div>
                  <div className="flex justify-between border-t border-mediva-border-soft pt-2.5">
                    <span className="font-semibold text-mediva-text">Kembalian</span>
                    <strong className="text-base text-mediva-success-text">
                      {formatRupiah(successReceipt.change)}
                    </strong>
                  </div>
                </>
              )}
            </div>

            <Button
              size="lg"
              className="w-full"
              onClick={() => setSuccessReceipt(null)}
            >
              Transaksi Berikutnya
            </Button>
          </div>
        )}
      </Modal>
    </div>
  );
}
