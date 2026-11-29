import { CalendarDaysIcon, UserCircleIcon } from '@heroicons/react/24/outline';

export function PageHeader({ title, subtitle, role = 'staf' }) {
  const today = new Date().toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });

  return (
    <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 className="text-3xl font-bold text-mediva-text">{title}</h1>
        {subtitle && <p className="mt-1 text-base text-mediva-muted">{subtitle}</p>}
      </div>
      <div className="flex items-center gap-3 rounded-xl border border-mediva-border-soft bg-white px-3.5 py-2 shadow-sm">
        <div className="flex items-center gap-2 text-sm text-mediva-muted">
          <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-primary" aria-hidden="true" />
          <span className="font-medium text-mediva-text">{today}</span>
        </div>
        <span className="h-5 w-px bg-mediva-border-soft" aria-hidden="true" />
        <span className="rounded-md bg-mediva-chip px-2.5 py-1 text-xs font-bold uppercase tracking-wide text-mediva-primary">
          {role}
        </span>
        <UserCircleIcon className="h-8 w-8 shrink-0 text-mediva-muted" aria-hidden="true" />
      </div>
    </div>
  );
}
