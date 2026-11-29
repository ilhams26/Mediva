import { Link } from 'react-router-dom';
import {
  ArrowLeftIcon,
  CalendarDaysIcon,
  UserCircleIcon,
} from '@heroicons/react/24/outline';

export function PageHeader({
  title,
  subtitle,
  role = 'staf',
  action,
  backTo,
  backLabel = 'Kembali',
}) {
  const today = new Date().toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });

  const roleLabel = role === 'admin' ? 'ADMIN' : 'STAF';

  return (
    <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div className="min-w-0">
        {backTo && (
          <Link
            to={backTo}
            className="mb-2 inline-flex items-center gap-1.5 text-xs font-semibold text-mediva-primary transition-colors hover:text-mediva-primary-hover"
          >
            <ArrowLeftIcon className="h-4 w-4" aria-hidden="true" />
            <span>{backLabel}</span>
          </Link>
        )}
        <h1 className="text-2xl font-bold tracking-tight text-mediva-text sm:text-3xl">
          {title}
        </h1>
        {subtitle && (
          <p className="mt-1 text-sm font-medium text-mediva-muted sm:text-base">
            {subtitle}
          </p>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-3 sm:justify-end">
        {action && <div className="flex flex-wrap items-center gap-2">{action}</div>}

        <div className="flex items-center gap-3 rounded-mediva-md border border-mediva-border-soft bg-mediva-surface px-3.5 py-2 shadow-mediva-stat">
          <div className="flex items-center gap-1.5 text-xs font-medium text-mediva-muted">
            <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-primary" aria-hidden="true" />
            <span className="whitespace-nowrap">{today}</span>
          </div>
          <span className="h-4 w-px bg-mediva-border-soft" aria-hidden="true" />
          <span className="rounded-mediva-xs bg-mediva-chip px-2.5 py-0.5 text-[11px] font-bold tracking-wide text-mediva-primary">
            {roleLabel}
          </span>
          <UserCircleIcon className="h-7 w-7 shrink-0 text-mediva-primary" aria-hidden="true" />
        </div>
      </div>
    </div>
  );
}
