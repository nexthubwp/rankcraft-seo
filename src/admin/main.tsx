import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Legend, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import React, { useSyncExternalStore } from 'react';
import * as ReactDOM from 'react-dom';
import { createRoot } from 'react-dom/client';
import '@/styles/base.css';
import { configureApi, api } from '@/lib/api';
import { registry } from '@/lib/registry';
import type { AppData } from '@/lib/types';
import { AppProvider, useApp } from './context';
import { AppHeader, AppSidebar, SaveBar } from './layout';
import { Toaster, toast } from '@/components/toast';
import * as np from '@/components/np';
import * as primitives from '@/components/ui/primitives';
import * as radix from '@/components/ui/radix';
import * as common from '@/components/common';
import * as seo from '@/components/seo';
import * as pro from '@/components/pro';
import * as hooks from './hooks';
import { ErrorBoundary } from './error-boundary';
import { pages } from './pages';

declare global {
  interface Window {
    rankcraftSeoData?: AppData;
    RankCraftSEO?: Record<string, unknown>;
  }
}

function Router() {
  const { route } = useApp();
  useSyncExternalStore(registry.subscribe, registry.version);
  const Registered = registry.page(route);
  const Builtin = pages[route] ?? pages.dashboard;
  const Page = Registered ?? Builtin;
  return (
    <ErrorBoundary key={route}>
      <Page />
    </ErrorBoundary>
  );
}

function Shell() {
  return (
    <div className="flex min-h-[calc(100vh-32px)] bg-neutral-50">
      <AppSidebar />
      <div className="flex min-w-0 flex-1 flex-col">
        <AppHeader />
        <main className="min-w-0 flex-1 px-4 py-6 sm:px-6 xl:px-8 xl:py-8">
          <div className="mx-auto w-full max-w-[1280px]">
            <Router />
          </div>
        </main>
      </div>
      <Toaster />
    </div>
  );
}

const data = window.rankcraftSeoData;
if (data) {
  configureApi({ restUrl: data.restUrl, nonce: data.nonce });

  // Public extension API consumed by RankCraft SEO Pro (shares this React instance).
  window.RankCraftSEO = {
    React,
    ReactDOM,
    registerPage: registry.registerPage,
    registerSlot: registry.registerSlot,
    api,
    toast,
    ui: { ...np, ...primitives, ...radix, ...common, ...seo, ...pro, SaveBar },
    hooks: { ...hooks, useApp },
    // Chart components (Recharts), shared so Pro does not bundle a second copy.
    charts: { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Legend, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis },
    data,
  };
  document.dispatchEvent(new CustomEvent('rankcraft-seo:ready'));

  const el = document.getElementById('rankcraft-seo-app');
  if (el) {
    createRoot(el).render(
      <AppProvider initial={data}>
        <Shell />
      </AppProvider>
    );
  }
}
