import { MagnifyingGlassIcon, XMarkIcon } from '@heroicons/react/24/outline';

export function SearchInput({
  value,
  onChange,
  placeholder = 'Telusuri...',
  className = '',
  ariaLabel,
}) {
  return (
    <div className={`relative ${className}`}>
      <MagnifyingGlassIcon
        className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-mediva-muted"
        aria-hidden="true"
      />
      <input
        type="text"
        aria-label={ariaLabel || placeholder}
        className="h-10 w-full rounded-mediva-sm border border-mediva-border-soft bg-white pl-9 pr-9 text-sm text-mediva-text placeholder:text-mediva-muted/75 transition-colors focus:border-mediva-primary focus:outline-none focus:ring-2 focus:ring-mediva-primary/20"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        placeholder={placeholder}
      />
      {value && (
        <button
          type="button"
          onClick={() => onChange('')}
          aria-label="Hapus pencarian"
          className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-mediva-xs p-1 text-mediva-muted transition-colors hover:bg-mediva-page hover:text-mediva-text"
        >
          <XMarkIcon className="h-3.5 w-3.5" aria-hidden="true" />
        </button>
      )}
    </div>
  );
}
