/**
 * "Edit SEO Details" dialog: SEO title, meta description and URL slug with a live search preview.
 *
 * Values are the post's real data: the existing `_nxseo_title` / `_nxseo_description` meta and the WordPress slug.
 * Saving goes through the core REST API (see saveSeoDetails()); the score is recalculated afterwards.
 */
import React, { useEffect, useMemo, useRef, useState } from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { AlertCircle, Check, Loader2, Monitor, Smartphone, X } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '@/lib/api';
import { cn } from '@/lib/utils';
import { portalContainer } from '@/components/ui/overlay';
import { Button } from '@/components/ui/primitives';
import { VariableInput } from '@/components/seo';
import type { Adapter } from './adapters';
import type { EditorConfig } from './Panel';
import { seoStore, uiStore, useSeo, useUi } from './store';
import { SearchPreview, LIMITS, titleWidth, descWidth } from './SearchPreview';
import { currentSlug, finalSlug, notice, permalinkParts, postStatus, saveSeoDetails, slugChangedMessage, typingSlug } from './gutenberg';
import type { Tone } from './status';
import { TONE_CLASS, ranges } from './status';

interface SlugCheck { slug: string; available: boolean; suggested: string; reason: '' | 'empty' | 'length' | 'reserved' | 'taken'; conflict: { id: number; title: string; type: string } | null }
interface Resolved { key: string; title: string; description: string }
interface Initial { title: string; description: string; slug: string }

function lengthTone(len: number, r: { min: number; ideal: number; max: number }): Tone {
  if (len === 0) return 'poor';
  if (len > r.max) return 'poor';
  if (len >= r.ideal) return 'good';
  if (len >= r.min) return 'ok';
  return 'poor';
}

/** Instant resolution of simple variables while the server resolves the exact text. */
function approx(tpl: string, v: Record<string, string>): string | null {
  if (!tpl.includes('%%')) return tpl;
  const out = tpl.replace(/%%(title|sitename|sep|focus_keyword|currentyear)%%/g, (_, k: string) => v[k] ?? '');
  return out.includes('%%') ? null : out.replace(/\s{2,}/g, ' ').trim();
}

function Counter({ len, r, tone }: { len: number; r: { min: number; ideal: number; max: number }; tone: Tone }) {
  const scale = Math.max(r.max * 1.25, len, 1);
  return (
    <div className="flex items-center gap-3" aria-hidden>
      <div className="relative h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-100">
        <div className="absolute inset-y-0 rounded-full bg-neutral-200" style={{ left: `${(r.ideal / scale) * 100}%`, width: `${((r.max - r.ideal) / scale) * 100}%` }} />
        <div className={cn('absolute inset-y-0 left-0 rounded-full transition-all', TONE_CLASS[tone].dot)} style={{ width: `${Math.min(100, (len / scale) * 100)}%` }} />
      </div>
    </div>
  );
}

function Tips({ items }: { items: { tone: Tone; text: string }[] }) {
  if (!items.length) return null;
  return (
    <ul className="space-y-1">
      {items.map((t, i) => (
        <li key={i} className="flex items-start gap-2 text-[12px] leading-5 text-neutral-600">
          <span className={cn('mt-[7px] size-1.5 shrink-0 rounded-full', TONE_CLASS[t.tone].dot)} aria-hidden />
          <span>{t.text}</span>
        </li>
      ))}
    </ul>
  );
}

function keywordTips(text: string, keyword: string, what: 'title' | 'description'): { tone: Tone; text: string }[] {
  const kw = keyword.trim().toLowerCase();
  if (!kw) return [];
  const pos = text.toLowerCase().indexOf(kw);
  if (pos < 0) {
    return [{ tone: 'ok', text: what === 'title'
      ? sprintf(/* translators: %s: focus keyword */ __('Add the focus keyword "%s" to the title.', 'rankcraft-seo'), keyword.trim())
      : sprintf(/* translators: %s: focus keyword */ __('Use the focus keyword "%s" in the description.', 'rankcraft-seo'), keyword.trim()) }];
  }
  if (what === 'title' && pos > Math.max(10, text.length * 0.4)) return [{ tone: 'ok', text: __('Move the focus keyword closer to the start of the title.', 'rankcraft-seo') }];
  return [{ tone: 'good', text: what === 'title' ? __('Contains the focus keyword.', 'rankcraft-seo') : __('The description contains the focus keyword.', 'rankcraft-seo') }];
}

