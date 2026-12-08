import medivaLogo from "../assets/logo.png";
import {
  formatReceiptDateTime,
  formatReceiptMethod,
  formatReceiptRupiah,
  printThermalReceiptHtml,
} from "./printReceipt";

const CHARS_PER_LINE = 32;
const DIVIDER = "-".repeat(CHARS_PER_LINE);
const MAX_LOGO_WIDTH = 192;
const CHUNK_SIZE = 256;
const CHUNK_DELAY_MS = 20;

const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

const CMD_INIT = [ESC, 0x40]; // ESC @
const CMD_ALIGN_LEFT = [ESC, 0x61, 0x00]; // ESC a 0
const CMD_ALIGN_CENTER = [ESC, 0x61, 0x01]; // ESC a 1
const CMD_BOLD_ON = [ESC, 0x45, 0x01]; // ESC E 1
const CMD_BOLD_OFF = [ESC, 0x45, 0x00]; // ESC E 0

let cachedPort = null;
let cachedLogoBytes = null;

const textEncoder = new TextEncoder();

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const sanitizeAscii = (value) =>
  String(value ?? "")
    .replace(/\u00a0/g, " ")
    .replace(/[^\x20-\x7e]/g, " ")
    .replace(/\s+/g, " ")
    .trim();

const formatRow = (left, right, width = CHARS_PER_LINE) => {
  const cleanLeft = sanitizeAscii(left);
  const cleanRight = sanitizeAscii(right);

  if (cleanLeft.length + 1 + cleanRight.length <= width) {
    const spaces = width - cleanLeft.length - cleanRight.length;
    return `${cleanLeft}${" ".repeat(spaces)}${cleanRight}`;
  }

  const maxLeft = Math.max(0, width - cleanRight.length - 1);
  if (maxLeft === 0) {
    return cleanRight.slice(0, width);
  }

  const truncatedLeft = cleanLeft.slice(0, maxLeft);
  const spaces = Math.max(1, width - truncatedLeft.length - cleanRight.length);
  return `${truncatedLeft}${" ".repeat(spaces)}${cleanRight}`.slice(0, width);
};

const wrapText = (text, width = CHARS_PER_LINE) => {
  const clean = sanitizeAscii(text);
  if (!clean) return ["-"];

  const words = clean.split(" ");
  const lines = [];
  let currentLine = "";

  for (const word of words) {
    if (word.length > width) {
      if (currentLine) {
        lines.push(currentLine);
        currentLine = "";
      }
      for (let i = 0; i < word.length; i += width) {
        lines.push(word.slice(i, i + width));
      }
      continue;
    }

    const candidate = currentLine ? `${currentLine} ${word}` : word;
    if (candidate.length <= width) {
      currentLine = candidate;
    } else {
      if (currentLine) lines.push(currentLine);
      currentLine = word;
    }
  }

  if (currentLine) {
    lines.push(currentLine);
  }

  return lines.length > 0 ? lines : ["-"];
};

const loadImage = (src, timeoutMs = 2000) =>
  new Promise((resolve, reject) => {
    if (typeof Image === "undefined") {
      reject(new Error("Image API tidak tersedia."));
      return;
    }

    const img = new Image();
    img.crossOrigin = "anonymous";

    const timer = setTimeout(() => {
      reject(new Error("Timeout memuat logo Mediva."));
    }, timeoutMs);

    img.onload = () => {
      clearTimeout(timer);
      resolve(img);
    };

    img.onerror = () => {
      clearTimeout(timer);
      reject(new Error("Gagal memuat logo Mediva."));
    };

    img.src = src;
  });

/**
 * Mengubah aset logo Mediva menjadi perintah ESC/POS raster bitmap (`GS v 0`).
 * Lebar maksimal 192px (kelipatan 8, rata tengah pada 384 dots).
 * Jika gagal dimuat, mengembalikan array kosong agar struk teks tetap tercetak.
 */
