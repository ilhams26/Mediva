import ExcelJS from "exceljs";
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import { MEDIVA_LOGO_BASE64 } from "../assets/logoBase64";

const formatIndoDateTime = (date = new Date()) => {
  const d = new Date(date);
  const months = [
    "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
    "Jul", "Agu", "Sep", "Okt", "Nov", "Des",
  ];
  const day = d.getDate();
  const month = months[d.getMonth()];
  const year = d.getFullYear();
  const hours = String(d.getHours()).padStart(2, "0");
  const minutes = String(d.getMinutes()).padStart(2, "0");

  return `${day} ${month} ${year} ${hours}:${minutes}`;
};

const formatIndoDateOnly = (date = new Date()) => {
  const d = new Date(date);
  const months = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
  ];
  return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
};

const formatRupiah = (val) => `Rp ${Math.round(Number(val) || 0).toLocaleString("id-ID")}`;

const computeUniqueTotalStokReal = (rows = []) => {
  const uniqueObatMap = new Map();
  rows.forEach((row) => {
    const key = row.obat_id ?? row.nama_obat ?? row.obat_nama;
    if (!uniqueObatMap.has(key)) {
      uniqueObatMap.set(key, Number(row.stok_real ?? row.stok_akhir ?? 0));
    }
  });
  return Array.from(uniqueObatMap.values()).reduce((acc, val) => acc + val, 0);
};

/**
 * Export Laporan ke Excel (.xlsx) menggunakan ExcelJS
 */
