import { useCallback, useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { api } from '@/lib/api';
import type { DeepPartial, Settings, SettingsMeta } from '@/lib/types';
import { toast } from '@/components/toast';

type Query = Record<string, string | number | boolean | undefined | null>;

export function useFetch<T>(path: string | null, query?: Query) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState<boolean>(Boolean(path));
  const key = path ? path + JSON.stringify(query ?? {}) : '';
  const [tick, setTick] = useState(0);

  useEffect(() => {
    if (!path) return;
    const ctrl = new AbortController();
    setLoading(true);
    setError(null);
    api
      .get<T>(path, query, ctrl.signal)
      .then((d) => setData(d))
      .catch((e) => {
        if ((e as Error).name !== 'AbortError') setError(e);
      })
      .finally(() => {
        if (!ctrl.signal.aborted) setLoading(false);
      });
    return () => ctrl.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, tick]);

  const reload = useCallback(() => setTick((t) => t + 1), []);
  return { data, error, loading, reload, setData };
}

function deepMerge<T>(base: T, patch: DeepPartial<T>): T {
  if (Array.isArray(patch) || typeof patch !== 'object' || patch === null) return patch as T;
  const out: Record<string, unknown> = { ...(base as Record<string, unknown>) };
  Object.entries(patch as Record<string, unknown>).forEach(([k, v]) => {
    const cur = out[k];
    out[k] = v && typeof v === 'object' && !Array.isArray(v) && cur && typeof cur === 'object' && !Array.isArray(cur) ? deepMerge(cur, v as DeepPartial<typeof cur>) : v;
  });
  return out as T;
}

/** Settings editor: local draft + dirty tracking + save. */
export function useSettings() {
  const { data: saved, error, loading, setData: setSaved, reload } = useFetch<Settings>('settings');
  const meta = useFetch<SettingsMeta>('settings/meta');
  const [draft, setDraft] = useState<Settings | null>(null);
  const [saving, setSaving] = useState(false);
  const dirtyRef = useRef(false);

  useEffect(() => {
    if (saved && !dirtyRef.current) setDraft(saved);
  }, [saved]);

  const update = useCallback((patch: DeepPartial<Settings>) => {
    dirtyRef.current = true;
    setDraft((d) => (d ? deepMerge(d, patch) : d));
  }, []);

  const dirty = Boolean(draft && saved && JSON.stringify(draft) !== JSON.stringify(saved));

  const save = useCallback(async () => {
    if (!draft) return;
    setSaving(true);
    try {
      const res = await api.post<Settings>('settings', { settings: draft });
      dirtyRef.current = false;
      setSaved(res);
      setDraft(res);
      toast.success(__('Settings saved.', 'rankcraft-seo'));
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSaving(false);
    }
  }, [draft, setSaved]);

  const reset = useCallback(() => {
    dirtyRef.current = false;
    setDraft(saved);
  }, [saved]);

  useEffect(() => {
    const handler = (e: BeforeUnloadEvent) => {
      if (dirty) {
        e.preventDefault();
        e.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  return { settings: draft, meta: meta.data, loading: loading || meta.loading, error: error || meta.error, update, save, saving, dirty, reset, reload };
}

export function useDebounced<T>(value: T, delay = 400): T {
  const [v, setV] = useState(value);
  useEffect(() => {
    const t = window.setTimeout(() => setV(value), delay);
    return () => window.clearTimeout(t);
  }, [value, delay]);
  return v;
}