const encodeLogoToEscPosRaster = async () => {
  if (cachedLogoBytes) {
    return cachedLogoBytes;
  }

  if (typeof document === "undefined") {
    return new Uint8Array(0);
  }

  try {
    const img = await loadImage(medivaLogo, 2000);
    const naturalWidth = img.naturalWidth || img.width || MAX_LOGO_WIDTH;
    const naturalHeight = img.naturalHeight || img.height || 64;

    const targetWidth = Math.max(
      8,
      Math.floor(Math.min(MAX_LOGO_WIDTH, naturalWidth) / 8) * 8
    );
    const targetHeight = Math.max(
      8,
      Math.round((naturalHeight / naturalWidth) * targetWidth)
    );

    const canvas = document.createElement("canvas");
    canvas.width = targetWidth;
    canvas.height = targetHeight;

    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) {
      return new Uint8Array(0);
    }

    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, targetWidth, targetHeight);
    ctx.drawImage(img, 0, 0, targetWidth, targetHeight);

    const { data } = ctx.getImageData(0, 0, targetWidth, targetHeight);
    const bytesPerRow = targetWidth / 8;
    const bitmapData = new Uint8Array(bytesPerRow * targetHeight);

    for (let y = 0; y < targetHeight; y += 1) {
      for (let xByte = 0; xByte < bytesPerRow; xByte += 1) {
        let byteVal = 0;
        for (let bit = 0; bit < 8; bit += 1) {
          const x = xByte * 8 + bit;
          const idx = (y * targetWidth + x) * 4;
          const r = data[idx];
          const g = data[idx + 1];
          const b = data[idx + 2];
          const alpha = data[idx + 3];

          if (alpha >= 128) {
            const luminance = 0.299 * r + 0.587 * g + 0.114 * b;
            if (luminance < 165) {
              byteVal |= 1 << (7 - bit);
            }
          }
        }
        bitmapData[y * bytesPerRow + xByte] = byteVal;
      }
    }

    const xL = bytesPerRow & 0xff;
    const xH = (bytesPerRow >> 8) & 0xff;
    const yL = targetHeight & 0xff;
    const yH = (targetHeight >> 8) & 0xff;

    const header = [GS, 0x76, 0x30, 0x00, xL, xH, yL, yH];
    const rasterCmd = new Uint8Array(header.length + bitmapData.length + 1);
    rasterCmd.set(header, 0);
    rasterCmd.set(bitmapData, header.length);
    rasterCmd[rasterCmd.length - 1] = LF;

    cachedLogoBytes = rasterCmd;
    return rasterCmd;
  } catch {
    return new Uint8Array(0);
  }
};

/**
 * Menyusun byte stream ESC/POS presisi 32 karakter per baris (58 mm, Font A 12x24).
 */
export const buildEscPosReceiptBytes = (transaction, logoBytes = new Uint8Array(0)) => {
  const chunks = [];
  const pushBytes = (arr) => chunks.push(Uint8Array.from(arr));
  const pushTextLine = (line = "") => {
    chunks.push(textEncoder.encode(`${line}\n`));
  };

  const orderCode = transaction?.orderCode ?? transaction?.code ?? "-";
  const waktu = formatReceiptDateTime(transaction?.tanggal ?? transaction?.createdAt);
  const kasir = transaction?.kasir ?? transaction?.cashierName ?? "Kasir";
  const metodeLabel = formatReceiptMethod(
    transaction?.metodePembayaran ?? transaction?.metode
  );
  const isCash = metodeLabel.toLowerCase() === "tunai";
  const items = Array.isArray(transaction?.items) ? transaction.items : [];
  const total = transaction?.total ?? 0;
  const uangDiterima = transaction?.uangDiterima ?? transaction?.received ?? 0;
  const kembalian = transaction?.kembalian ?? transaction?.change ?? 0;

  // Inisialisasi printer
  pushBytes(CMD_INIT);

  // Header (rata tengah)
  pushBytes(CMD_ALIGN_CENTER);
  if (logoBytes && logoBytes.length > 0) {
    chunks.push(logoBytes);
  }
  pushBytes(CMD_BOLD_ON);
  pushTextLine("APOTEK MEDIVA");
  pushBytes(CMD_BOLD_OFF);
  pushTextLine("Smart Medicine Platform");
  pushTextLine("Indramayu, Jawa Barat");
  pushTextLine(DIVIDER);

  // Info transaksi (rata kiri)
  pushBytes(CMD_ALIGN_LEFT);
  pushTextLine(formatRow("No", orderCode));
  pushTextLine(formatRow("Tgl", waktu));
  pushTextLine(formatRow("Kasir", kasir));
  pushTextLine(formatRow("Bayar", metodeLabel));
  pushTextLine(DIVIDER);

  // Daftar item obat
  for (const item of items) {
    const namaLines = wrapText(item?.nama || "Obat", CHARS_PER_LINE);
    pushBytes(CMD_BOLD_ON);
    for (const line of namaLines) {
      pushTextLine(line);
    }
    pushBytes(CMD_BOLD_OFF);

    const qty = Number(item?.qty) || 0;
    const harga = Number(item?.harga) || 0;
    const subtotal = Number(item?.subtotal ?? qty * harga) || 0;
    pushTextLine(
      formatRow(
        `${qty}x ${formatReceiptRupiah(harga)}`,
        formatReceiptRupiah(subtotal)
      )
    );
  }

  pushTextLine(DIVIDER);

  // Ringkasan pembayaran
  pushBytes(CMD_BOLD_ON);
  pushTextLine(formatRow("TOTAL", formatReceiptRupiah(total)));
  pushBytes(CMD_BOLD_OFF);

  if (isCash) {
    pushTextLine(formatRow("Tunai", formatReceiptRupiah(uangDiterima)));
    pushBytes(CMD_BOLD_ON);
    pushTextLine(formatRow("Kembalian", formatReceiptRupiah(kembalian)));
    pushBytes(CMD_BOLD_OFF);
  }

  // Footer (rata tengah + feed 4 baris kosong)
  pushBytes(CMD_ALIGN_CENTER);
  pushTextLine(DIVIDER);
  pushTextLine("Terima kasih atas kunjungan");
  pushTextLine("Semoga lekas sembuh!");
  pushTextLine("\n\n\n");

  const totalLength = chunks.reduce((sum, part) => sum + part.length, 0);
  const result = new Uint8Array(totalLength);
  let offset = 0;
  for (const part of chunks) {
    result.set(part, offset);
    offset += part.length;
  }

  return result;
};