export const exportInventoryToExcel = async ({
  data = [],
  roleName = "Staf",
  fileName = "Laporan.xlsx",
  periodLabel = "Semua Periode",
}) => {
  if (!data || data.length === 0) {
    return false;
  }

  const isAdmin = roleName.toLowerCase() === "admin";
  const workbook = new ExcelJS.Workbook();
  workbook.creator = "Mediva";
  workbook.created = new Date();

  const worksheet = workbook.addWorksheet("Laporan", {
    views: [{ showGridLines: true }],
  });

  try {
    const base64Data = MEDIVA_LOGO_BASE64.replace(/^data:image\/\w+;base64,/, "");
    const imageId = workbook.addImage({
      base64: base64Data,
      extension: "png",
    });

    worksheet.addImage(imageId, {
      tl: { col: 0.1, row: 0.1 },
      ext: { width: 135, height: 58 },
    });
  } catch (err) {
    console.error("Gagal menambahkan logo ke Excel:", err);
  }

  worksheet.getRow(1).height = 28;
  worksheet.getRow(2).height = 24;

  worksheet.mergeCells("C1:G1");
  const titleCell = worksheet.getCell("C1");
  titleCell.value = isAdmin ? "LAPORAN PENJUALAN OBAT" : "LAPORAN PERGERAKAN STOK";
  titleCell.font = { name: "Arial", size: 14, bold: true, color: { argb: "FF0F172A" } };
  titleCell.alignment = { horizontal: "left", vertical: "middle" };

  const metaStyle = { name: "Arial", size: 10, color: { argb: "FF334155" } };
  worksheet.getRow(3).height = 20;
  worksheet.getCell("A3").value = `Tanggal Cetak : ${formatIndoDateTime()}`;
  worksheet.getCell("A3").font = metaStyle;

  worksheet.getRow(4).height = 20;
  worksheet.getCell("A4").value = `Dicetak Oleh  : ${roleName}`;
  worksheet.getCell("A4").font = metaStyle;

  worksheet.getRow(5).height = 20;
  worksheet.getCell("A5").value = `Periode       : ${periodLabel}`;
  worksheet.getCell("A5").font = metaStyle;

  worksheet.getRow(6).height = 12;

  worksheet.getRow(7).height = 26;
  const headerColKeys = isAdmin
    ? ["No", "Tanggal", "Kode Pesanan", "Nama Obat", "Jumlah", "Pemasukan (Rp)", "Stok Real"]
    : ["No", "Tanggal", "Nama Obat", "Batch", "Stok Masuk", "Stok Keluar", "Stok Real"];

  const thinBorder = {
    top: { style: "thin", color: { argb: "FFD1D5DB" } },
    bottom: { style: "thin", color: { argb: "FFD1D5DB" } },
    left: { style: "thin", color: { argb: "FFD1D5DB" } },
    right: { style: "thin", color: { argb: "FFD1D5DB" } },
  };

  headerColKeys.forEach((label, idx) => {
    const cell = worksheet.getRow(7).getCell(idx + 1);
    cell.value = label;
    cell.font = { name: "Arial", size: 10, bold: true, color: { argb: "FFFFFFFF" } };
    cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF1976D2" } };
    cell.alignment = { horizontal: "center", vertical: "middle" };
    cell.border = thinBorder;
  });

  const startRow = 8;
  let totalPemasukanRp = 0;
  let totalQtyTerjual = 0;
  let totalStokMasuk = 0;
  let totalStokKeluar = 0;

  data.forEach((item, idx) => {
    const row = worksheet.getRow(startRow + idx);
    row.height = 22;

    if (isAdmin) {
      const qtyNum = Number(item.jumlah || 0);
      const pemasukanNum = Number(item.pemasukan || 0);
      totalQtyTerjual += qtyNum;
      totalPemasukanRp += pemasukanNum;

      row.getCell(1).value = idx + 1;
      row.getCell(1).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(2).value = item.tanggal || "-";
      row.getCell(2).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(3).value = item.kode_order || "-";
      row.getCell(3).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(4).value = item.nama_obat || "-";
      row.getCell(4).alignment = { horizontal: "left", vertical: "middle" };

      row.getCell(5).value = qtyNum;
      row.getCell(5).numFmt = "#,##0";
      row.getCell(5).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(6).value = pemasukanNum;
      row.getCell(6).numFmt = '"Rp "#,##0';
      row.getCell(6).font = { name: "Arial", size: 10, bold: true, color: { argb: "FF16A34A" } };
      row.getCell(6).alignment = { horizontal: "right", vertical: "middle" };

      row.getCell(7).value = Number(item.stok_real || 0);
      row.getCell(7).numFmt = "#,##0";
      row.getCell(7).alignment = { horizontal: "center", vertical: "middle" };
      row.getCell(7).font = { name: "Arial", size: 10, bold: true };
    } else {
      const masuk = Number(item.pemasukan || 0);
      const keluar = Number(item.pengeluaran || 0);
      const stokReal = Number(item.stok_real ?? item.stok_akhir ?? 0);
      totalStokMasuk += masuk;
      totalStokKeluar += keluar;

      row.getCell(1).value = idx + 1;
      row.getCell(1).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(2).value = item.tanggal || "-";
      row.getCell(2).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(3).value = item.nama_obat || item.obat_nama || "-";
      row.getCell(3).alignment = { horizontal: "left", vertical: "middle" };

      row.getCell(4).value = item.batch_number || "-";
      row.getCell(4).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(5).value = masuk;
      row.getCell(5).numFmt = "#,##0";
      row.getCell(5).font = { name: "Arial", size: 10, bold: masuk > 0, color: { argb: masuk > 0 ? "FF16A34A" : "FF64748B" } };
      row.getCell(5).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(6).value = keluar;
      row.getCell(6).numFmt = "#,##0";
      row.getCell(6).font = { name: "Arial", size: 10, bold: keluar > 0, color: { argb: keluar > 0 ? "FFDC2626" : "FF64748B" } };
      row.getCell(6).alignment = { horizontal: "center", vertical: "middle" };

      row.getCell(7).value = stokReal;
      row.getCell(7).numFmt = "#,##0";
      row.getCell(7).alignment = { horizontal: "center", vertical: "middle" };
      row.getCell(7).font = { name: "Arial", size: 10, bold: true };
    }

<<<<<<< HEAD
    for (let c = 1; c <= 7; c++) {
      row.getCell(c).border = thinBorder;
=======
    const isEvenStripe = idx % 2 === 1;
    const stripeFill = isEvenStripe
      ? { type: "pattern", pattern: "solid", fgColor: { argb: "FFF3F8FF" } }
      : { type: "pattern", pattern: "solid", fgColor: { argb: "FFFFFFFF" } };

    for (let c = 1; c <= 7; c++) {
      row.getCell(c).border = thinBorder;
      row.getCell(c).fill = stripeFill;
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
      if (!row.getCell(c).font) {
        row.getCell(c).font = { name: "Arial", size: 10 };
      }
    }
  });

  const totalRowIndex = startRow + data.length;
  const totalRow = worksheet.getRow(totalRowIndex);
  totalRow.height = 24;
  const totalFill = { type: "pattern", pattern: "solid", fgColor: { argb: "FFDBEAFE" } };
  const totalStokReal = computeUniqueTotalStokReal(data);

  if (isAdmin) {
    worksheet.mergeCells(`A${totalRowIndex}:D${totalRowIndex}`);
    const totLabel = worksheet.getCell(`A${totalRowIndex}`);
    totLabel.value = "TOTAL PENJUALAN";
    totLabel.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF0F172A" } };
    totLabel.alignment = { horizontal: "center", vertical: "middle" };

    const totQty = worksheet.getCell(`E${totalRowIndex}`);
    totQty.value = totalQtyTerjual;
    totQty.numFmt = "#,##0";
    totQty.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF0F172A" } };
    totQty.alignment = { horizontal: "center", vertical: "middle" };

    const totVal = worksheet.getCell(`F${totalRowIndex}`);
    totVal.value = totalPemasukanRp;
    totVal.numFmt = '"Rp "#,##0';
    totVal.font = { name: "Arial", size: 11, bold: true, color: { argb: "FF16A34A" } };
    totVal.alignment = { horizontal: "right", vertical: "middle" };

    const totLast = worksheet.getCell(`G${totalRowIndex}`);
    totLast.value = totalStokReal;
    totLast.numFmt = "#,##0";
    totLast.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF0F172A" } };
    totLast.alignment = { horizontal: "center", vertical: "middle" };
  } else {
    worksheet.mergeCells(`A${totalRowIndex}:D${totalRowIndex}`);
    const totLabel = worksheet.getCell(`A${totalRowIndex}`);
    totLabel.value = "TOTAL PERGERAKAN";
    totLabel.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF0F172A" } };
    totLabel.alignment = { horizontal: "center", vertical: "middle" };

    const totIn = worksheet.getCell(`E${totalRowIndex}`);
    totIn.value = totalStokMasuk;
    totIn.numFmt = "#,##0";
    totIn.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF16A34A" } };
    totIn.alignment = { horizontal: "center", vertical: "middle" };

    const totOut = worksheet.getCell(`F${totalRowIndex}`);
    totOut.value = totalStokKeluar;
    totOut.numFmt = "#,##0";
    totOut.font = { name: "Arial", size: 10, bold: true, color: { argb: "FFDC2626" } };
    totOut.alignment = { horizontal: "center", vertical: "middle" };

    const totLast = worksheet.getCell(`G${totalRowIndex}`);
    totLast.value = totalStokReal;
    totLast.numFmt = "#,##0";
    totLast.font = { name: "Arial", size: 10, bold: true, color: { argb: "FF0F172A" } };
    totLast.alignment = { horizontal: "center", vertical: "middle" };
  }

  for (let c = 1; c <= 7; c++) {
    totalRow.getCell(c).fill = totalFill;
    totalRow.getCell(c).border = thinBorder;
  }

  worksheet.columns = isAdmin
    ? [
        { key: "no", width: 6 },
        { key: "tanggal", width: 18 },
        { key: "kode", width: 20 },
        { key: "nama_obat", width: 32 },
        { key: "jumlah", width: 12 },
        { key: "pemasukan", width: 20 },
        { key: "stok_real", width: 13 },
      ]
    : [
        { key: "no", width: 6 },
        { key: "tanggal", width: 18 },
        { key: "nama_obat", width: 32 },
        { key: "batch", width: 18 },
        { key: "masuk", width: 14 },
        { key: "keluar", width: 14 },
        { key: "stok_real", width: 13 },
      ];

  const buffer = await workbook.xlsx.writeBuffer();
  const blob = new Blob([buffer], {
    type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
  });
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = fileName.endsWith(".xlsx") ? fileName : `${fileName}.xlsx`;
  document.body.appendChild(anchor);
  anchor.click();
  document.body.removeChild(anchor);
  URL.revokeObjectURL(url);
  return true;
};

/**
 * Cetak Laporan ke PDF
 */
export const exportInventoryToPdf = ({
  data = [],
  roleName = "Staf",
  fileName = "Laporan.pdf",
  periodLabel = "Semua Periode",
}) => {
  if (!data || data.length === 0) {
    return false;
  }

  const isAdmin = roleName.toLowerCase() === "admin";
  const doc = new jsPDF("p", "mm", "a4");

  try {
    const logoWidth = 36;
    const logoHeight = 15.8;
    const logoX = (210 - logoWidth) / 2;
    doc.addImage(MEDIVA_LOGO_BASE64, "PNG", logoX, 8, logoWidth, logoHeight);
  } catch (err) {
    console.error("Gagal memuat logo ke PDF:", err);
  }

  doc.setFont("helvetica", "bold");
  doc.setFontSize(11);
  doc.setTextColor(30, 41, 59);
  doc.text(
    isAdmin ? "Laporan Penjualan Obat" : "Laporan Pergerakan Stok Obat",
    105,
    29,
    { align: "center" }
  );

  doc.setFont("helvetica", "normal");
  doc.setFontSize(8.5);
  doc.setTextColor(100, 116, 139);
  doc.text("Sistem Manajemen Apotek Mediva", 105, 33.5, { align: "center" });

  doc.setDrawColor(25, 118, 210);
  doc.setLineWidth(0.7);
  doc.line(14, 37, 196, 37);

  const totalPemasukanRp = data.reduce((acc, row) => acc + (Number(row.pemasukan) || 0), 0);
  const totalQtyTerjual = data.reduce((acc, row) => acc + (Number(row.jumlah) || 0), 0);
  const totalTransaksi = new Set(data.map((d) => d.order_id || d.kode_order)).size;
  const totalItemObat = new Set(data.map((d) => d.obat_id || d.nama_obat)).size;
  const totalIn = data.reduce((acc, row) => acc + (Number(row.pemasukan) || 0), 0);
  const totalOut = data.reduce((acc, row) => acc + (Number(row.pengeluaran) || 0), 0);
  const totalStokReal = computeUniqueTotalStokReal(data);

  doc.setFontSize(8.5);
  doc.setTextColor(15, 23, 42);

  const yStart = 44;
  const lineSpacing = 5;

  doc.setFont("helvetica", "bold");
  doc.text("Tanggal Cetak", 14, yStart);
  doc.text("Dicetak Oleh", 14, yStart + lineSpacing);
  doc.text("Periode", 14, yStart + lineSpacing * 2);

  doc.setFont("helvetica", "normal");
  doc.text(`:  ${formatIndoDateTime()}`, 40, yStart);
  doc.text(`:  ${roleName}`, 40, yStart + lineSpacing);
  doc.text(`:  ${periodLabel}`, 40, yStart + lineSpacing * 2);

  const xRight = 118;
  doc.setFont("helvetica", "bold");
  doc.text(isAdmin ? "Total Transaksi" : "Jumlah Obat", xRight, yStart);
  doc.text(isAdmin ? "Total Item Terjual" : "Total Stok Masuk", xRight, yStart + lineSpacing);
  doc.text(isAdmin ? "Total Pemasukan" : "Total Stok Keluar", xRight, yStart + lineSpacing * 2);

  doc.setFont("helvetica", "normal");
  if (isAdmin) {
    doc.text(`:  ${totalTransaksi} transaksi`, xRight + 34, yStart);
    doc.text(`:  ${totalQtyTerjual.toLocaleString("id-ID")} unit`, xRight + 34, yStart + lineSpacing);
    doc.text(`:  ${formatRupiah(totalPemasukanRp)}`, xRight + 34, yStart + lineSpacing * 2);
  } else {
    doc.text(`:  ${totalItemObat} obat`, xRight + 34, yStart);
    doc.text(`:  +${totalIn.toLocaleString("id-ID")} unit`, xRight + 34, yStart + lineSpacing);
    doc.text(`:  -${totalOut.toLocaleString("id-ID")} unit`, xRight + 34, yStart + lineSpacing * 2);
  }

  const headers = isAdmin
    ? ["No", "Tanggal", "Kode Pesanan", "Nama Obat", "Qty", "Pemasukan", "Stok Real"]
    : ["No", "Tanggal", "Nama Obat", "Batch", "Masuk", "Keluar", "Stok Real"];

  const rows = isAdmin
    ? data.map((row, idx) => [
        idx + 1,
        row.tanggal || "-",
        row.kode_order || "-",
        row.nama_obat || "-",
        Number(row.jumlah || 0).toLocaleString("id-ID"),
        formatRupiah(row.pemasukan),
        Number(row.stok_real || 0).toLocaleString("id-ID"),
      ])
    : data.map((row, idx) => [
        idx + 1,
        row.tanggal || "-",
        row.nama_obat || row.obat_nama || "-",
        row.batch_number || "-",
        Number(row.pemasukan || 0).toLocaleString("id-ID"),
        Number(row.pengeluaran || 0).toLocaleString("id-ID"),
        Number(row.stok_real ?? row.stok_akhir ?? 0).toLocaleString("id-ID"),
      ]);

  const footContent = isAdmin
    ? [
        [
          {
            content: "TOTAL PENJUALAN",
            colSpan: 4,
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [30, 41, 59],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: totalQtyTerjual.toLocaleString("id-ID"),
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [30, 41, 59],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: formatRupiah(totalPemasukanRp),
            styles: {
              halign: "right",
              fontStyle: "bold",
              textColor: [22, 163, 74],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: totalStokReal.toLocaleString("id-ID"),
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [30, 41, 59],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
        ],
      ]
    : [
        [
          {
            content: "TOTAL PERGERAKAN",
            colSpan: 4,
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [30, 41, 59],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: `+${totalIn.toLocaleString("id-ID")}`,
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [22, 163, 74],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: `-${totalOut.toLocaleString("id-ID")}`,
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [220, 38, 38],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
          {
            content: totalStokReal.toLocaleString("id-ID"),
            styles: {
              halign: "center",
              fontStyle: "bold",
              textColor: [30, 41, 59],
              fillColor: [219, 234, 254],
              fontSize: 8.5,
            },
          },
        ],
      ];

  autoTable(doc, {
    startY: 61,
    head: [headers],
    body: rows,
    theme: "plain",
    headStyles: {
      fillColor: [25, 118, 210],
      textColor: [255, 255, 255],
      fontStyle: "bold",
      fontSize: 8,
      halign: "center",
      cellPadding: 2.5,
    },
    bodyStyles: {
      fontSize: 7.8,
      textColor: [30, 41, 59],
      cellPadding: 2.2,
<<<<<<< HEAD
      lineColor: [226, 232, 240],
      lineWidth: { bottom: 0.1 },
    },
=======
      lineColor: [219, 234, 254],
      lineWidth: { bottom: 0.1 },
    },
    alternateRowStyles: {
      fillColor: [243, 248, 255],
    },
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
    columnStyles: isAdmin
      ? {
          0: { halign: "center", cellWidth: 10 },
          1: { halign: "center", cellWidth: 26 },
          2: { halign: "center", cellWidth: 30 },
          3: { halign: "left", cellWidth: 48 },
          4: { halign: "center", cellWidth: 14 },
          5: { halign: "right", cellWidth: 32, textColor: [22, 163, 74], fontStyle: "bold" },
          6: { halign: "center", cellWidth: 22, fontStyle: "bold" },
        }
      : {
          0: { halign: "center", cellWidth: 10 },
          1: { halign: "center", cellWidth: 28 },
          2: { halign: "left", cellWidth: 54 },
          3: { halign: "center", cellWidth: 28 },
          4: { halign: "center", cellWidth: 20, textColor: [22, 163, 74], fontStyle: "bold" },
          5: { halign: "center", cellWidth: 20, textColor: [220, 38, 38], fontStyle: "bold" },
          6: { halign: "center", cellWidth: 22, fontStyle: "bold" },
        },
    foot: footContent,
    margin: { left: 14, right: 14 },
    showFoot: "lastPage",
  });

  let finalY = doc.lastAutoTable.finalY + 16;
  if (finalY + 36 > 285) {
    doc.addPage();
    finalY = 25;
  }

  const signX = 140;
  doc.setFont("helvetica", "normal");
  doc.setFontSize(8.5);
  doc.setTextColor(30, 41, 59);

  doc.text(`Indramayu, ${formatIndoDateOnly()}`, signX + 25, finalY, { align: "center" });
  doc.setFont("helvetica", "bold");
  doc.text("Mengetahui,", signX + 25, finalY + 5, { align: "center" });

  doc.setDrawColor(71, 85, 105);
  doc.setLineWidth(0.3);
  doc.line(signX, finalY + 24, signX + 50, finalY + 24);

  doc.setFont("helvetica", "bold");
  doc.setFontSize(8.5);
  doc.text("Pemilik Apotek Mediva", signX + 25, finalY + 29, { align: "center" });

  doc.save(fileName);
  return true;
};
