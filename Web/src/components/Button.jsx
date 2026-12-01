export function Button({
  children,
  variant = 'primary',
  disabled = false,
  loading = false,
  onClick,
  className = '',
  type = 'button',
  ...props
}) {
  const baseClasses =
    'inline-flex h-[38px] items-center justify-center gap-2 rounded-[5px] px-4 text-xs font-semibold transition-all duration-150 hover:-translate-y-[1px] hover:shadow-sm active:translate-y-0 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50';

  const variantClasses = {
    primary: 'bg-mediva-primary text-white hover:bg-mediva-primary/90',
    secondary: 'border-2 border-mediva-primary bg-white text-mediva-primary hover:bg-mediva-primary/5',
    danger: 'bg-[#F44336] text-white hover:bg-red-600',
  };

  return (
    <button
      type={type}
      className={`${baseClasses} ${variantClasses[variant] || variantClasses.primary} ${className}`}
      disabled={disabled || loading}
      onClick={onClick}
      {...props}
    >
      {loading && (
        <span
          className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"
          aria-hidden="true"
        />
      )}
      <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
        {loading ? 'Memproses...' : children}
      </span>
    </button>
  );
}
