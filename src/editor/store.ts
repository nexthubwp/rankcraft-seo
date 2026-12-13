/**
 * Live SEO analysis shared by every part of the editor UI (toolbar indicator, sidebar, dialogs).
 *
 * It runs whether or not the sidebar is open: the analysis is requested from the RankCraft SEO analyzer
 * (POST /analyze, the same engine as everywhere else) when the post content or the SEO fields change, debounced,
 * with stale requests cancelled.
 */
import { useSyncExternalStore } from 'react';
import { api } from '@/lib/api';
import type { Analysis } from '@/lib/types';
import type { Adapter } from './adapters';

export interface SeoState {
  result: Analysis | null;
  loading: boolean;
  error: string;
  /** Time of the last successful analysis (ms). */
  at: number;
}

type Listener = () => void;

const DEBOUNCE = 900;
let state: SeoState = { result: null, loading: false, error: '', at: 0 };
const listeners = new Set<Listener>();
let adapter: Adapter | null = null;
let postId = 0;
let lastKey = '';
let timer = 0;
let ctrl: AbortController | null = null;
let started = false;

function set(patch: Partial<SeoState>) {
  state = { ...state, ...patch };
  listeners.forEach((l) => l());
}

function payload() {
  const s = adapter!.read();
  return {
    post_id: postId,
    title: s.meta.title,
    description: s.meta.description,
    keyword: s.meta.focus_keyword,
    content: s.content,
    slug: s.slug,
    post_title: s.postTitle,
    excerpt: s.excerpt,
  };
}

function run(force: boolean): Promise<Analysis | null> {
  if (!adapter) return Promise.resolve(null);
  const body = payload();
  const key = JSON.stringify(body);
  if (!force && key === lastKey && state.result) return Promise.resolve(state.result);
  lastKey = key;
  ctrl?.abort();
  const mine = new AbortController();
  ctrl = mine;
  set({ loading: true, error: '' });
  return api
    .post<Analysis>('analyze', body, mine.signal)
    .then((result) => {
      if (ctrl === mine) set({ result, loading: false, error: '', at: Date.now() });
      return result;
    })
    .catch((e: Error) => {
      if (mine.signal.aborted) return null;
      lastKey = ''; // Retry on the next change.
      set({ loading: false, error: e.message || 'Analysis failed.' });
      return null;
    });
}

function schedule() {
  window.clearTimeout(timer);
  timer = window.setTimeout(() => void run(false), DEBOUNCE);
}

export const seoStore = {
  get: (): SeoState => state,
  subscribe(l: Listener) {
    listeners.add(l);
    return () => listeners.delete(l);
  },
  /** Start watching the post (once per page). */
  start(a: Adapter, id: number) {
    if (started) return;
    started = true;
    adapter = a;
    postId = id;
    a.subscribe(schedule);
    void run(false);
  },
  /** Analyze now, even if nothing changed ("Analyze again", after saving). */
  refresh(): Promise<Analysis | null> {
    window.clearTimeout(timer);
    return run(true);
  },
};

export function useSeo(): SeoState {
  return useSyncExternalStore(seoStore.subscribe, seoStore.get);
}

/* ------------------------------------------------------------ Editor UI state (which dialog is open, toolbar slot) */
export type Dialog = 'edit' | 'details' | null;
interface UiState { dialog: Dialog; toolbar: boolean }
let ui: UiState = { dialog: null, toolbar: false };
const uiListeners = new Set<Listener>();

export const uiStore = {
  get: (): UiState => ui,
  subscribe(l: Listener) {
    uiListeners.add(l);
    return () => uiListeners.delete(l);
  },
  set(patch: Partial<UiState>) {
    ui = { ...ui, ...patch };
    uiListeners.forEach((l) => l());
  },
  open: (dialog: Dialog) => uiStore.set({ dialog }),
};

export function useUi(): UiState {
  return useSyncExternalStore(uiStore.subscribe, uiStore.get);
}
