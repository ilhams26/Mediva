import { InboxIcon } from '@heroicons/react/24/outline';

export function EmptyState({
  message = 'Tidak ada data.',
  description,
  icon: IconComponent = InboxIcon,
  action,
}) {
  return (
    <div className="flex flex-col items-center justify-center px-6 py-10 text-center">
      <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-mediva-md bg-mediva-chip text-mediva-muted">
        <IconComponent className="h-6 w-6" aria-hidden="true" />
      </div>
      <p className="text-sm font-semibold text-mediva-text">{message}</p>
      {description && (
        <p className="mt-1 max-w-md text-xs leading-relaxed text-mediva-muted">{description}</p>
      )}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
