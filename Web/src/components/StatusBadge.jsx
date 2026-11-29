const STATUS_CONFIG = {
  // Status stok
  aman: {
    label: 'Aman',
    classes: 'bg-mediva-success-bg text-mediva-success-text border-emerald-200',
    dot: 'bg-emerald-600',
  },
  menipis: {
    label: 'Menipis',
    classes: 'bg-mediva-warning-bg text-mediva-warning-text border-amber-200',
    dot: 'bg-amber-600',
  },
  habis: {
    label: 'Habis',
    classes: 'bg-mediva-danger-bg text-mediva-danger-text border-red-200',
    dot: 'bg-red-600',
  },
  kedaluwarsa: {
    label: 'Kedaluwarsa',
    classes: 'bg-mediva-expired-bg text-mediva-expired-text border-orange-200',
    dot: 'bg-orange-600',
  },
  // Status aktif / nonaktif
  aktif: {
    label: 'Aktif',
    classes: 'bg-mediva-success-bg text-mediva-success-text border-emerald-200',
    dot: 'bg-emerald-600',
  },
  nonaktif: {
    label: 'Nonaktif',
    classes: 'bg-slate-100 text-slate-700 border-slate-200',
    dot: 'bg-slate-500',
  },
  // Jenis obat
  biasa: {
    label: 'Obat Biasa',
    classes: 'bg-mediva-info-bg text-mediva-info-text border-blue-200',
    dot: 'bg-mediva-primary',
  },
  keras: {
    label: 'Obat Keras',
    classes: 'bg-mediva-danger-bg text-mediva-danger-text border-red-200',
    dot: 'bg-red-600',
  },
  // Pergerakan stok
  masuk: {
    label: 'Masuk',
    classes: 'bg-mediva-success-bg text-mediva-success-text border-emerald-200',
    dot: 'bg-emerald-600',
  },
  keluar: {
    label: 'Keluar',
    classes: 'bg-mediva-danger-bg text-mediva-danger-text border-red-200',
    dot: 'bg-red-600',
  },
  penyesuaian: {
    label: 'Penyesuaian',
    classes: 'bg-mediva-warning-bg text-mediva-warning-text border-amber-200',
    dot: 'bg-amber-600',
  },
  // Role
  admin: {
    label: 'Admin',
    classes: 'bg-mediva-info-bg text-mediva-primary border-mediva-border',
    dot: 'bg-mediva-primary',
  },
  staf: {
    label: 'Staf',
    classes: 'bg-sky-50 text-sky-800 border-sky-200',
    dot: 'bg-sky-600',
  },
  pembeli: {
    label: 'Pembeli',
    classes: 'bg-slate-100 text-slate-700 border-slate-200',
    dot: 'bg-slate-500',
  },
};

const UNKNOWN_CONFIG = {
  label: 'Tidak Diketahui',
  classes: 'bg-slate-100 text-slate-600 border-slate-200',
  dot: 'bg-slate-400',
};

export function StatusBadge({ status, label, showDot = true, className = '' }) {
  const normalized = typeof status === 'string' ? status.trim().toLowerCase() : '';
  const config = STATUS_CONFIG[normalized] || UNKNOWN_CONFIG;
  const displayLabel = label || (normalized ? config.label || status : UNKNOWN_CONFIG.label);

  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-mediva-xs border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ${config.classes} ${className}`}
    >
      {showDot && <span className={`h-1.5 w-1.5 rounded-full ${config.dot}`} aria-hidden="true" />}
      <span>{displayLabel}</span>
    </span>
  );
}
