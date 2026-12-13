/**
 * Extension API for the editor panel (window.RankCraftSEOEditor).
 * RankCraft SEO Pro registers sidebar sections here.
 */
import type React from 'react';

export type EditorTab = 'general' | 'advanced' | 'social' | 'schema';
export interface SectionProps {
  postId: number;
  postType: string;
  /** Extension meta fields (window.rankcraftSeoEditor.extraMeta). */
  extra: Record<string, string | boolean>;
  setExtra: (key: string, value: string | boolean) => void;
  /** Core values (read-only here). */
  focusKeyword: string;
  content: string;
  permalink: string;
}
interface Section { id: string; tab: EditorTab; order: number; component: React.ComponentType<SectionProps> }

const sections: Section[] = [];
const listeners = new Set<() => void>();
let version = 0;

export const editorRegistry = {
  registerSection(id: string, tab: EditorTab, component: React.ComponentType<SectionProps>, order = 10) {
    const i = sections.findIndex((s) => s.id === id);
    if (i >= 0) sections.splice(i, 1);
    sections.push({ id, tab, order, component });
    sections.sort((a, b) => a.order - b.order);
    version++;
    listeners.forEach((l) => l());
  },
  sections(tab: EditorTab): Section[] {
    return sections.filter((s) => s.tab === tab);
  },
  subscribe(cb: () => void) {
    listeners.add(cb);
    return () => listeners.delete(cb);
  },
  version: () => version,
};
