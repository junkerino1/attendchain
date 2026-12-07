/** Author: LIM SHEREEN (2509846) | M2 abortable, non-overlapping queries. */
import { useEffect, useRef, useState } from 'react';
export function useAttendanceQuery<T>(key: string, loader: (signal: AbortSignal) => Promise<T>, pollMs = 0) {
  const load = useRef(loader); load.current = loader;
  const previousKey = useRef(key);
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [version, setVersion] = useState(0);
  useEffect(() => {
    const controller = new AbortController(); let timer: ReturnType<typeof setTimeout> | undefined;
    if (previousKey.current !== key) { setData(null); previousKey.current = key; }
    async function run(first = false) {
      if (controller.signal.aborted) return;
      if (first) { setLoading(true); setError(''); }
      try {
        if (first || document.visibilityState !== 'hidden') {
          const result = await load.current(controller.signal);
          if (!controller.signal.aborted) { setData(result); setError(''); }
        }
      } catch (e) {
        if (!controller.signal.aborted) setError(e instanceof Error ? e.message : 'Attendance could not be loaded.');
      } finally {
        if (!controller.signal.aborted) {
          setLoading(false);
          if (pollMs > 0) timer = setTimeout(() => { void run(); }, pollMs);
        }
      }
    }
    setLoading(true); timer = setTimeout(() => { void run(true); }, 200);
    return () => { controller.abort(); clearTimeout(timer); };
  }, [key, pollMs, version]);
  return { data, error, loading, reload: () => setVersion(v => v + 1) };
}