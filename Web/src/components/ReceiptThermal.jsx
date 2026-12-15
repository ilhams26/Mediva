import medivaLogo from "../assets/logo.png";
import {
  formatReceiptDateTime,
  formatReceiptMethod,
  formatReceiptRupiah,
} from "../utils/printReceipt";

export function ReceiptThermal({ transaction }) {
  if (!transaction) return null;

  const items = Array.isArray(transaction.items) ? transaction.items : [];
  const metodeLabel = formatReceiptMethod(
    transaction.metodePembayaran ?? transaction.metode
  );
  const isCash = metodeLabel.toLowerCase() !== "qris";
  const orderCode = transaction.orderCode ?? transaction.code ?? "-";
  const waktu = formatReceiptDateTime(transaction.tanggal ?? transaction.createdAt);
  const kasir = transaction.kasir ?? transaction.cashierName ?? "Kasir";
  const uangDiterima = transaction.uangDiterima ?? transaction.received ?? 0;
  const kembalian = transaction.kembalian ?? transaction.change ?? 0;

  return (
    <div
      className="mx-auto w-[46mm] max-w-full rounded-lg border border-dashed border-slate-300 bg-white px-2.5 py-3 text-left text-[#000000] shadow-inner"
      style={{
        fontFamily: "'Courier New', Courier, monospace",
        fontSize: "11px",
        lineHeight: 1.35,
      }}
    >
      {/* Header */}
      <div className="mb-2 text-center">
        <img
          src={medivaLogo}
          alt="Logo Mediva"
          className="mx-auto mb-1.5 block h-auto w-[32mm] max-w-full"
          style={{ filter: "grayscale(100%) contrast(220%)" }}
        />
        <p className="text-[13px] font-bold tracking-wide">APOTEK MEDIVA</p>
        <p className="text-[10px]">Smart Medicine Platform</p>
        <p className="text-[10px]">Indramayu, Jawa Barat</p>
      </div>

      <hr className="my-2 border-0 border-t border-dashed border-black" />

      {/* Info Transaksi */}
      <div className="space-y-0.5">
        <div className="flex justify-between gap-2">
          <span>No</span>
          <span className="text-right font-semibold">{orderCode}</span>
        </div>
        <div className="flex justify-between gap-2">
          <span>Tgl</span>
          <span className="text-right">{waktu}</span>
        </div>
        <div className="flex justify-between gap-2">
          <span>Kasir</span>
          <span className="text-right">{kasir}</span>
        </div>
        <div className="flex justify-between gap-2">
          <span>Bayar</span>
          <span className="text-right">{metodeLabel}</span>
        </div>
      </div>

      <hr className="my-2 border-0 border-t border-dashed border-black" />

      {/* Daftar Item */}
      <div className="space-y-1.5">
        {items.map((item, idx) => {
          const qty = Number(item.qty) || 0;
          const harga = Number(item.harga) || 0;
          const subtotal = Number(item.subtotal ?? qty * harga) || 0;

          return (
            <div key={`${item.nama}-${idx}`}>
              <div className="break-words font-bold">{item.nama || "Obat"}</div>
              <div className="flex justify-between gap-2">
                <span>
                  {qty} x {formatReceiptRupiah(harga)}
                </span>
                <span className="whitespace-nowrap text-right">
                  {formatReceiptRupiah(subtotal)}
                </span>
              </div>
            </div>
          );
        })}
      </div>

      <hr className="my-2 border-0 border-t border-dashed border-black" />

      {/* Ringkasan Bayar */}
      <div className="space-y-0.5">
        <div className="flex justify-between gap-2 text-[12px] font-bold">
          <span>TOTAL</span>
          <span className="whitespace-nowrap text-right">
            {formatReceiptRupiah(transaction.total)}
          </span>
        </div>
        {isCash && (
          <>
            <div className="flex justify-between gap-2">
              <span>Tunai</span>
              <span className="whitespace-nowrap text-right">
                {formatReceiptRupiah(uangDiterima)}
              </span>
            </div>
            <div className="flex justify-between gap-2 font-bold">
              <span>Kembalian</span>
              <span className="whitespace-nowrap text-right">
                {formatReceiptRupiah(kembalian)}
              </span>
            </div>
          </>
        )}
      </div>

      <hr className="my-2 border-0 border-t border-dashed border-black" />

      {/* Footer */}
      <div className="mt-2 text-center text-[10.5px]">
        <p>Terima kasih atas kunjungan</p>
        <p>Semoga lekas sembuh!</p>
      </div>
    </div>
  );
}