export const isWebSerialSupported = () =>
  typeof navigator !== "undefined" && "serial" in navigator;

const resetCachedPort = async (portOverride = null) => {
  const targetPort = portOverride || cachedPort;
  cachedPort = null;
  if (!targetPort) return;

  try {
    await targetPort.close();
  } catch {
    // Abaikan error penutupan jika port belum sempat terbuka atau sudah terputus
  }
};

export const resetPrinterPort = async () => {
  await resetCachedPort();
};

const getOrConnectPort = async () => {
  if (!cachedPort) {
    try {
      const selectedPort = await navigator.serial.requestPort();
      cachedPort = selectedPort;
      if (typeof selectedPort.addEventListener === "function") {
        selectedPort.addEventListener(
          "disconnect",
          () => {
            if (cachedPort === selectedPort) {
              cachedPort = null;
            }
          },
          { once: true }
        );
      }
    } catch (err) {
      cachedPort = null;
      if (err?.name === "NotFoundError") {
        const cancelErr = new Error("Pemilihan port COM printer dibatalkan.");
        cancelErr.code = "PORT_CANCELLED";
        throw cancelErr;
      }
      throw new Error("Gagal memilih port COM printer Bluetooth.");
    }
  }

  const activePort = cachedPort;
  if (!activePort.writable) {
    try {
      await activePort.open({ baudRate: 9600 });
    } catch (err) {
      await resetCachedPort(activePort);
      throw new Error(
        err?.message?.includes("already open")
          ? "Port COM sedang digunakan aplikasi lain. Tutup aplikasi printer lain lalu klik Cetak Struk untuk memilih port ulang."
          : "Tidak dapat membuka port printer (9600 bps). Pastikan printer Bluetooth menyala lalu klik Cetak Struk untuk memilih port ulang."
      );
    }
  }

  return activePort;
};

/**
 * Reset port yang tersimpan dan buka dialog pemilihan port COM baru.
 */
export const changePrinterPort = async () => {
  if (!isWebSerialSupported()) {
    throw new Error("Browser ini tidak mendukung Web Serial API.");
  }

  await resetCachedPort();
  await getOrConnectPort();
  return { mode: "serial" };
};

/**
 * Mencetak struk thermal 58mm ke printer ESC/POS via Web Serial API (baudRate 9600).
 * Jika browser tidak mendukung Web Serial API, otomatis fallback ke cetak HTML 58mm via hidden iframe.
 */
export const printThermalReceipt = async (transaction) => {
  if (!transaction) {
    throw new Error("Data transaksi struk tidak tersedia.");
  }

  if (!isWebSerialSupported()) {
    await printThermalReceiptHtml(transaction);
    return { mode: "fallback" };
  }

  const logoBytes = await encodeLogoToEscPosRaster();
  const payloadBytes = buildEscPosReceiptBytes(transaction, logoBytes);
  const port = await getOrConnectPort();

  if (!port.writable) {
    await resetCachedPort(port);
    throw new Error("Port printer tidak siap menerima data. Silakan pilih ulang port.");
  }

  let writer = null;
  let writerReleased = false;
  const safeReleaseWriter = () => {
    if (writer && !writerReleased) {
      writerReleased = true;
      try {
        writer.releaseLock();
      } catch {
        // Abaikan jika lock sudah terlepas
      }
    }
  };

  try {
    writer = port.writable.getWriter();
    for (let offset = 0; offset < payloadBytes.length; offset += CHUNK_SIZE) {
      const slice = payloadBytes.subarray(offset, offset + CHUNK_SIZE);
      await writer.write(slice);
      if (offset + CHUNK_SIZE < payloadBytes.length) {
        await sleep(CHUNK_DELAY_MS);
      }
    }
    return { mode: "serial" };
  } catch {
    // Wajib lepas lock stream terlebih dahulu agar port.close() tidak ditolak browser
    safeReleaseWriter();
    await resetCachedPort(port);
    throw new Error(
      "Gagal mengirim struk ke printer. Periksa koneksi Bluetooth/COM port printer lalu klik Cetak Struk untuk memilih port ulang."
    );
  } finally {
    safeReleaseWriter();
  }
};
