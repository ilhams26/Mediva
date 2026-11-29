import { useCountUp } from '../hooks/useCountUp';
import { Skeleton } from './Skeleton';

const defaultNumberFormatter = (val) => Math.round(Number(val) || 0).toLocaleString('id-ID');

export function StatCard({
  label,
  value,
  numericValue,
  formatter = defaultNumberFormatter,
  loading = false,
  icon: IconComponent,
}) {
  const hasNumeric = numericValue !== undefined && numericValue !== null;
  const animatedNumber = useCountUp(hasNumeric ? numericValue : 0, {
    duration: 750,
    enabled: !loading && hasNumeric,
  });

  const displayValue = hasNumeric ? formatter(animatedNumber) : value;

  return (
    <div className="group flex flex-col gap-3 rounded-[16px] border-2 border-mediva-border bg-white p-6 shadow-mediva-stat transition-all duration-200 ease-out hover:-translate-y-1 hover:border-mediva-primary/60 hover:shadow-[0_16px_30px_-12px_rgba(21,101,192,0.24)]">
      {loading ? (
        <>
          <Skeleton className="h-10 w-10 rounded-[12px]" />
          <div className="space-y-2 pt-1">
            <Skeleton className="h-3 w-24" />
            <Skeleton className="h-7 w-28" />
          </div>
        </>
      ) : (
        <>
          <div className="flex h-10 w-10 items-center justify-center rounded-[12px] bg-mediva-chip text-mediva-primary transition-all duration-200 group-hover:scale-105 group-hover:bg-mediva-primary group-hover:text-white group-hover:shadow-sm">
            {IconComponent && <IconComponent className="h-6 w-6" aria-hidden="true" />}
          </div>
          <div>
            <div className="mt-1 text-xs font-medium text-mediva-muted">{label}</div>
            <div className="text-[22px] font-bold tabular-nums text-mediva-text">{displayValue}</div>
          </div>
        </>
      )}
    </div>
  );
}
