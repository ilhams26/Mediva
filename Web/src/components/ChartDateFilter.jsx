import { useState } from 'react';
import {
  CalendarDaysIcon,
  FunnelIcon,
  ArrowPathIcon,
} from '@heroicons/react/24/outline';
import { Button } from './Button';

function formatDateString(date) {
  const yyyy = date.getFullYear();
  const mm = String(date.getMonth() + 1).padStart(2, '0');
  const dd = String(date.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

export function ChartDateFilter({ onFilter, onReset }) {
  const today = new Date();
  const defaultEndDate = formatDateString(today);
  const sevenDaysAgo = new Date();
  sevenDaysAgo.setDate(today.getDate() - 6);
  const defaultStartDate = formatDateString(sevenDaysAgo);

  const [startDate, setStartDate] = useState(defaultStartDate);
  const [endDate, setEndDate] = useState(defaultEndDate);
  const [isFiltered, setIsFiltered] = useState(false);

  const handleApplyFilter = () => {
    if (startDate && endDate && startDate > endDate) return;
    setIsFiltered(true);
    if (onFilter) {
      onFilter(startDate, endDate);
    }
  };

  const handleReset = () => {
    setStartDate(defaultStartDate);
    setEndDate(defaultEndDate);
    setIsFiltered(false);
    if (onReset) {
      onReset();
    }
  };

  return (
    <div className="flex flex-wrap items-center gap-2">
      <div className="flex items-center gap-1.5 rounded-mediva-sm border border-mediva-border-soft bg-mediva-page/60 px-2.5 py-1.5 text-xs transition-colors focus-within:border-mediva-primary focus-within:bg-white focus-within:ring-2 focus-within:ring-mediva-primary/20">
        <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-primary" aria-hidden="true" />
        <label htmlFor="chart-date-start" className="text-[11px] font-semibold text-mediva-muted">
          Dari:
        </label>
        <input
          id="chart-date-start"
          type="date"
          value={startDate}
          max={endDate}
          onChange={(e) => setStartDate(e.target.value)}
          className="bg-transparent text-xs font-semibold text-mediva-text outline-none"
        />
      </div>

      <span className="text-xs font-semibold text-mediva-muted" aria-hidden="true">
        -
      </span>

      <div className="flex items-center gap-1.5 rounded-mediva-sm border border-mediva-border-soft bg-mediva-page/60 px-2.5 py-1.5 text-xs transition-colors focus-within:border-mediva-primary focus-within:bg-white focus-within:ring-2 focus-within:ring-mediva-primary/20">
        <CalendarDaysIcon className="h-4 w-4 shrink-0 text-mediva-primary" aria-hidden="true" />
        <label htmlFor="chart-date-end" className="text-[11px] font-semibold text-mediva-muted">
          Sampai:
        </label>
        <input
          id="chart-date-end"
          type="date"
          value={endDate}
          min={startDate}
          onChange={(e) => setEndDate(e.target.value)}
          className="bg-transparent text-xs font-semibold text-mediva-text outline-none"
        />
      </div>

      <Button size="sm" onClick={handleApplyFilter}>
        <FunnelIcon className="h-3.5 w-3.5" aria-hidden="true" />
        <span>Filter</span>
      </Button>

      {isFiltered && (
        <Button
          variant="secondary"
          size="sm"
          onClick={handleReset}
          title="Reset ke rentang default"
        >
          <ArrowPathIcon className="h-3.5 w-3.5" aria-hidden="true" />
          <span>Reset</span>
        </Button>
      )}
    </div>
  );
}
