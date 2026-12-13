import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import type { AppData } from '@/lib/types';
import { api } from '@/lib/api';

interface AppContextValue {
  data: AppData;
  route: string;
  params: URLSearchParams;
  navigate: (route: string, params?: Record<string, string>) => void;
  setParam: (key: string, value: string | null) => void;
  refreshFeatures: () => Promise<void>;
}

const AppContext = createContext<AppContextValue | null>(null);

export function useApp(): AppContextValue {
  const ctx = useContext(AppContext);
  if (!ctx) throw new Error('useApp outside provider');
  return ctx;
}

function routeFromLocation(data: AppData): string {
  const slug = new URLSearchParams(window.location.search).get('page') ?? '';
  return data.pages.find((p) => p.slug === slug)?.route ?? (slug.replace(/^rankcraft-seo-?/, '') || 'dashboard');
}

/** Keep the WordPress admin submenu highlight in sync after client-side navigation. */
function syncAdminMenu(slug: string): void {
  const items = document.querySelectorAll<HTMLAnchorElement>('#adminmenu a[href*="page=rankcraft-seo"]');
  items.forEach((a) => {
    const li = a.closest('li');
    const match = new URL(a.href, window.location.href).searchParams.get('page') === slug && li && !li.classList.contains('wp-has-submenu');
    if (li && !li.classList.contains('wp-has-submenu')) {
      li.classList.toggle('current', Boolean(match));
      a.classList.toggle('current', Boolean(match));
      if (match) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    }
  });
}

export function AppProvider({ initial, children }: { initial: AppData; children: React.ReactNode }) {
  const [data, setData] = useState<AppData>(initial);
  const [route, setRoute] = useState<string>(() => routeFromLocation(initial));
  const [params, setParams] = useState<URLSearchParams>(() => new URLSearchParams(window.location.search));

  const navigate = useCallback(
    (next: string, extra?: Record<string, string>) => {
      const [base, query] = next.split('?');
      const page = data.pages.find((p) => p.route === base);
      const slug = page?.slug ?? (base === 'dashboard' ? 'rankcraft-seo' : `rankcraft-seo-${base}`);
      const url = new URL(window.location.href);
      url.search = '';
      url.searchParams.set('page', slug);
      new URLSearchParams(query ?? '').forEach((v, k) => url.searchParams.set(k, v));
      Object.entries(extra ?? {}).forEach(([k, v]) => url.searchParams.set(k, v));
      if (!page && !['hub'].includes(base)) {
        // Unknown in this context (e.g. a Pro route with Pro inactive) → full load lets PHP decide.
        window.location.href = url.toString();
        return;
      }
      window.history.pushState({ route: base }, '', url.toString());
      setRoute(base);
      setParams(url.searchParams);
      syncAdminMenu(slug);
      window.scrollTo({ top: 0 });
      const title = page?.label;
      if (title) document.title = document.title.replace(/^[^‹]*‹/, `${title} ‹`);
    },
    [data.pages]
  );

  const setParam = useCallback((key: string, value: string | null) => {
    const url = new URL(window.location.href);
    if (value === null || value === '') url.searchParams.delete(key);
    else url.searchParams.set(key, value);
    window.history.replaceState(window.history.state, '', url.toString());
    setParams(new URLSearchParams(url.search));
  }, []);

  useEffect(() => {
    const onPop = () => {
      setRoute(routeFromLocation(data));
      setParams(new URLSearchParams(window.location.search));
    };
    window.addEventListener('popstate', onPop);
    // Intercept clicks on our own admin submenu links for instant navigation.
    const onClick = (e: MouseEvent) => {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = (e.target as HTMLElement).closest<HTMLAnchorElement>('#adminmenu .wp-submenu a[href*="page=rankcraft-seo"]');
      if (!a) return;
      const slug = new URL(a.href, window.location.href).searchParams.get('page');
      const page = data.pages.find((p) => p.slug === slug);
      if (page) {
        e.preventDefault();
        navigate(page.route);
      }
    };
    document.addEventListener('click', onClick);
    return () => {
      window.removeEventListener('popstate', onPop);
      document.removeEventListener('click', onClick);
    };
  }, [data, navigate]);

  const refreshFeatures = useCallback(async () => {
    const res = await api.get<{ features: AppData['features']; pro: AppData['pro']; upgrade_url: string }>('features');
    setData((d) => ({ ...d, features: res.features, pro: res.pro, upgradeUrl: res.upgrade_url }));
  }, []);

  const value = useMemo(() => ({ data, route, params, navigate, setParam, refreshFeatures }), [data, route, params, navigate, setParam, refreshFeatures]);
  return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
}
