import medivaLogo from "../assets/logo.png";

export const formatReceiptRupiah = (value) => {
  const rounded = Math.round(Number(value) || 0);
  return `Rp ${rounded.toLocaleString("id-ID")}`;
};

export const formatReceiptDateTime = (value) => {
  const date = value ? new Date(value) : new Date();
  if (Number.isNaN(date.getTime())) {
    return "-";
  }

  const day = String(date.getDate()).padStart(2, "0");
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const year = date.getFullYear();
  const hours = String(date.getHours()).padStart(2, "0");
  const minutes = String(date.getMinutes()).padStart(2, "0");
  return `${day}/${month}/${year} ${hours}:${minutes}`;
};

export const formatReceiptMethod = (metode) => {
  const normalized = String(metode || "").toLowerCase().trim();
  if (normalized === "qris") return "QRIS";
  if (normalized === "midtrans") return "Midtrans";
  if (!normalized || normalized === "cash" || normalized === "tunai") return "Tunai";
  return String(metode).charAt(0).toUpperCase() + String(metode).slice(1);
};

const escapeHtml = (value) =>
  String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");

const resolveAbsoluteAssetUrl = (assetPath) => {
  try {
    return new URL(assetPath, window.location.href).href;
  } catch {
    return assetPath;
  }
};

export const buildThermalReceiptHtml = (transaction) => {
  const logoUrl = resolveAbsoluteAssetUrl(medivaLogo);
  const items = Array.isArray(transaction?.items) ? transaction.items : [];
  const metodeLabel = formatReceiptMethod(
    transaction?.metodePembayaran ?? transaction?.metode
  );
  const isCash = metodeLabel.toLowerCase() === "tunai";
  const orderCode = transaction?.orderCode ?? transaction?.code ?? "-";
  const waktu = formatReceiptDateTime(transaction?.tanggal ?? transaction?.createdAt);
  const isMobile = String(transaction?.orderSource ?? "").toLowerCase() === "mobile";
  const kasir = transaction?.kasir ?? transaction?.cashierName ?? "Kasir";
  const pembeli = transaction?.pembeli ?? "-";
  const uangDiterima = transaction?.uangDiterima ?? transaction?.received;
  const kembalian = transaction?.kembalian ?? transaction?.change;
  const hasCashBreakdown =
    isCash &&
    uangDiterima !== undefined &&
    uangDiterima !== null &&
    uangDiterima !== "";

  const itemsHtml = items
    .map((item) => {
      const qty = Number(item.qty) || 0;
      const harga = Number(item.harga) || 0;
      const subtotal = Number(item.subtotal ?? qty * harga) || 0;

      return `
        <div class="item">
          <div class="item-name">${escapeHtml(item.nama || "Obat")}</div>
          <div class="row item-detail">
            <span>${qty} x ${escapeHtml(formatReceiptRupiah(harga))}</span>
            <span>${escapeHtml(formatReceiptRupiah(subtotal))}</span>
          </div>
        </div>
      `;
    })
    .join("");

  const cashRowsHtml = hasCashBreakdown
    ? `
      <div class="row">
        <span>Bayar</span>
        <span>${escapeHtml(formatReceiptRupiah(uangDiterima))}</span>
      </div>
      <div class="row">
        <span>Kembalian</span>
        <span>${escapeHtml(formatReceiptRupiah(kembalian))}</span>
      </div>
    `
    : "";

  const actorRowHtml = isMobile
    ? `
      <div class="row">
        <span>Sumber</span>
        <span>Aplikasi Mobile</span>
      </div>
      <div class="row">
        <span>Pembeli</span>
        <span>${escapeHtml(pembeli)}</span>
      </div>
    `
    : `
      <div class="row">
        <span>Kasir</span>
        <span>${escapeHtml(kasir)}</span>
      </div>
    `;

  return `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Struk ${escapeHtml(orderCode)}</title>
  <style>
    @page {
      size: 58mm auto;
      margin: 0;
    }

    * {
      box-sizing: border-box;
    }

    html,
    body {
      margin: 0;
      padding: 0;
      width: 58mm;
      background: #ffffff;
      color: #000000;
      font-family: 'Courier New', Courier, monospace;
      font-size: 11px;
      line-height: 1.35;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .receipt {
      width: 46mm;
      margin: 0 auto;
      padding: 2mm 0 10mm 0;
      background: #ffffff;
      color: #000000;
    }

    .header {
      text-align: center;
      margin-bottom: 2mm;
    }

    .logo {
      display: block;
      width: 32mm;
      max-width: 100%;
      height: auto;
      margin: 0 auto 1.5mm auto;
      filter: grayscale(100%) contrast(220%);
      -webkit-filter: grayscale(100%) contrast(220%);
    }

    .store-name {
      font-size: 13px;
      font-weight: 700;
      letter-spacing: 0.4px;
      margin: 0;
    }

    .store-tagline {
      font-size: 10px;
      margin: 0.5mm 0 0 0;
    }

    .divider {
      border: 0;
      border-top: 1px dashed #000000;
      margin: 2mm 0;
    }

    .row {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 2mm;
    }

    .row span:last-child {
      text-align: right;
      white-space: nowrap;
    }

    .meta .row {
      margin-bottom: 0.5mm;
    }

    .item {
      margin-bottom: 1.5mm;
    }

    .item:last-child {
      margin-bottom: 0;
    }

    .item-name {
      font-weight: 700;
      word-break: break-word;
    }

    .item-detail {
      font-size: 11px;
    }

    .summary .row {
      margin-bottom: 0.8mm;
    }

    .summary .total-row {
      font-size: 12px;
      font-weight: 700;
    }

    .footer {
      text-align: center;
      margin-top: 2mm;
      font-size: 10.5px;
    }

    .footer p {
      margin: 0.6mm 0;
    }
  </style>
</head>
<body>
  <div class="receipt">
    <div class="header">
      <img
        id="mediva-receipt-logo"
        class="logo"
        src="${escapeHtml(logoUrl)}"
        alt="Logo Mediva"
      />
      <p class="store-name">APOTEK MEDIVA</p>
      <p class="store-tagline">Smart Medicine Platform</p>
      <p class="store-tagline">Indramayu, Jawa Barat</p>
    </div>

    <hr class="divider" />

    <div class="meta">
      <div class="row">
        <span>No. Struk</span>
        <span>${escapeHtml(orderCode)}</span>
      </div>
      <div class="row">
        <span>Waktu</span>
        <span>${escapeHtml(waktu)}</span>
      </div>
      ${actorRowHtml}
      <div class="row">
        <span>Metode</span>
        <span>${escapeHtml(metodeLabel)}</span>
      </div>
    </div>

    <hr class="divider" />

    <div class="items">
      ${itemsHtml}
    </div>

    <hr class="divider" />

    <div class="summary">
      <div class="row total-row">
        <span>TOTAL</span>
        <span>${escapeHtml(formatReceiptRupiah(transaction?.total))}</span>
      </div>
      ${cashRowsHtml}
    </div>

    <hr class="divider" />

    <div class="footer">
      <p>Terima kasih atas kunjungan</p>
      <p>Semoga lekas sembuh!</p>
    </div>
  </div>
</body>
</html>`;
};

