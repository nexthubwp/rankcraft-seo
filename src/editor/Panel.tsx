import React, { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { Monitor, PencilLine, RefreshCw, Smartphone } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { cn } from '@/lib/utils';
import { Badge, Button, Field, Input, ProBadge, Select } from '@/components/ui/primitives';
import { Tabs, TabsContent, TabsList, TabsTrigger, SwitchRow } from '@/components/ui/radix';
import { MediaInput, SerpPreview, SocialPreview, VariableInput } from '@/components/seo';
import type { Adapter, PostSnapshot, SeoMeta } from './adapters';
import { LinkSuggestions, RichSchema, type SchemaDefs } from './RichSchema';
import { editorRegistry, type EditorTab } from './registry';
import { seoStore, uiStore, useSeo } from './store';
import { StatusRing } from './Score';
import { StatusChecks } from './Details';
import { TONE_CLASS, ranges, statusLabel, toneOf } from './status';

export interface EditorConfig {
  restUrl: string; nonce: string; postId: number; postType: string; titleTemplate: string; descTemplate: string;
  defaultNoindex: boolean; defaultSchema: string; schemaTypes: string[]; siteName: string; homeUrl: string; separator: string;
  analyzer: { title_min: number; title_max: number; description_min: number; description_max: number };
  permalink: string; features: Record<string, { available: boolean; tier: string }>; upgradeUrl: string; showUpgrade: boolean;
  ogImageDefault: string; twitterCard: string; mode: 'block' | 'classic';
  richTypes: SchemaDefs; linkSuggestions: boolean; extraMeta?: Record<string, string>;
  /** Admin SEO Analyzer for this post (only for users who can open it). */
  analyzerUrl?: string;
}

/** Sections registered by extensions (RankCraft SEO Pro) for one tab. */
function ExtSections({ tab, cfg, adapter, snap }: { tab: EditorTab; cfg: EditorConfig; adapter: Adapter; snap: PostSnapshot }) {
  useSyncExternalStore(editorRegistry.subscribe, editorRegistry.version);
  const list = editorRegistry.sections(tab);
  if (!list.length) return null;
  const extra = adapter.readExtra();
  return (
    <>
      {list.map(({ id, component: C }) => (
        <div key={id} className="border-t border-gray-100 pt-3">
          <C postId={cfg.postId} postType={cfg.postType} extra={extra} setExtra={(k, v) => adapter.writeExtra(k, v)} focusKeyword={snap.meta.focus_keyword} content={snap.content} permalink={snap.permalink} />
        </div>
      ))}
    </>
  );
}

/** Store wrapper so React re-renders on adapter changes. */
function useSnapshot(adapter: Adapter): PostSnapshot {
  const cache = useRef<{ json: string; value: PostSnapshot } | null>(null);
  const get = useCallback(() => {
    const v = adapter.read();
    const json = JSON.stringify(v) + JSON.stringify(adapter.readExtra());
    if (!cache.current || cache.current.json !== json) cache.current = { json, value: v };
    return cache.current.value;
  }, [adapter]);
  return useSyncExternalStore(useCallback((cb) => adapter.subscribe(cb), [adapter]), get);
}

function Locked({ label, cfg }: { label: string; cfg: EditorConfig }) {
  return (
    <div className="flex items-center justify-between gap-2 rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-xs text-gray-600">
      <span>{label}</span>
      {cfg.upgradeUrl ? <a href={cfg.upgradeUrl} target="_blank" rel="noopener noreferrer"><ProBadge /></a> : <ProBadge />}
    </div>
  );
}

export function ScoreBadge({ score }: { score: number }) {
  const tone = !score ? 'bg-gray-200 text-gray-600' : score >= 80 ? 'bg-black text-white' : score >= 50 ? 'bg-neutral-400 text-white' : 'bg-neutral-900 text-white';
  return <span className={cn('inline-flex h-5 min-w-[28px] items-center justify-center rounded px-1 text-[11px] font-bold', tone)}>{score || 'SEO'}</span>;
}

export function Panel({ cfg, adapter, onScore }: { cfg: EditorConfig; adapter: Adapter; onScore?: (s: number) => void }) {
  const snap = useSnapshot(adapter);
  const { result, loading, error } = useSeo();
  const tone = toneOf(result ? result.score : null, result?.rating);
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const m = snap.meta;
  const set = <K extends keyof SeoMeta>(k: K, v: SeoMeta[K]) => adapter.write(k, v);

  useEffect(() => {
    if (result && onScore) onScore(result.score);
  }, [result, onScore]);

  const resolvedTitle = result?.resolved?.title ?? (m.title || snap.postTitle);
  const resolvedDesc = result?.resolved?.description ?? m.description;
  const url = snap.permalink || cfg.permalink;
  const image = m.og_image || snap.featuredImage || cfg.ogImageDefault;

  const groups = result
    ? { fail: result.checks.filter((c) => c.status === 'fail'), warning: result.checks.filter((c) => c.status === 'warning'), pass: result.checks.filter((c) => c.status === 'pass') }
    : null;

  return (
    <div className="nxseo-app nxseo-editor text-[13px] outline-none" data-rankcraft-seo-panel tabIndex={-1}>
    <div className={cfg.mode === 'block' ? 'px-4 pb-6 pt-2' : 'p-1'}>
      <Tabs defaultValue="general">
        <TabsList className="mb-1 flex-nowrap gap-0">
          <TabsTrigger value="general" className="px-2 text-[13px]">{__('SEO', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="advanced" className="px-2 text-[13px]">{__('Advanced', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="social" className="px-2 text-[13px]">{__('Social', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="schema" className="px-2 text-[13px]">{__('Schema', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>

        <TabsContent value="general" className="space-y-4 pt-3">
          <div className={cn('rounded-lg border border-neutral-200 p-3', TONE_CLASS[tone].soft)} data-testid="rankcraft-seo-panel-score" data-score={result ? result.score : ''}>
            <div className="flex items-center gap-3">
              <StatusRing score={result ? result.score : null} rating={result?.rating} size={56} stroke={5} busy={loading && !result} />
              <div className="min-w-0">
                <p className="text-sm font-semibold text-gray-900">{result ? sprintf(/* translators: 1: score, 2: status */ __('SEO score %1$d · %2$s', 'rankcraft-seo'), result.score, statusLabel(result.score, result.rating)) : __('SEO score', 'rankcraft-seo')}</p>
                <p className="text-xs text-gray-500" aria-live="polite">{loading ? __('Analyzing…', 'rankcraft-seo') : error && !result ? error : result ? sprintf(/* translators: 1: passed, 2: warnings, 3: failed */ __('%1$d passed · %2$d warnings · %3$d critical', 'rankcraft-seo'), result.summary.passed, result.summary.warnings, result.summary.failed) : __('Start writing to see your score.', 'rankcraft-seo')}</p>
              </div>
            </div>
            <div className="mt-3 grid grid-cols-2 gap-1.5">
              <Button size="sm" variant="outline" onClick={() => void seoStore.refresh()} disabled={loading} data-testid="rankcraft-analyze-again" className="w-full"><RefreshCw className={cn('size-3.5', loading && 'animate-spin')} aria-hidden />{__('Analyze Again', 'rankcraft-seo')}</Button>
              <Button size="sm" variant="outline" onClick={() => uiStore.open('details')} disabled={!result} data-testid="rankcraft-view-details" className="w-full">{__('View Details', 'rankcraft-seo')}</Button>
              {cfg.mode === 'block' && <Button size="sm" onClick={() => uiStore.open('edit')} data-testid="rankcraft-edit-details" className="col-span-2 w-full"><PencilLine className="size-3.5" aria-hidden />{__('Edit SEO Details', 'rankcraft-seo')}</Button>}
            </div>
          </div>

          <Field label={__('Focus keyword', 'rankcraft-seo')} htmlFor="nx-kw">
            <Input id="nx-kw" value={m.focus_keyword} placeholder={__('e.g. vegan banana bread', 'rankcraft-seo')} onChange={(e) => set('focus_keyword', e.target.value)} />
          </Field>
          {!cfg.features.advanced_analyzer?.available && cfg.showUpgrade && <Locked cfg={cfg} label={__('Multiple focus keywords', 'rankcraft-seo')} />}

          <div>
            <div className="mb-1.5 flex items-center justify-between">
              <p className="text-[13px] font-medium text-gray-800">{__('Search preview', 'rankcraft-seo')}</p>
              <div className="flex gap-1">
                <button type="button" aria-pressed={device === 'desktop'} aria-label={__('Desktop preview', 'rankcraft-seo')} onClick={() => setDevice('desktop')} className={cn('cursor-pointer rounded border-0 p-1', device === 'desktop' ? 'bg-neutral-100 text-neutral-900' : 'bg-transparent text-gray-400')}><Monitor className="size-4" /></button>
                <button type="button" aria-pressed={device === 'mobile'} aria-label={__('Mobile preview', 'rankcraft-seo')} onClick={() => setDevice('mobile')} className={cn('cursor-pointer rounded border-0 p-1', device === 'mobile' ? 'bg-neutral-100 text-neutral-900' : 'bg-transparent text-gray-400')}><Smartphone className="size-4" /></button>
              </div>
            </div>
            <SerpPreview title={resolvedTitle} description={resolvedDesc} url={url} siteName={cfg.siteName} mobile={device === 'mobile' || cfg.mode === 'block'} />
          </div>

          <Field label={__('SEO title', 'rankcraft-seo')} htmlFor="nx-title">
            <VariableInput id="nx-title" value={m.title} placeholder={cfg.titleTemplate} onChange={(v) => set('title', v)} />
            <LengthLine len={resolvedTitle.length} min={ranges(cfg).title.ideal} max={cfg.analyzer.title_max} />
          </Field>
          <Field label={__('Meta description', 'rankcraft-seo')} htmlFor="nx-desc">
            <VariableInput id="nx-desc" multiline value={m.description} placeholder={cfg.descTemplate} onChange={(v) => set('description', v)} />
            <LengthLine len={resolvedDesc.length} min={ranges(cfg).description.ideal} max={cfg.analyzer.description_max} />
          </Field>

          {groups && (
            <div className="rounded-lg border border-gray-200">
              <Tabs defaultValue={groups.fail.length ? 'fail' : 'warning'}>
                <TabsList className="px-2">
                  <TabsTrigger value="fail" className="px-2 text-xs">{__('Critical', 'rankcraft-seo')} <Badge variant="danger">{groups.fail.length}</Badge></TabsTrigger>
                  <TabsTrigger value="warning" className="px-2 text-xs">{__('Warnings', 'rankcraft-seo')} <Badge variant="warning">{groups.warning.length}</Badge></TabsTrigger>
                  <TabsTrigger value="pass" className="px-2 text-xs">{__('Passed', 'rankcraft-seo')} <Badge variant="success">{groups.pass.length}</Badge></TabsTrigger>
                </TabsList>
                <TabsContent value="fail" className="px-3 pt-1"><StatusChecks checks={groups.fail} compact /></TabsContent>
                <TabsContent value="warning" className="px-3 pt-1"><StatusChecks checks={groups.warning} compact /></TabsContent>
                <TabsContent value="pass" className="px-3 pt-1"><StatusChecks checks={groups.pass} compact /></TabsContent>
              </Tabs>
            </div>
          )}
          {cfg.linkSuggestions && <LinkSuggestions postId={cfg.postId} content={snap.content} keyword={m.focus_keyword} />}
          {!cfg.features.ai?.available && cfg.showUpgrade && <Locked cfg={cfg} label={__('AI title & description generation', 'rankcraft-seo')} />}
          <ExtSections tab="general" cfg={cfg} adapter={adapter} snap={snap} />
        </TabsContent>

        <TabsContent value="advanced" className="space-y-4 pt-3">
          <Field label={__('Robots: index', 'rankcraft-seo')} htmlFor="nx-noindex" help={cfg.defaultNoindex ? __('This post type is noindex by default.', 'rankcraft-seo') : __('This post type is indexed by default.', 'rankcraft-seo')}>
            <Select id="nx-noindex" value={m.noindex} onChange={(e) => set('noindex', e.target.value)}>
              <option value="">{__('Default for post type', 'rankcraft-seo')}</option>
              <option value="0">{__('Index', 'rankcraft-seo')}</option>
              <option value="1">{__('Noindex', 'rankcraft-seo')}</option>
            </Select>
          </Field>
          <div className="divide-y divide-gray-100 rounded-lg border border-gray-200 px-3">
            <SwitchRow id="nx-nofollow" label="nofollow" help={__('Don’t follow links on this page', 'rankcraft-seo')} checked={m.nofollow} onChange={(v) => set('nofollow', v)} />
            <SwitchRow id="nx-noarchive" label="noarchive" checked={m.noarchive} onChange={(v) => set('noarchive', v)} />
            <SwitchRow id="nx-nosnippet" label="nosnippet" checked={m.nosnippet} onChange={(v) => set('nosnippet', v)} />
            <SwitchRow id="nx-noimageindex" label="noimageindex" checked={m.noimageindex} onChange={(v) => set('noimageindex', v)} />
            <SwitchRow id="nx-sitemap" label={__('Exclude from sitemap', 'rankcraft-seo')} checked={m.sitemap_exclude} onChange={(v) => set('sitemap_exclude', v)} />
          </div>
          <Field label={__('Canonical URL', 'rankcraft-seo')} htmlFor="nx-canonical" help={__('Leave empty to use this page’s own URL.', 'rankcraft-seo')}>
            <Input id="nx-canonical" type="url" value={m.canonical} placeholder={url} onChange={(e) => set('canonical', e.target.value)} />
          </Field>
          <Field label={__('Breadcrumb title', 'rankcraft-seo')} htmlFor="nx-bc">
            <Input id="nx-bc" value={m.breadcrumb_title} placeholder={snap.postTitle} onChange={(e) => set('breadcrumb_title', e.target.value)} />
          </Field>
          <ExtSections tab="advanced" cfg={cfg} adapter={adapter} snap={snap} />
        </TabsContent>

        <TabsContent value="social" className="space-y-4 pt-3">
          <p className="text-xs text-gray-500">{__('Leave fields empty to reuse the SEO title, description and featured image.', 'rankcraft-seo')}</p>
          <SocialPreview network="facebook" title={m.og_title || resolvedTitle} description={m.og_description || resolvedDesc} image={image} url={url} />
          <Field label={__('Facebook / Open Graph title', 'rankcraft-seo')} htmlFor="nx-ogt"><VariableInput id="nx-ogt" value={m.og_title} onChange={(v) => set('og_title', v)} /></Field>
          <Field label={__('Open Graph description', 'rankcraft-seo')} htmlFor="nx-ogd"><VariableInput id="nx-ogd" multiline rows={2} value={m.og_description} onChange={(v) => set('og_description', v)} /></Field>
          <Field label={__('Social image', 'rankcraft-seo')} htmlFor="nx-ogi"><MediaInput id="nx-ogi" value={m.og_image} onChange={(v) => set('og_image', v)} /></Field>
          <hr className="border-gray-100" />
          <SocialPreview network="twitter" large={cfg.twitterCard !== 'summary'} title={m.twitter_title || m.og_title || resolvedTitle} description={m.twitter_description || m.og_description || resolvedDesc} image={m.twitter_image || image} url={url} />
          <Field label={__('X / Twitter title', 'rankcraft-seo')} htmlFor="nx-twt"><VariableInput id="nx-twt" value={m.twitter_title} onChange={(v) => set('twitter_title', v)} /></Field>
          <Field label={__('X / Twitter description', 'rankcraft-seo')} htmlFor="nx-twd"><VariableInput id="nx-twd" multiline rows={2} value={m.twitter_description} onChange={(v) => set('twitter_description', v)} /></Field>
          <Field label={__('X / Twitter image', 'rankcraft-seo')} htmlFor="nx-twi"><MediaInput id="nx-twi" value={m.twitter_image} onChange={(v) => set('twitter_image', v)} /></Field>
        </TabsContent>

        <TabsContent value="schema" className="space-y-4 pt-3">
          <Field label={__('Schema type', 'rankcraft-seo')} htmlFor="nx-schema" help={sprintf(/* translators: %s: type */ __('Default for this post type: %s', 'rankcraft-seo'), cfg.defaultSchema)}>
            <Select id="nx-schema" value={m.schema_type} onChange={(e) => set('schema_type', e.target.value)}>
              <option value="">{__('Default', 'rankcraft-seo')}</option>
              {cfg.schemaTypes.map((t) => <option key={t} value={t}>{t === 'None' ? __('None (no article schema)', 'rankcraft-seo') : t}</option>)}
            </Select>
          </Field>
          <p className="text-xs text-gray-500">{__('WebPage, WebSite, Organization and BreadcrumbList are added automatically. Use the FAQ and How-to blocks for those rich results.', 'rankcraft-seo')}</p>
          {Object.keys(cfg.richTypes ?? {}).length > 0 && <RichSchema defs={cfg.richTypes} value={m.schema} onChange={(v) => set('schema', v)} />}
          {!cfg.features.advanced_schema?.available && cfg.showUpgrade && (
            <div className="space-y-2">
              <Locked cfg={cfg} label={__('Schema templates, multiple & custom schema', 'rankcraft-seo')} />
            </div>
          )}
          <ExtSections tab="schema" cfg={cfg} adapter={adapter} snap={snap} />
        </TabsContent>
      </Tabs>
    </div>
    </div>
  );
}

function LengthLine({ len, min, max }: { len: number; min: number; max: number }) {
  const tone = len === 0 ? 'text-gray-400' : len < min ? 'text-neutral-600' : len <= max ? 'text-neutral-900' : 'text-neutral-900';
  return <p className={cn('text-[11px]', tone)}>{sprintf(/* translators: 1: length, 2: min, 3: max */ __('%1$d characters (recommended %2$d–%3$d)', 'rankcraft-seo'), len, min, max)}</p>;
}
