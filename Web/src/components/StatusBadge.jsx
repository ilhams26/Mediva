const statusConfig = {
  aman: {
    label: 'AMAN',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  menipis: {
    label: 'MENIPIS',
    classes: 'bg-[#FF9800] text-white shadow-sm',
  },
  habis: {
    label: 'HABIS',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  'mendekati kedaluwarsa': {
    label: 'MENDEKATI KEDALUWARSA',
    classes: 'bg-[#FF9800] text-white shadow-sm',
  },
  kedaluwarsa: {
    label: 'KEDALUWARSA',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  aktif: {
    label: 'AKTIF',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  nonaktif: {
    label: 'NONAKTIF',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  masuk: {
    label: 'MASUK',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  keluar: {
    label: 'KELUAR',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  penyesuaian: {
    label: 'PENYESUAIAN',
    classes: 'bg-[#FF9800] text-white shadow-sm',
  },
  diproses: {
    label: 'DIPROSES',
    classes: 'bg-[#2563EB] text-white shadow-sm',
  },
  siap_diambil: {
    label: 'SIAP DIAMBIL',
    classes: 'bg-[#7C3AED] text-white shadow-sm',
  },
  selesai: {
    label: 'SELESAI',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  dibatalkan: {
    label: 'DIBATALKAN',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  paid: {
    label: 'LUNAS',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  unpaid: {
    label: 'BELUM BAYAR',
    classes: 'bg-[#FF9800] text-white shadow-sm',
  },
  expired: {
    label: 'KEDALUWARSA',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
  menunggu_validasi: {
    label: 'MENUNGGU VALIDASI',
    classes: 'bg-[#FF9800] text-white shadow-sm',
  },
  disetujui: {
    label: 'DISETUJUI',
    classes: 'bg-[#4CAF50] text-white shadow-sm',
  },
  ditolak: {
    label: 'DITOLAK',
    classes: 'bg-[#F44336] text-white shadow-sm',
  },
};

export function StatusBadge({ status, className = '' }) {
  const key = typeof status === 'string' ? status.trim().toLowerCase() : '';
  const config = statusConfig[key];

  if (!config) {
    return (
      <span
        className={`inline-flex items-center justify-center whitespace-nowrap rounded-full bg-slate-200 px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-slate-700 ${className}`}
      >
        {status || 'TIDAK DIKETAHUI'}
      </span>
    );
  }

  return (
    <span
      className={`inline-flex min-w-[82px] items-center justify-center whitespace-nowrap rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wide ${config.classes} ${className}`}
    >
      {config.label}
    </span>
  );
}
