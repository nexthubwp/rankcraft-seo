/**
 * Shared helpers for screens that were first written against the
 * window.RankCraftSEO bridge (Redirections, Local SEO, WooCommerce, Analytics
 * moved from Pro to Free in 1.1). Same names, wired to Free's modules directly.
 */
import { api } from '@/lib/api';
import { toast } from '@/components/toast';
import * as primitives from '@/components/ui/primitives';
import * as radix from '@/components/ui/radix';
import * as common from '@/components/common';
import * as seo from '@/components/seo';
import * as np from '@/components/np';
import * as appHooks from '../hooks';
import { useApp } from '../context';
import { SaveBar } from '../layout';

/* eslint-disable @typescript-eslint/no-explicit-any */
export { api, toast };
export const ui: Record<string, any> = { ...np, ...primitives, ...radix, ...common, ...seo, SaveBar };
export const hooks = { useFetch: appHooks.useFetch, useDebounced: appHooks.useDebounced, useSettings: appHooks.useSettings, useApp };

export function downloadText(filename: string, text: string, type = 'text/csv'): void {
  const url = URL.createObjectURL(new Blob([text], { type }));
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function fmtDate(v: string | number | null | undefined): string {
  if (!v) return '—';
  const d = typeof v === 'number' ? new Date(v * 1000) : new Date(v);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

export function errMsg(e: unknown): string {
  return e instanceof Error ? e.message : String(e);
}

/** Settings draft for one or more sections, same shape as Pro's old useProSettings(). */
export function useSectionSettings() {
  const { settings, update, save, saving, dirty, reset } = appHooks.useSettings();
  return { s: settings as any, update: update as (p: any) => void, save, saving, dirty, reset };
}
