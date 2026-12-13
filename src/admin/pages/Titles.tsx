import React from 'react';
import { Heading, Plus, Trash2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useSettings } from '../hooks';
import { SaveBar } from '../layout';
import type { Settings, SettingsMeta } from '@/lib/types';
import { cn } from '@/lib/utils';
import { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, Select, Skeleton } from '@/components/ui/primitives';
import { SwitchRow, Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/radix';
import { ErrorState, PageHeader } from '@/components/common';
import { MediaInput, SerpPreview, VariableInput, previewTemplate } from '@/components/seo';

type Update = ReturnType<typeof useSettings>['update'];

function sampleVars(meta: SettingsMeta, extra: Record<string, string> = {}): Record<string, string> {
  return {
    title: __('Sample Post Title', 'rankcraft-seo'),
    sitename: meta.site.name,
    tagline: meta.site.tagline,
    excerpt: __('This is an example excerpt generated from the first sentences of your content.', 'rankcraft-seo'),
    category: __('News', 'rankcraft-seo'),
    author: __('Jane Doe', 'rankcraft-seo'),
    date: new Date().toLocaleDateString(),
    modified: new Date().toLocaleDateString(),
    focus_keyword: __('sample keyword', 'rankcraft-seo'),
    page: '',
    term: __('Example Category', 'rankcraft-seo'),
    term_description: __('All posts filed under this example category.', 'rankcraft-seo'),
    searchphrase: __('example search', 'rankcraft-seo'),
    notfound: __('Page not found', 'rankcraft-seo'),
    currentyear: String(new Date().getFullYear()),
    ...extra,
  };
}

function TemplatePair({ idPrefix, title, description, onTitle, onDescription, settings, meta, previewUrl, vars }: { idPrefix: string; title: string; description?: string; onTitle: (v: string) => void; onDescription?: (v: string) => void; settings: Settings; meta: SettingsMeta; previewUrl: string; vars?: Record<string, string> }) {
  const sv = sampleVars(meta, vars);
  return (
    <div className="grid gap-6 xl:grid-cols-2">
      <div className="space-y-4">
        <Field label={__('SEO title template', 'rankcraft-seo')} htmlFor={`${idPrefix}-title`}>
          <VariableInput id={`${idPrefix}-title`} value={title} onChange={onTitle} />
        </Field>
        {onDescription && (
          <Field label={__('Meta description template', 'rankcraft-seo')} htmlFor={`${idPrefix}-desc`}>
            <VariableInput id={`${idPrefix}-desc`} multiline value={description ?? ''} onChange={onDescription} />
          </Field>
        )}
      </div>
      <div>
        <p className="mb-1.5 text-[13px] font-medium text-gray-800">{__('Preview (sample data)', 'rankcraft-seo')}</p>
        <SerpPreview title={previewTemplate(title, sv, settings.general.separator)} description={previewTemplate(description ?? '', sv, settings.general.separator)} url={previewUrl} siteName={meta.site.name} />
      </div>
    </div>
  );
}

function GlobalTab({ s, meta, update }: { s: Settings; meta: SettingsMeta; update: Update }) {
  const g = s.general;
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Title separator', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Used wherever %%sep%% appears in a template.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent>
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={__('Separator', 'rankcraft-seo')}>
            {meta.separators.map((sep) => (
              <button key={sep} type="button" role="radio" aria-checked={g.separator === sep} onClick={() => update({ general: { separator: sep } })} className={cn('flex size-10 cursor-pointer items-center justify-center rounded-lg border text-lg', g.separator === sep ? 'border-neutral-900 bg-neutral-100 text-neutral-950 ring-2 ring-neutral-100' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-400')}>
                {sep}
              </button>
            ))}
            <Input aria-label={__('Custom separator', 'rankcraft-seo')} className="w-24" value={meta.separators.includes(g.separator) ? '' : g.separator} placeholder={__('Custom', 'rankcraft-seo')} onChange={(e) => update({ general: { separator: e.target.value } })} />
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{__('Homepage', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Used when the homepage shows your latest posts, or when the static front page has no custom SEO title.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent>
          <TemplatePair idPrefix="home" title={g.home_title} description={g.home_description} onTitle={(v) => update({ general: { home_title: v } })} onDescription={(v) => update({ general: { home_description: v } })} settings={s} meta={meta} previewUrl={meta.site.url} vars={{ title: meta.site.name }} />
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{__('Knowledge graph', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Tells search engines who is behind this website (Organization or Person schema).', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <Field label={__('This website represents', 'rankcraft-seo')} htmlFor="kg-type">
            <Select id="kg-type" value={g.knowledge_type} onChange={(e) => update({ general: { knowledge_type: e.target.value as 'organization' | 'person' } })}>
              <option value="organization">{__('An organization', 'rankcraft-seo')}</option>
              <option value="person">{__('A person', 'rankcraft-seo')}</option>
            </Select>
          </Field>
          {g.knowledge_type === 'organization' ? (
            <Field label={__('Organization name', 'rankcraft-seo')} htmlFor="kg-org"><Input id="kg-org" value={g.org_name} placeholder={meta.site.name} onChange={(e) => update({ general: { org_name: e.target.value } })} /></Field>
          ) : (
            <Field label={__('Person name', 'rankcraft-seo')} htmlFor="kg-person"><Input id="kg-person" value={g.person_name} onChange={(e) => update({ general: { person_name: e.target.value } })} /></Field>
          )}
          <Field label={__('Logo / image', 'rankcraft-seo')} htmlFor="kg-logo" help={__('Square, at least 112×112 px. Falls back to the theme’s custom logo.', 'rankcraft-seo')} className="md:col-span-2">
            <MediaInput id="kg-logo" value={g.org_logo} onChange={(v) => update({ general: { org_logo: v } })} />
          </Field>
          <Field label={__('Social profiles', 'rankcraft-seo')} className="md:col-span-2" help={__('Full URLs to your official profiles (used as sameAs).', 'rankcraft-seo')}>
            <div className="space-y-2">
              {g.social_profiles.map((url, i) => (
                <div key={i} className="flex gap-2">
                  <Input type="url" aria-label={sprintf(/* translators: %d: number */ __('Profile %d', 'rankcraft-seo'), i + 1)} value={url} onChange={(e) => update({ general: { social_profiles: g.social_profiles.map((u, j) => (j === i ? e.target.value : u)) } })} placeholder="https://" />
                  <Button variant="ghost" size="icon" aria-label={__('Remove profile', 'rankcraft-seo')} onClick={() => update({ general: { social_profiles: g.social_profiles.filter((_, j) => j !== i) } })}><Trash2 /></Button>
                </div>
              ))}
              <Button variant="outline" size="sm" onClick={() => update({ general: { social_profiles: [...g.social_profiles, ''] } })}><Plus />{__('Add profile', 'rankcraft-seo')}</Button>
            </div>
          </Field>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{__('Social sharing', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="space-y-1">
          <SwitchRow id="og" label={__('Open Graph tags', 'rankcraft-seo')} help={__('Facebook, LinkedIn, WhatsApp and most social networks read these.', 'rankcraft-seo')} checked={g.opengraph} onChange={(v) => update({ general: { opengraph: v } })} />
          <SwitchRow id="tw" label={__('Twitter / X cards', 'rankcraft-seo')} checked={g.twitter_cards} onChange={(v) => update({ general: { twitter_cards: v } })} />
          <div className="grid gap-4 pt-3 md:grid-cols-3">
            <Field label={__('Default card type', 'rankcraft-seo')} htmlFor="tw-card">
              <Select id="tw-card" value={g.twitter_card_type} onChange={(e) => update({ general: { twitter_card_type: e.target.value as 'summary' | 'summary_large_image' } })}>
                <option value="summary_large_image">{__('Summary with large image', 'rankcraft-seo')}</option>
                <option value="summary">{__('Summary', 'rankcraft-seo')}</option>
              </Select>
            </Field>
            <Field label={__('X / Twitter username', 'rankcraft-seo')} htmlFor="tw-user"><Input id="tw-user" value={g.twitter_username} placeholder="@yourbrand" onChange={(e) => update({ general: { twitter_username: e.target.value } })} /></Field>
            <Field label={__('Facebook App ID', 'rankcraft-seo')} htmlFor="fb-app"><Input id="fb-app" value={g.facebook_app_id} onChange={(e) => update({ general: { facebook_app_id: e.target.value } })} /></Field>
            <Field label={__('Default share image', 'rankcraft-seo')} htmlFor="og-default" className="md:col-span-3" help={__('Used when content has no featured image. 1200×630 px recommended.', 'rankcraft-seo')}>
              <MediaInput id="og-default" value={g.default_og_image} onChange={(v) => update({ general: { default_og_image: v } })} />
            </Field>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{__('Robots meta defaults', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Preview limits applied to indexable pages.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-3">
          <Field label={__('Max snippet length', 'rankcraft-seo')} htmlFor="r-snip" help={__('-1 = no limit', 'rankcraft-seo')}><Input id="r-snip" type="number" min={-1} value={s.robots.max_snippet} onChange={(e) => update({ robots: { max_snippet: Number(e.target.value) } })} /></Field>
          <Field label={__('Max image preview', 'rankcraft-seo')} htmlFor="r-img">
            <Select id="r-img" value={s.robots.max_image_preview} onChange={(e) => update({ robots: { max_image_preview: e.target.value as 'large' } })}>
              <option value="large">large</option><option value="standard">standard</option><option value="none">none</option>
            </Select>
          </Field>
          <Field label={__('Max video preview (seconds)', 'rankcraft-seo')} htmlFor="r-vid" help={__('-1 = no limit', 'rankcraft-seo')}><Input id="r-vid" type="number" min={-1} value={s.robots.max_video_preview} onChange={(e) => update({ robots: { max_video_preview: Number(e.target.value) } })} /></Field>
        </CardContent>
      </Card>
    </div>
  );
}

function PostTypeTab({ name, s, meta, update }: { name: string; s: Settings; meta: SettingsMeta; update: Update }) {
  const pt = s.post_types[name];
  if (!pt) return null;
  const set = (patch: Partial<typeof pt>) => update({ post_types: { [name]: patch } });
  const label = meta.post_types.find((p) => p.name === name)?.singular ?? name;
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{sprintf(/* translators: %s: post type */ __('%s titles & meta', 'rankcraft-seo'), label)}</CardTitle><CardDescription>{__('Defaults used when an item has no custom SEO title or description.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent>
          <TemplatePair idPrefix={`pt-${name}`} title={pt.title} description={pt.description} onTitle={(v) => set({ title: v })} onDescription={(v) => set({ description: v })} settings={s} meta={meta} previewUrl={`${meta.site.url}sample-${name}/`} />
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('Defaults', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="divide-y divide-gray-100">
          <SwitchRow id={`pt-${name}-noindex`} label={__('Noindex by default', 'rankcraft-seo')} help={__('Ask search engines not to index this content type. Individual items can override this.', 'rankcraft-seo')} checked={pt.noindex} onChange={(v) => set({ noindex: v })} />
          <SwitchRow id={`pt-${name}-sitemap`} label={__('Include in XML sitemap', 'rankcraft-seo')} checked={pt.sitemap} onChange={(v) => set({ sitemap: v })} />
          <SwitchRow id={`pt-${name}-analysis`} label={__('SEO analysis', 'rankcraft-seo')} help={__('Score items of this type automatically when saved.', 'rankcraft-seo')} checked={pt.analysis} onChange={(v) => set({ analysis: v })} />
          <div className="py-3">
            <Field label={__('Default schema type', 'rankcraft-seo')} htmlFor={`pt-${name}-schema`} help={__('Advanced types (Product, Recipe, Event…) are available in RankCraft SEO Pro.', 'rankcraft-seo')}>
              <Select id={`pt-${name}-schema`} value={pt.schema} onChange={(e) => set({ schema: e.target.value })} className="max-w-xs">
                {meta.schema_types.map((t) => <option key={t} value={t}>{t}</option>)}
              </Select>
            </Field>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

function TaxonomyTab({ name, s, meta, update }: { name: string; s: Settings; meta: SettingsMeta; update: Update }) {
  const t = s.taxonomies[name];
  if (!t) return null;
  const set = (patch: Partial<typeof t>) => update({ taxonomies: { [name]: patch } });
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{meta.taxonomies.find((x) => x.name === name)?.label}</CardTitle><CardDescription>{__('Archive page titles and descriptions. Individual terms can override them on the term edit screen.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent>
          <TemplatePair idPrefix={`tax-${name}`} title={t.title} description={t.description} onTitle={(v) => set({ title: v })} onDescription={(v) => set({ description: v })} settings={s} meta={meta} previewUrl={`${meta.site.url}${name}/example/`} />
        </CardContent>
      </Card>
      <Card>
        <CardContent className="divide-y divide-gray-100 pt-2">
          <SwitchRow id={`tax-${name}-noindex`} label={__('Noindex archives', 'rankcraft-seo')} checked={t.noindex} onChange={(v) => set({ noindex: v })} />
          <SwitchRow id={`tax-${name}-sitemap`} label={__('Include in XML sitemap', 'rankcraft-seo')} checked={t.sitemap} onChange={(v) => set({ sitemap: v })} />
        </CardContent>
      </Card>
    </div>
  );
}

function AuthorsTab({ s, meta, update }: { s: Settings; meta: SettingsMeta; update: Update }) {
  const a = s.archives;
  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="divide-y divide-gray-100 pt-2">
          <SwitchRow id="auth-disabled" label={__('Disable author archives', 'rankcraft-seo')} help={__('Redirect author archives to the homepage. Useful for single-author sites.', 'rankcraft-seo')} checked={a.author_disabled} onChange={(v) => update({ archives: { author_disabled: v } })} />
          <SwitchRow id="auth-noindex" label={__('Noindex author archives', 'rankcraft-seo')} help={__('Authors without published posts are always noindex.', 'rankcraft-seo')} checked={a.author_noindex} onChange={(v) => update({ archives: { author_noindex: v } })} />
        </CardContent>
      </Card>
      {!a.author_disabled && (
        <Card>
          <CardHeader><CardTitle>{__('Author archive titles', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent>
            <TemplatePair idPrefix="author" title={a.author_title} description={a.author_description} onTitle={(v) => update({ archives: { author_title: v } })} onDescription={(v) => update({ archives: { author_description: v } })} settings={s} meta={meta} previewUrl={`${meta.site.url}author/jane/`} vars={{ title: '' }} />
            <p className="mt-2 text-xs text-gray-500">{__('Leave the description empty to use the author’s biographical info.', 'rankcraft-seo')}</p>
          </CardContent>
        </Card>
      )}
    </div>
  );
}

function ArchivesTab({ s, meta, update }: { s: Settings; meta: SettingsMeta; update: Update }) {
  const a = s.archives;
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Date archives', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <TemplatePair idPrefix="date" title={a.date_title} onTitle={(v) => update({ archives: { date_title: v } })} settings={s} meta={meta} previewUrl={`${meta.site.url}2026/01/`} vars={{ date: __('January 2026', 'rankcraft-seo') }} />
          <SwitchRow id="date-noindex" label={__('Noindex date archives', 'rankcraft-seo')} help={__('Recommended — date archives duplicate your other archives.', 'rankcraft-seo')} checked={a.date_noindex} onChange={(v) => update({ archives: { date_noindex: v } })} />
        </CardContent>
      </Card>
      {Object.entries(a.pt_archives ?? {}).map(([pt, v]) => {
        const info = meta.post_types.find((x) => x.name === pt);
        return (
          <Card key={pt}>
            <CardHeader><CardTitle>{sprintf(/* translators: %s: post type */ __('%s archive', 'rankcraft-seo'), info?.label ?? pt)}</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <TemplatePair idPrefix={`pta-${pt}`} title={v.title} description={v.description} onTitle={(t) => update({ archives: { pt_archives: { [pt]: { title: t } } } })} onDescription={(t) => update({ archives: { pt_archives: { [pt]: { description: t } } } })} settings={s} meta={meta} previewUrl={`${meta.site.url}${pt}/`} vars={{ pt_plural: info?.label ?? pt }} />
              <SwitchRow id={`pta-${pt}-noindex`} label={__('Noindex this archive', 'rankcraft-seo')} checked={v.noindex} onChange={(n) => update({ archives: { pt_archives: { [pt]: { noindex: n } } } })} />
            </CardContent>
          </Card>
        );
      })}
      <Card>
        <CardHeader><CardTitle>{__('Search results & 404', 'rankcraft-seo')}</CardTitle><CardDescription>{__('These pages are always noindex.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <Field label={__('Search results title', 'rankcraft-seo')} htmlFor="search-title"><VariableInput id="search-title" value={a.search_title} onChange={(v) => update({ archives: { search_title: v } })} variables={{ '%%searchphrase%%': __('Search phrase', 'rankcraft-seo'), '%%sitename%%': __('Site title', 'rankcraft-seo'), '%%sep%%': __('Separator', 'rankcraft-seo'), '%%page%%': __('Page number', 'rankcraft-seo') }} /></Field>
          <Field label={__('404 title', 'rankcraft-seo')} htmlFor="nf-title"><VariableInput id="nf-title" value={a.notfound_title} onChange={(v) => update({ archives: { notfound_title: v } })} variables={{ '%%notfound%%': __('“Page not found”', 'rankcraft-seo'), '%%sitename%%': __('Site title', 'rankcraft-seo'), '%%sep%%': __('Separator', 'rankcraft-seo') }} /></Field>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('Canonical & pagination rules', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Paginated archives keep a self-referencing canonical (page 2 points to page 2), as Google recommends.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="divide-y divide-gray-100">
          <SwitchRow id="paged-noindex" label={__('Noindex paginated archive pages', 'rankcraft-seo')} help={__('Applies to page 2 and beyond of archives.', 'rankcraft-seo')} checked={a.noindex_paginated} onChange={(v) => update({ archives: { noindex_paginated: v } })} />
          <SwitchRow id="empty-noindex" label={__('Noindex empty taxonomy archives', 'rankcraft-seo')} checked={a.noindex_empty_terms} onChange={(v) => update({ archives: { noindex_empty_terms: v } })} />
        </CardContent>
      </Card>
    </div>
  );
}

export default function Titles() {
  const { params, setParam } = useApp();
  const { settings: s, meta, loading, error, update, save, saving, dirty, reset, reload } = useSettings();
  const tab = params.get('tab') ?? 'global';

  if (error) return <ErrorState error={error} onRetry={reload} />;
  if (loading || !s || !meta) {
    return <div className="space-y-4"><Skeleton className="h-12 w-72" /><Skeleton className="h-64" /></div>;
  }
  return (
    <div>
      <PageHeader icon={<Heading />} title={__('Titles & Meta', 'rankcraft-seo')} description={__('Templates for SEO titles and descriptions across your site. Use variables so every page gets a unique, accurate title.', 'rankcraft-seo')} />
      <Tabs value={tab} onValueChange={(v) => setParam('tab', v)}>
        <TabsList>
          <TabsTrigger value="global">{__('Global Meta', 'rankcraft-seo')}</TabsTrigger>
          {meta.post_types.map((p) => <TabsTrigger key={p.name} value={`pt-${p.name}`}>{p.label}</TabsTrigger>)}
          {meta.taxonomies.filter((t) => t.name !== 'post_format').map((t) => <TabsTrigger key={t.name} value={`tax-${t.name}`}>{t.label}</TabsTrigger>)}
          <TabsTrigger value="authors">{__('Authors', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="archives">{__('Archives', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>
        <TabsContent value="global"><GlobalTab s={s} meta={meta} update={update} /></TabsContent>
        {meta.post_types.map((p) => <TabsContent key={p.name} value={`pt-${p.name}`}><PostTypeTab name={p.name} s={s} meta={meta} update={update} /></TabsContent>)}
        {meta.taxonomies.map((t) => <TabsContent key={t.name} value={`tax-${t.name}`}><TaxonomyTab name={t.name} s={s} meta={meta} update={update} /></TabsContent>)}
        <TabsContent value="authors"><AuthorsTab s={s} meta={meta} update={update} /></TabsContent>
        <TabsContent value="archives"><ArchivesTab s={s} meta={meta} update={update} /></TabsContent>
      </Tabs>
      <SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} />
    </div>
  );
}
