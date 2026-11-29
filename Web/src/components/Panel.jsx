export function Panel({
  title,
  subtitle,
  action,
  children,
  className = '',
  noPadding = false,
}) {
  return (
    <section
      className={`rounded-mediva-xl border border-mediva-border/60 bg-mediva-surface shadow-mediva-panel ${
        noPadding ? '' : 'p-5 sm:p-6'
      } ${className}`}
    >
      {(title || subtitle || action) && (
        <div
          className={`flex flex-wrap items-center justify-between gap-3 ${
            noPadding ? 'border-b border-mediva-border-soft px-5 py-4 sm:px-6' : 'mb-5'
          }`}
        >
          <div className="min-w-0">
            {title && (
              <h2 className="text-base font-semibold text-mediva-text">{title}</h2>
            )}
            {subtitle && (
              <p className="mt-0.5 text-xs text-mediva-muted">{subtitle}</p>
            )}
          </div>
          {action && <div className="flex flex-wrap items-center gap-2">{action}</div>}
        </div>
      )}
      {children}
    </section>
  );
}
