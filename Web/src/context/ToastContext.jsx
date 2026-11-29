import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  CheckCircleIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';
import { ToastContext } from './toast-context';

const MAX_DURATION_MS = 5000;
const DEFAULT_DURATION_MS = 4000;
const MAX_VISIBLE_TOASTS = 3;

const TOAST_STYLES = {
  success: {
    container: 'border-emerald-200 bg-white text-slate-800',
    iconWrap: 'bg-emerald-100 text-emerald-600',
    bar: 'bg-emerald-500',
    Icon: CheckCircleIcon,
  },
  error: {
    container: 'border-red-200 bg-white text-slate-800',
    iconWrap: 'bg-red-100 text-[#F44336]',
    bar: 'bg-[#F44336]',
    Icon: ExclamationCircleIcon,
  },
  warning: {
    container: 'border-amber-200 bg-white text-slate-800',
    iconWrap: 'bg-amber-100 text-[#FF9800]',
    bar: 'bg-[#FF9800]',
    Icon: ExclamationTriangleIcon,
  },
  info: {
    container: 'border-blue-200 bg-white text-slate-800',
    iconWrap: 'bg-blue-100 text-mediva-primary',
    bar: 'bg-mediva-primary',
    Icon: InformationCircleIcon,
  },
};

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const timersRef = useRef(new Map());

  const dismiss = useCallback((id) => {
    const timer = timersRef.current.get(id);
    if (timer) {
      clearTimeout(timer);
      timersRef.current.delete(id);
    }
    setToasts((prev) => prev.filter((item) => item.id !== id));
  }, []);

  const showToast = useCallback(
    (message, type = 'info', durationMs = DEFAULT_DURATION_MS) => {
      if (!message) return null;
      const clampedDuration = Math.min(MAX_DURATION_MS, Math.max(1500, Number(durationMs) || DEFAULT_DURATION_MS));
      const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

      setToasts((prev) => {
        const next = [...prev, { id, message: String(message), type, duration: clampedDuration }];
        if (next.length > MAX_VISIBLE_TOASTS) {
          const removed = next.shift();
          if (removed) {
            const oldTimer = timersRef.current.get(removed.id);
            if (oldTimer) {
              clearTimeout(oldTimer);
              timersRef.current.delete(removed.id);
            }
          }
        }
        return next;
      });

      const timer = setTimeout(() => {
        dismiss(id);
      }, clampedDuration);
      timersRef.current.set(id, timer);

      return id;
    },
    [dismiss]
  );

  useEffect(() => {
    const timers = timersRef.current;
    return () => {
      timers.forEach((timer) => clearTimeout(timer));
      timers.clear();
    };
  }, []);

  const api = useMemo(
    () => ({
      show: showToast,
      success: (msg, duration) => showToast(msg, 'success', duration),
      error: (msg, duration) => showToast(msg, 'error', duration),
      warning: (msg, duration) => showToast(msg, 'warning', duration),
      info: (msg, duration) => showToast(msg, 'info', duration),
      dismiss,
    }),
    [showToast, dismiss]
  );

  return (
    <ToastContext.Provider value={api}>
      {children}

      {/* Floating Toast Container — Tengah atas, menimpa halaman tanpa menggeser layout */}
      <div
        aria-live="polite"
        aria-atomic="false"
        className="pointer-events-none fixed left-1/2 top-5 z-[100] flex w-full max-w-md -translate-x-1/2 flex-col items-center gap-2.5 px-4"
      >
        {toasts.map((item) => {
          const style = TOAST_STYLES[item.type] || TOAST_STYLES.info;
          const IconComponent = style.Icon;
          return (
            <div
              key={item.id}
              role="status"
              className={`mediva-toast-in pointer-events-auto relative w-full overflow-hidden rounded-xl border shadow-[0_14px_30px_-10px_rgba(15,23,42,0.22)] ${style.container}`}
            >
              <div className="flex items-start gap-3 px-4 py-3">
                <span className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${style.iconWrap}`}>
                  <IconComponent className="h-4 w-4" aria-hidden="true" />
                </span>
                <p className="flex-1 text-xs font-medium leading-relaxed text-slate-700 sm:text-[13px]">
                  {item.message}
                </p>
                <button
                  type="button"
                  onClick={() => dismiss(item.id)}
                  aria-label="Tutup notifikasi"
                  className="rounded-lg p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                >
                  <XMarkIcon className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
              <div
                className={`h-0.5 w-full origin-left ${style.bar}`}
                style={{
                  animation: `mediva-toast-progress ${item.duration}ms linear forwards`,
                }}
              />
            </div>
          );
        })}
      </div>
    </ToastContext.Provider>
  );
}