const waitForImageLoad = (img, timeoutMs = 1500) =>
  new Promise((resolve) => {
    if (!img) {
      resolve();
      return;
    }

    let settled = false;
    const finish = () => {
      if (settled) return;
      settled = true;
      clearTimeout(timer);
      resolve();
    };

    const timer = setTimeout(finish, timeoutMs);

    if (img.complete && img.naturalWidth > 0) {
      if (typeof img.decode === "function") {
        img.decode().then(finish).catch(finish);
      } else {
        finish();
      }
      return;
    }

    img.addEventListener(
      "load",
      () => {
        if (typeof img.decode === "function") {
          img.decode().then(finish).catch(finish);
        } else {
          finish();
        }
      },
      { once: true }
    );

    img.addEventListener("error", finish, { once: true });
  });

/**
 * Mencetak struk thermal 58mm melalui hidden iframe terisolasi agar
 * Sidebar, Header, dan Modal Web tidak ikut tercetak.
 */
export const printThermalReceipt = async (transaction) => {
  if (!transaction || typeof document === "undefined") {
    return;
  }

  const iframe = document.createElement("iframe");
  iframe.setAttribute("aria-hidden", "true");
  iframe.style.position = "fixed";
  iframe.style.right = "0";
  iframe.style.bottom = "0";
  iframe.style.width = "0";
  iframe.style.height = "0";
  iframe.style.border = "0";
  iframe.style.opacity = "0";
  iframe.style.pointerEvents = "none";

  document.body.appendChild(iframe);

  let cleanedUp = false;
  const cleanup = () => {
    if (cleanedUp) return;
    cleanedUp = true;
    clearTimeout(fallbackCleanupTimer);
    if (iframe.parentNode) {
      iframe.parentNode.removeChild(iframe);
    }
  };

  // Fallback pembersihan iframe jika browser tidak memicu onafterprint
  const fallbackCleanupTimer = setTimeout(cleanup, 60000);

  try {
    const iframeWindow = iframe.contentWindow;
    const iframeDoc = iframeWindow?.document;

    if (!iframeWindow || !iframeDoc) {
      cleanup();
      throw new Error("Dokumen cetak tidak dapat diinisialisasi.");
    }

    iframeDoc.open();
    iframeDoc.write(buildThermalReceiptHtml(transaction));
    iframeDoc.close();

    const logoImg = iframeDoc.getElementById("mediva-receipt-logo");
    await waitForImageLoad(logoImg, 1500);

    iframeWindow.onafterprint = () => {
      setTimeout(cleanup, 300);
    };

    iframeWindow.focus();
    iframeWindow.print();
  } catch (err) {
    cleanup();
    throw err;
  }
};

export const printThermalReceiptHtml = printThermalReceipt;
