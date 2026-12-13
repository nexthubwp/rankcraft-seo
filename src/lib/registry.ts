import type React from 'react';

/**
 * Page registry. Pro registers real page components here
 * (window.RankCraftSEO.registerPage). Free never ships Pro implementations.
 */
type PageComponent = React.ComponentType<object>;

const pages = new Map<string, PageComponent>();
const slots = new Map<string, PageComponent[]>();
const listeners = new Set<() => void>();
let version = 0;

function emit(): void {
  version += 1;
  listeners.forEach((l) => l());
}

export const registry = {
  registerPage(route: string, component: PageComponent): void {
    pages.set(route, component);
    emit();
  },
  /** Add a component into a named slot (e.g. "dashboard.after-stats"). */
  registerSlot(slot: string, component: PageComponent): void {
    slots.set(slot, [...(slots.get(slot) ?? []), component]);
    emit();
  },
  page(route: string): PageComponent | undefined {
    return pages.get(route);
  },
  slot(slot: string): PageComponent[] {
    return slots.get(slot) ?? [];
  },
  subscribe(listener: () => void): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
  },
  version(): number {
    return version;
  },
};
