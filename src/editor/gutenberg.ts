/**
 * Block editor (Gutenberg) integration helpers: open the sidebar, read the permalink, save SEO details.
 */
/* eslint-disable @typescript-eslint/no-explicit-any */
import { __, sprintf } from '@wordpress/i18n';

export const SIDEBAR = 'rankcraft-seo/rankcraft-seo-sidebar';
const wp = (): any => (window as any).wp;

/** Open (or focus, when already open) the RankCraft SEO sidebar. */
export function openSidebar(): void {
  const d = wp().data.dispatch;
  // Since WordPress 6.6 plugin sidebars live in the "core" scope; before that in "core/edit-post".
  const scope = wp().editor?.PluginSidebar ? 'core' : 'core/edit-post';
  const iface = d('core/interface');
  if (iface?.enableComplementaryArea) {
    iface.enableComplementaryArea(scope, SIDEBAR);
  } else {
    d('core/edit-post')?.openGeneralSidebar?.(SIDEBAR);
  }
  // Focus the panel so keyboard users land in it.
  let tries = 0;
  const focus = () => {
    const el = document.querySelector<HTMLElement>('[data-rankcraft-seo-panel]');
    if (el) el.focus({ preventScroll: true });
    else if (tries++ < 20) window.setTimeout(focus, 50);
  };
  window.setTimeout(focus, 0);
}

export interface PermalinkParts {
  /** Everything before the slug, e.g. "https://example.com/2026/12/". */
  prefix: string;
  /** Everything after it, usually "/". */
  suffix: string;
}

/** Permalink pieces around the slug, or null when the permalink does not contain a slug (plain permalinks, front page). */
export function permalinkParts(): PermalinkParts | null {
  const ed = wp().data.select('core/editor');
  const parts = ed.getPermalinkParts?.();
  if (!parts || typeof parts.prefix !== 'string') return null;
  return { prefix: parts.prefix, suffix: parts.suffix ?? '' };
}

/** Slug as WordPress will use it, including the one generated from the title for a post never saved with a slug. */
export function currentSlug(): string {
  const ed = wp().data.select('core/editor');
  return String(ed.getEditedPostSlug?.() ?? ed.getEditedPostAttribute('slug') ?? '');
}

export function postStatus(): string {
  return String(wp().data.select('core/editor').getEditedPostAttribute('status') ?? '');
}

/** Live-typing slug clean-up (lenient: keeps a trailing hyphen while typing). WordPress' sanitize_title() is final. */
export function typingSlug(v: string): string {
  return v
    .normalize('NFC')
    .toLowerCase()
    .replace(/\s+/g, '-')
    .replace(/[^\p{L}\p{N}_-]+/gu, '')
    .replace(/-{2,}/g, '-')
    .replace(/^-+/, '')
    .slice(0, 200);
}

export function finalSlug(v: string): string {
  return typingSlug(v).replace(/-+$/g, '');
}

export interface SaveInput {
  postId: number;
  postType: string;
  title: string;
  description: string;
  /** null = slug not changed. */
  slug: string | null;
}

export interface SaveResult {
  slug: string;
  /** How it was saved: only these fields (live post) or as a normal draft save. */
  via: 'fields' | 'draft';
}

/** Statuses where saving must not touch anything else in the post (unsaved content edits must not go live). */
const LIVE = new Set(['publish', 'future', 'private']);

/**
 * Save the SEO title, meta description (existing `_nxseo_*` meta) and the post slug through the core REST API.
 *
 * - Published, scheduled or private posts: only these three fields are sent (PUT /wp/v2/{type}/{id}), so other
 *   unsaved changes in the editor stay unsaved and nothing else goes live. The editor state is then synced.
 * - Drafts, pending posts and new posts: the values are applied to the editor and the post is saved the normal way
 *   (Save draft), which keeps autosave, revisions and post locks working as usual.
 */
export async function saveSeoDetails(input: SaveInput): Promise<SaveResult> {
  const data = wp().data;
  const ed = data.select('core/editor');
  const editor = data.dispatch('core/editor');
  const meta = { _nxseo_title: input.title, _nxseo_description: input.description };
  const status = postStatus();

  if (LIVE.has(status)) {
    const record: Record<string, unknown> = { id: input.postId, meta };
    if (input.slug !== null) record.slug = input.slug;
    let saved: any;
    try {
      saved = await data.dispatch('core').saveEntityRecord('postType', input.postType, record, { throwOnError: true });
    } catch (e: any) {
      throw new Error(e?.message || __('The changes could not be saved.', 'rankcraft-seo'));
    }
    if (!saved) throw new Error(__('The changes could not be saved.', 'rankcraft-seo'));
    // Drop matching pending edits so the editor does not show these fields as unsaved.
    const sync: Record<string, unknown> = { meta };
    if (input.slug !== null) sync.slug = saved.slug;
    editor.editPost(sync, { undoIgnore: true });
    return { slug: String(saved.slug ?? input.slug ?? ''), via: 'fields' };
  }

  const edits: Record<string, unknown> = { meta };
  if (input.slug !== null) edits.slug = input.slug;
  editor.editPost(edits);
  await editor.savePost();
  if (ed.didPostSaveRequestFail?.()) {
    throw new Error(__('The post could not be saved. Check your connection and try again.', 'rankcraft-seo'));
  }
  return { slug: currentSlug(), via: 'draft' };
}

export function notice(kind: 'success' | 'error' | 'info', message: string): void {
  const n = wp().data.dispatch('core/notices');
  if (!n) return;
  const opts = { type: 'snackbar', id: 'rankcraft-seo-details', isDismissible: true };
  if (kind === 'success') n.createSuccessNotice(message, opts);
  else if (kind === 'error') n.createErrorNotice(message, { ...opts, type: 'default' });
  else n.createInfoNotice(message, opts);
}

export const slugChangedMessage = (slug: string) =>
  sprintf(/* translators: %s: slug */ __('WordPress saved the URL slug as "%s".', 'rankcraft-seo'), slug);
