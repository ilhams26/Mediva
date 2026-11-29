const toneStyles = {
  primary: 'bg-mediva-chip text-mediva-primary',
  success: 'bg-mediva-success-bg text-mediva-success-text',
  warning: 'bg-mediva-warning-bg text-mediva-warning-text',
  danger: 'bg-mediva-danger-bg text-mediva-danger-text',
};

export function StatCard({
  label,
  value,
  icon: IconComponent,
  tone = 'primary',
  helperText,
}) {
  return (
    <div className="flex flex-col justify-between gap-4 rounded-mediva-lg border border-mediva-border/60 bg-mediva-surface p-5 shadow-mediva-stat transition-shadow hover:shadow-mediva-panel sm:p-6">
      <div className="flex items-start justify-between gap-3">
        <div
          className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-mediva-md ${
            toneStyles[tone] || toneStyles.primary
          }`}
        >
          <IconComponent className="h-6 w-6" aria-hidden="true" />
        </div>
      </div>

      <div className="min-w-0">
        <div className="text-xs font-medium text-mediva-muted">{label}</div>
        <div className="mt-1 truncate text-[22px] font-bold tracking-tight text-mediva-text">
          {value}
        </div>
        {helperText && (
          <div className="mt-1 text-[11px] text-mediva-muted">{helperText}</div>
        )}
      </div>
    </div>
  );
}
