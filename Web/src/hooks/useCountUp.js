import { useEffect, useRef, useState } from 'react';

/**
 * Animasi angka count-up halus (ease-out cubic) dari nilai sebelumnya ke target baru.
 */
export function useCountUp(targetValue, { duration = 700, enabled = true } = {}) {
  const numericTarget = Number(targetValue);
  const isValidNumber = Number.isFinite(numericTarget);
  const [displayValue, setDisplayValue] = useState(() => (isValidNumber ? 0 : targetValue));
  const previousRef = useRef(0);

  useEffect(() => {
    if (!enabled || !isValidNumber) {
      return undefined;
    }

    const prefersReduced =
      typeof window !== 'undefined' &&
      window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    const from = previousRef.current;
    const to = numericTarget;

    if (prefersReduced || duration <= 0 || from === to) {
      previousRef.current = to;
      const frame = requestAnimationFrame(() => {
        setDisplayValue(to);
      });
      return () => cancelAnimationFrame(frame);
    }

    let rafId = 0;
    let startTime = null;

    const tick = (timestamp) => {
      if (startTime === null) startTime = timestamp;
      const elapsed = timestamp - startTime;
      const progress = Math.min(elapsed / duration, 1);
      // Ease-out cubic: cepat di awal, melambat mulus saat tiba di angka akhir
      const eased = 1 - Math.pow(1 - progress, 3);
      const current = from + (to - from) * eased;

      setDisplayValue(current);

      if (progress < 1) {
        rafId = requestAnimationFrame(tick);
      } else {
        previousRef.current = to;
        setDisplayValue(to);
      }
    };

    rafId = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(rafId);
  }, [numericTarget, isValidNumber, duration, enabled]);

  return isValidNumber ? displayValue : targetValue;
}
