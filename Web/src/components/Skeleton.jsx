/**
 * Koleksi Skeleton Screen dengan efek shimmer (`.mediva-shimmer`) untuk seluruh modul Mediva.
 */

export function Skeleton({ className = '' }) {
  return <div aria-hidden="true" className={`mediva-shimmer rounded-md ${className}`} />;
}

export function TableSkeletonRows({ columns = 5, rows = 6 }) {
  const widths = ['w-3/4', 'w-1/2', 'w-2/3', 'w-16', 'w-24', 'w-20', 'w-1/2', 'w-28', 'w-24'];

  return (
    <>
      {Array.from({ length: rows }).map((_, rowIdx) => (
        <tr key={`skeleton-row-${rowIdx}`} className="bg-white">
          {Array.from({ length: columns }).map((__, colIdx) => {
            const isLast = colIdx === columns - 1;
            const widthClass = isLast ? 'w-20 mx-auto rounded-full' : widths[(colIdx + rowIdx) % widths.length];
            return (
              <td key={`skeleton-cell-${rowIdx}-${colIdx}`} className="px-4 py-3.5">
                <Skeleton className={`h-4 ${widthClass}`} />
              </td>
            );
          })}
        </tr>
      ))}
    </>
  );
}

export function NotificationSkeleton({ rows = 4 }) {
  return (
    <div className="space-y-2.5">
      {Array.from({ length: rows }).map((_, idx) => (
        <div
          key={`notif-skel-${idx}`}
          className="flex items-start gap-2.5 rounded-xl border border-slate-100 bg-slate-50/70 p-2.5"
        >
          <Skeleton className="h-7 w-7 shrink-0 rounded-lg" />
          <div className="flex-1 space-y-2">
            <div className="flex items-center justify-between gap-2">
              <Skeleton className="h-3.5 w-32" />
              <Skeleton className="h-4 w-16 rounded-full" />
            </div>
            <Skeleton className="h-3 w-4/5" />
          </div>
        </div>
      ))}
    </div>
  );
}

export function BarChartSkeleton() {
  const barHeights = ['h-20', 'h-32', 'h-24', 'h-40', 'h-28', 'h-36', 'h-24'];

  return (
    <div className="flex h-[240px] flex-col justify-end gap-3 px-2 pt-4">
      <div className="flex flex-1 items-end justify-between gap-3 border-b border-mediva-border-soft/70 pb-2">
        {barHeights.map((h, idx) => (
          <div key={`bar-skel-${idx}`} className="flex flex-1 flex-col items-center gap-2">
            <Skeleton className={`w-full max-w-[44px] rounded-t-lg ${h}`} />
          </div>
        ))}
      </div>
      <div className="flex items-center justify-between gap-3">
        {barHeights.map((_, idx) => (
          <Skeleton key={`lbl-skel-${idx}`} className="mx-auto h-3 w-9" />
        ))}
      </div>
    </div>
  );
}

export function DonutChartSkeleton() {
  return (
    <div className="flex flex-col items-center py-2">
      <div className="relative flex h-[170px] w-[170px] items-center justify-center">
        <Skeleton className="h-[156px] w-[156px] rounded-full" />
        <div className="absolute h-[96px] w-[96px] rounded-full bg-white" />
      </div>
      <div className="mt-4 w-full space-y-2.5">
        {[1, 2, 3].map((i) => (
          <div key={`donut-legend-${i}`} className="flex items-center gap-2">
            <Skeleton className="h-3 w-3 rounded-full" />
            <Skeleton className="h-3 w-24" />
            <Skeleton className="ml-auto h-3 w-12" />
          </div>
        ))}
      </div>
    </div>
  );
}

export function ProductGridSkeleton({ count = 6 }) {
  return (
    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
      {Array.from({ length: count }).map((_, idx) => (
        <div
          key={`prod-skel-${idx}`}
          className="rounded-xl border border-mediva-border-soft bg-white p-4"
        >
          <div className="mb-3 flex items-start justify-between gap-2">
            <Skeleton className="h-9 w-9 rounded-lg" />
            <Skeleton className="h-4 w-14 rounded-full" />
          </div>
          <Skeleton className="h-4 w-3/4" />
          <Skeleton className="mt-2 h-3 w-1/2" />
          <div className="mt-4 flex items-center justify-between">
            <Skeleton className="h-4 w-20" />
            <Skeleton className="h-4 w-14 rounded-full" />
          </div>
        </div>
      ))}
    </div>
  );
}

export function FormSkeleton({ fields = 6 }) {
  return (
    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
      {Array.from({ length: fields }).map((_, idx) => (
        <div key={`form-skel-${idx}`} className="space-y-2">
          <Skeleton className="h-3 w-24" />
          <Skeleton className="h-9 w-full rounded-lg" />
        </div>
      ))}
      <div className="space-y-2 md:col-span-2">
        <Skeleton className="h-3 w-20" />
        <Skeleton className="h-20 w-full rounded-lg" />
      </div>
    </div>
  );
}