export function EditDetailsDialog({ cfg, adapter }: { cfg: EditorConfig; adapter: Adapter }) {
  const { dialog } = useUi();
  const open = dialog === 'edit';
  return open ? <EditDetails cfg={cfg} adapter={adapter} /> : null;
}

function EditDetails({ cfg, adapter }: { cfg: EditorConfig; adapter: Adapter }) {
  const seo = useSeo();
  const r = useMemo(() => ranges(cfg), [cfg]);
  const snap = useMemo(() => adapter.read(), [adapter]);
  const parts = useMemo(() => permalinkParts(), []);
  const initial = useRef<Initial>({ title: snap.meta.title, description: snap.meta.description, slug: currentSlug() });

  const [title, setTitle] = useState(initial.current.title);
  const [description, setDescription] = useState(initial.current.description);
  const [slug, setSlug] = useState(initial.current.slug);
  const [mobile, setMobile] = useState(false);
  const [check, setCheck] = useState<{ state: 'idle' | 'checking' | 'done' | 'error'; for: string; data?: SlugCheck }>({ state: 'idle', for: '' });
  const [resolved, setResolved] = useState<Resolved | null>(() => {
    const rs = seo.result?.resolved;
    return rs ? { key: JSON.stringify([snap.meta.title, snap.meta.description]), title: rs.title, description: rs.description } : null;
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [confirm, setConfirm] = useState(false);
  const busy = useRef(false);

  const slugFinal = finalSlug(slug);
  const slugChanged = slugFinal !== initial.current.slug;
  const dirty = title !== initial.current.title || description !== initial.current.description || slugChanged;
  const keyword = snap.meta.focus_keyword;

  /* Exact title/description from the server (templates, %%variables%%), debounced. */
  const key = JSON.stringify([title, description]);
  useEffect(() => {
    if (resolved?.key === key) return undefined;
    const ctrl = new AbortController();
    const needsContent = !description.trim() || description.includes('%%excerpt%%');
    const t = window.setTimeout(() => {
      api.post<{ title: string; description: string }>('editor/preview', {
        post_id: cfg.postId, title, description, keyword, post_title: snap.postTitle, excerpt: snap.excerpt, content: needsContent ? snap.content : '',
      }, ctrl.signal).then((res) => setResolved({ key, title: res.title, description: res.description })).catch(() => undefined);
    }, 300);
    return () => {
      window.clearTimeout(t);
      ctrl.abort();
    };
  }, [key]); // eslint-disable-line react-hooks/exhaustive-deps

  const vars = { title: snap.postTitle, sitename: cfg.siteName, sep: cfg.separator, focus_keyword: keyword, currentyear: String(new Date().getFullYear()) };
  const shownTitle = resolved?.key === key ? resolved.title : approx(title || cfg.titleTemplate, vars) ?? resolved?.title ?? '';
  const shownDesc = resolved?.key === key ? resolved.description : approx(description || cfg.descTemplate, vars) ?? resolved?.description ?? '';

  /* Slug availability (debounced). */
  useEffect(() => {
    if (!slugChanged || !slugFinal) {
      setCheck({ state: 'idle', for: slugFinal });
      return undefined;
    }
    const ctrl = new AbortController();
    setCheck({ state: 'checking', for: slugFinal });
    const t = window.setTimeout(() => {
      api.get<SlugCheck>('editor/slug', { post_id: cfg.postId, slug: slugFinal }, ctrl.signal)
        .then((data) => setCheck({ state: 'done', for: slugFinal, data }))
        .catch(() => {
          if (!ctrl.signal.aborted) setCheck({ state: 'error', for: slugFinal });
        });
    }, 350);
    return () => {
      window.clearTimeout(t);
      ctrl.abort();
    };
  }, [slugFinal, slugChanged, cfg.postId]);

  const url = parts ? `${parts.prefix}${slugFinal}${parts.suffix}` : (snap.permalink || cfg.permalink);
  const domain = (() => {
    try {
      return new URL(parts?.prefix || cfg.homeUrl).host;
    } catch {
      return cfg.homeUrl;
    }
  })();
  const prefixPath = (() => {
    if (!parts) return '';
    try {
      const u = new URL(parts.prefix);
      return decodeURIComponent(u.pathname);
    } catch {
      return '';
    }
  })();

  /* Guidance. */
  const tTone = lengthTone(shownTitle.length, r.title);
  const dTone = lengthTone(shownDesc.length, r.description);
  const tLimit = mobile ? LIMITS.mobile.title : LIMITS.desktop.title;
  const dLimit = mobile ? LIMITS.mobile.description : LIMITS.desktop.description;
  const titleTips: { tone: Tone; text: string }[] = [];
  if (!title.trim()) titleTips.push({ tone: 'good', text: sprintf(/* translators: %s: template */ __('Empty: the title template is used (%s).', 'rankcraft-seo'), cfg.titleTemplate) });
  if (shownTitle.length > r.title.max) titleTips.push({ tone: 'poor', text: __('Too long: search engines will cut it off. Keep the important words first.', 'rankcraft-seo') });
  else if (shownTitle.length && shownTitle.length < r.title.min) titleTips.push({ tone: 'poor', text: __('Too short: describe the page in a few more words.', 'rankcraft-seo') });
  else if (shownTitle.length && shownTitle.length < r.title.ideal) titleTips.push({ tone: 'ok', text: __('Room to spare: add a benefit or detail to use the space.', 'rankcraft-seo') });
  else if (shownTitle.length) titleTips.push({ tone: 'good', text: __('Good length.', 'rankcraft-seo') });
  if (titleWidth(shownTitle) > tLimit && shownTitle.length <= r.title.max) titleTips.push({ tone: 'ok', text: __('Wide letters: Google may still shorten this title in results.', 'rankcraft-seo') });
  titleTips.push(...keywordTips(shownTitle, keyword, 'title'));

  const descTips: { tone: Tone; text: string }[] = [];
  if (!description.trim()) descTips.push({ tone: 'ok', text: sprintf(/* translators: %s: template */ __('Empty: the description template is used (%s). A hand-written description usually earns more clicks.', 'rankcraft-seo'), cfg.descTemplate) });
  if (shownDesc.length > r.description.max) descTips.push({ tone: 'poor', text: __('Too long: the end will be cut off in results.', 'rankcraft-seo') });
  else if (shownDesc.length && shownDesc.length < r.description.min) descTips.push({ tone: 'poor', text: __('Too short: summarise the page and why it is worth a click.', 'rankcraft-seo') });
  else if (shownDesc.length && shownDesc.length < r.description.ideal) descTips.push({ tone: 'ok', text: __('Could be a little longer: add a detail or a call to action.', 'rankcraft-seo') });
  else if (shownDesc.length) descTips.push({ tone: 'good', text: __('Good length.', 'rankcraft-seo') });
  if (descWidth(shownDesc) > dLimit && shownDesc.length <= r.description.max) descTips.push({ tone: 'ok', text: __('Google may shorten this description on this device.', 'rankcraft-seo') });
  descTips.push(...keywordTips(shownDesc, keyword, 'description'));

  /* Slug state. */
  let slugError = '';
  let slugInfo = '';
  if (!slugFinal && (slugChanged || initial.current.slug)) slugError = __('Enter a URL slug.', 'rankcraft-seo');
  else if (check.state === 'done' && check.for === slugFinal && check.data) {
    const d = check.data;
    if (d.reason === 'length') slugError = __('The slug is too long (200 characters at most).', 'rankcraft-seo');
    else if (d.reason === 'empty') slugError = __('Use letters or numbers in the slug.', 'rankcraft-seo');
    else if (!d.available) {
      slugError = d.conflict
        ? sprintf(/* translators: 1: post type, 2: title, 3: suggested slug */ __('Already used by the %1$s "%2$s". WordPress would change it to "%3$s".', 'rankcraft-seo'), d.conflict.type.toLowerCase(), d.conflict.title || __('(no title)', 'rankcraft-seo'), d.suggested)
        : sprintf(/* translators: %s: suggested slug */ __('This slug is already in use or reserved by WordPress. Suggested: "%s".', 'rankcraft-seo'), d.suggested);
    } else if (d.slug !== slugFinal) slugInfo = sprintf(/* translators: %s: slug */ __('Will be saved as "%s".', 'rankcraft-seo'), d.slug);
  } else if (check.state === 'error') slugError = __('The slug could not be checked. Try again.', 'rankcraft-seo');

  const close = () => uiStore.open(null);
  const requestClose = () => {
    if (saving) return;
    if (dirty) setConfirm(true);
    else close();
  };

  const verifySlug = async (): Promise<SlugCheck | null> => {
    if (check.state === 'done' && check.for === slugFinal && check.data) return check.data;
    const data = await api.get<SlugCheck>('editor/slug', { post_id: cfg.postId, slug: slugFinal });
    setCheck({ state: 'done', for: slugFinal, data });
    return data;
  };

  const save = async () => {
    if (busy.current) return;
    setError('');
    setConfirm(false);
    if (!dirty) {
      close();
      return;
    }
    if (slugChanged && !slugFinal) {
      setError(__('Enter a URL slug.', 'rankcraft-seo'));
      return;
    }
    busy.current = true;
    setSaving(true);
    try {
      let saveSlug: string | null = null;
      if (slugChanged) {
        const d = await verifySlug();
        if (!d || !d.available) {
          setError(d?.reason === 'length' ? __('The slug is too long (200 characters at most).', 'rankcraft-seo') : __('Choose a URL slug that is not already in use.', 'rankcraft-seo'));
          return;
        }
        saveSlug = d.slug;
      }
      const res = await saveSeoDetails({ postId: cfg.postId, postType: cfg.postType, title: title.trim(), description: description.trim(), slug: saveSlug });
      initial.current = { title: title.trim(), description: description.trim(), slug: res.slug };
      close();
      if (saveSlug !== null && res.slug && res.slug !== saveSlug) notice('info', slugChangedMessage(res.slug));
      else if (res.via === 'fields') notice('success', __('SEO details saved.', 'rankcraft-seo'));
      void seoStore.refresh();
    } catch (e) {
      setError((e as Error).message || __('The changes could not be saved.', 'rankcraft-seo'));
    } finally {
      busy.current = false;
      setSaving(false);
    }
  };

  const status = postStatus();
  const live = ['publish', 'future', 'private'].includes(status);

  return (
    <DialogPrimitive.Root open onOpenChange={(o) => !o && requestClose()}>
      <DialogPrimitive.Portal container={portalContainer()}>
        <DialogPrimitive.Overlay className="fixed inset-0 z-[100000] bg-black/40 data-[state=open]:animate-nx-fade" />
        <DialogPrimitive.Content
          data-testid="rankcraft-seo-edit-dialog"
          onEscapeKeyDown={(e) => { if (saving) e.preventDefault(); }}
          className="fixed left-1/2 top-1/2 z-[100001] flex max-h-[min(92vh,900px)] w-[calc(100vw-24px)] max-w-[760px] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-[0_16px_48px_rgba(0,0,0,.14)] focus:outline-none data-[state=open]:animate-nx-zoom"
        >
          {/* Header */}
          <div className="flex items-start justify-between gap-4 border-b border-neutral-200 px-6 py-5">
            <div className="min-w-0">
              <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-neutral-500">RankCraft SEO</p>
              <DialogPrimitive.Title className="mt-1 text-lg font-semibold leading-7 text-neutral-950">{__('Edit SEO Details', 'rankcraft-seo')}</DialogPrimitive.Title>
              <DialogPrimitive.Description className="mt-0.5 text-[13px] leading-5 text-neutral-500">{__('Optimize your title, description, and URL slug for better search visibility.', 'rankcraft-seo')}</DialogPrimitive.Description>
            </div>
            <button type="button" onClick={requestClose} disabled={saving} className="-mr-2 inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-neutral-500 transition-colors hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900" aria-label={__('Close', 'rankcraft-seo')}>
              <X className="size-4" aria-hidden />
            </button>
          </div>

          {/* Body */}
          <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-5">
            {/* SEO title */}
            <section className="space-y-2">
              <div className="flex items-baseline justify-between gap-3">
                <label htmlFor="rcseo-d-title" className="text-[13px] font-medium text-neutral-900">{__('SEO title', 'rankcraft-seo')}</label>
                <span className={cn('text-[12px] tabular-nums', tTone === 'poor' && shownTitle.length > r.title.max ? 'font-medium text-status-poor' : 'text-neutral-500')} data-testid="rankcraft-title-count" aria-live="polite">
                  {sprintf(/* translators: 1: characters, 2: min, 3: max */ __('%1$d characters · recommended %2$d–%3$d', 'rankcraft-seo'), shownTitle.length, r.title.ideal, r.title.max)}
                </span>
              </div>
              <VariableInput id="rcseo-d-title" value={title} placeholder={cfg.titleTemplate} onChange={(v) => setTitle(v.replace(/[\r\n]+/g, ' '))} />
              <Counter len={shownTitle.length} r={r.title} tone={tTone} />
              <Tips items={titleTips} />
            </section>

            {/* Meta description */}
            <section className="space-y-2">
              <div className="flex items-baseline justify-between gap-3">
                <label htmlFor="rcseo-d-desc" className="text-[13px] font-medium text-neutral-900">{__('Meta description', 'rankcraft-seo')}</label>
                <span className={cn('text-[12px] tabular-nums', dTone === 'poor' && shownDesc.length > r.description.max ? 'font-medium text-status-poor' : 'text-neutral-500')} data-testid="rankcraft-desc-count" aria-live="polite">
                  {sprintf(/* translators: 1: characters, 2: min, 3: max */ __('%1$d characters · recommended %2$d–%3$d', 'rankcraft-seo'), shownDesc.length, r.description.ideal, r.description.max)}
                </span>
              </div>
              <VariableInput id="rcseo-d-desc" multiline rows={3} value={description} placeholder={cfg.descTemplate} onChange={(v) => setDescription(v.replace(/[\r\n]+/g, ' '))} />
              <Counter len={shownDesc.length} r={r.description} tone={dTone} />
              <Tips items={descTips} />
            </section>

            {/* URL slug */}
            <section className="space-y-2">
              <label htmlFor="rcseo-d-slug" className="text-[13px] font-medium text-neutral-900">{__('URL slug', 'rankcraft-seo')}</label>
              <div className={cn('flex h-10 min-w-0 items-stretch overflow-hidden rounded-lg border bg-white focus-within:ring-2 focus-within:ring-neutral-900', slugError ? 'border-status-poor' : 'border-neutral-200')}>
                <span className="flex max-w-[55%] shrink-0 items-center truncate border-r border-neutral-200 bg-neutral-50 px-3 text-[13px] text-neutral-500" title={parts?.prefix ?? cfg.homeUrl} data-testid="rankcraft-slug-prefix">
                  {domain}{prefixPath || '/'}
                </span>
                <input
                  id="rcseo-d-slug"
                  value={slug}
                  onChange={(e) => setSlug(typingSlug(e.target.value))}
                  onBlur={() => setSlug(finalSlug(slug))}
                  spellCheck={false}
                  autoComplete="off"
                  aria-invalid={Boolean(slugError) || undefined}
                  aria-describedby="rcseo-d-slug-help"
                  className="min-w-0 flex-1 border-0 bg-transparent px-3 text-[13px] text-neutral-900 shadow-none outline-none focus:shadow-none focus:outline-none"
                />
                {parts?.suffix && parts.suffix !== '/' && <span className="flex items-center pr-3 text-[13px] text-neutral-500">{parts.suffix}</span>}
                <span className="flex w-9 shrink-0 items-center justify-center" aria-hidden>
                  {check.state === 'checking' && <Loader2 className="size-4 animate-spin text-neutral-400" />}
                  {check.state === 'done' && check.data?.available && check.for === slugFinal && <Check className="size-4 text-status-good" />}
                  {slugError && <AlertCircle className="size-4 text-status-poor" />}
                </span>
              </div>
              <div id="rcseo-d-slug-help" className="space-y-1 text-[12px] leading-5" aria-live="polite">
                {slugError && (
                  <p className="font-medium text-status-poor" role="alert" data-testid="rankcraft-slug-error">
                    {slugError}{' '}
                    {check.data?.suggested && !check.data.available && (
                      <button type="button" className="cursor-pointer border-0 bg-transparent p-0 font-medium text-neutral-900 underline underline-offset-2" onClick={() => setSlug(check.data!.suggested)}>
                        {sprintf(/* translators: %s: slug */ __('Use "%s"', 'rankcraft-seo'), check.data.suggested)}
                      </button>
                    )}
                  </p>
                )}
                {!slugError && slugInfo && <p className="text-neutral-600">{slugInfo}</p>}
                {!parts && <p className="text-neutral-500">{__('Your permalink settings do not show the slug in this URL. It is still saved and used if they change.', 'rankcraft-seo')}</p>}
                {live && slugChanged && !slugError && <p className="text-neutral-500">{__('This post is live: changing the slug changes its address. Consider adding a redirect from the old URL.', 'rankcraft-seo')}</p>}
              </div>
            </section>

            {/* Preview */}
            <section className="space-y-2">
              <div className="flex items-center justify-between gap-3">
                <p className="text-[13px] font-medium text-neutral-900">{__('Google search preview', 'rankcraft-seo')}</p>
                <div className="inline-flex rounded-md border border-neutral-200 p-0.5" role="group" aria-label={__('Preview device', 'rankcraft-seo')}>
                  <button type="button" aria-pressed={!mobile} onClick={() => setMobile(false)} className={cn('inline-flex h-7 cursor-pointer items-center gap-1.5 rounded border-0 px-2 text-[12px]', !mobile ? 'bg-neutral-900 text-white' : 'bg-transparent text-neutral-600 hover:bg-neutral-100')}><Monitor className="size-3.5" aria-hidden />{__('Desktop', 'rankcraft-seo')}</button>
                  <button type="button" aria-pressed={mobile} onClick={() => setMobile(true)} className={cn('inline-flex h-7 cursor-pointer items-center gap-1.5 rounded border-0 px-2 text-[12px]', mobile ? 'bg-neutral-900 text-white' : 'bg-transparent text-neutral-600 hover:bg-neutral-100')}><Smartphone className="size-3.5" aria-hidden />{__('Mobile', 'rankcraft-seo')}</button>
                </div>
              </div>
              <SearchPreview title={shownTitle} description={shownDesc} url={url} siteName={cfg.siteName} mobile={mobile} />
            </section>
          </div>

          {/* Footer */}
          <div className="border-t border-neutral-200 px-6 py-4">
            {error && (
              <p className="mb-3 flex items-start gap-2 rounded-md bg-status-poor-soft px-3 py-2 text-[13px] leading-5 text-neutral-900" role="alert" data-testid="rankcraft-save-error">
                <AlertCircle className="mt-0.5 size-4 shrink-0 text-status-poor" aria-hidden />
                {error}
              </p>
            )}
            {confirm ? (
              <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between" role="alertdialog" aria-label={__('Discard changes?', 'rankcraft-seo')} data-testid="rankcraft-discard-confirm">
                <p className="text-[13px] text-neutral-900">{__('Discard your unsaved changes?', 'rankcraft-seo')}</p>
                <div className="flex gap-2 sm:justify-end">
                  <Button variant="outline" onClick={() => setConfirm(false)} className="flex-1 sm:flex-none" autoFocus>{__('Keep editing', 'rankcraft-seo')}</Button>
                  <Button variant="destructive" onClick={close} className="flex-1 sm:flex-none">{__('Discard', 'rankcraft-seo')}</Button>
                </div>
              </div>
            ) : (
              <div className="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-[12px] text-neutral-500">
                  {live ? __('Saves only these fields. Other unsaved edits stay unsaved.', 'rankcraft-seo') : __('Saves the post as a draft with these changes.', 'rankcraft-seo')}
                </p>
                <div className="flex gap-2 sm:justify-end">
                  <Button variant="outline" onClick={requestClose} disabled={saving} className="flex-1 sm:flex-none">{__('Cancel', 'rankcraft-seo')}</Button>
                  <Button onClick={save} loading={saving} disabled={saving || Boolean(slugError) || (slugChanged && check.state === 'checking')} className="flex-1 sm:flex-none" data-testid="rankcraft-save">
                    {saving ? __('Saving…', 'rankcraft-seo') : __('Save Changes', 'rankcraft-seo')}
                  </Button>
                </div>
              </div>
            )}
          </div>
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
