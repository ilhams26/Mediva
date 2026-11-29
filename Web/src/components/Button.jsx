import { LoadingSpinner } from './LoadingSpinner';

const sizeClasses = {
  sm: 'h-9 px-3 text-xs gap-1.5',
  md: 'h-10 px-4 text-xs sm:text-sm gap-2',
  lg: 'h-11 px-5 text-sm gap-2',
};

const variantClasses = {
  primary:
    'bg-mediva-primary text-white shadow-sm hover:bg-mediva-primary-hover active:bg-mediva-primary-hover',
  secondary:
    'border border-mediva-border bg-white text-mediva-primary hover:bg-mediva-page/70 active:bg-mediva-page',
  danger:
    'bg-red-600 text-white shadow-sm hover:bg-red-700 active:bg-red-800',
  success:
    'bg-emerald-600 text-white shadow-sm hover:bg-emerald-700 active:bg-emerald-800',
  ghost:
    'bg-transparent text-mediva-muted hover:bg-mediva-page hover:text-mediva-text',
};

export function Button({
  children,
  variant = 'primary',
  size = 'md',
  disabled = false,
  loading = false,
  onClick,
  className = '',
  type = 'button',
  ...props
}) {
  return (
    <button
      type={type}
      className={`inline-flex items-center justify-center rounded-mediva-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ${sizeClasses[size] || sizeClasses.md} ${variantClasses[variant] || variantClasses.primary} ${className}`}
      disabled={disabled || loading}
      onClick={onClick}
      {...props}
    >
      {loading && <LoadingSpinner size="xs" label="Memproses" />}
      {children}
    </button>
  );
}
