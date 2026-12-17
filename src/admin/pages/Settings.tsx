import React from 'react';
import { Settings as SettingsIcon } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { useApp } from '../context';
import { useFetch, useSettings } from '../hooks';
import { SaveBar } from '../layout';
import type { ActivityItem, Settings as S, SettingsMeta } from '@/lib/types';
import { formatDate } from '@/lib/utils';
import { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, Skeleton, Textarea, Table } from '@/components/ui/primitives';
import { api } from '@/lib/api';
import { toast } from '@/components/toast';
import { Checkbox, SwitchRow, Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/radix';
import { ErrorState, Notice, PageHeader } from '@/components/common';

type Update = ReturnType<typeof useSettings>['update'];

function General({ s, update }: { s: S; update: Update }) {
  return (
    <Card>
      <CardHeader><CardTitle>{__('General', 'rankcraft-seo')}</CardTitle></CardHeader>
      <CardContent className="divide-y divide-gray-100 pt-2">
        <SwitchRow id="g-conflict" label={__('Output tags when another SEO plugin is active', 'rankcraft-seo')} help={__('Off by default to prevent duplicate titles, descriptions and schema.', 'rankcraft-seo')} checked={s.general.output_on_conflict} onChange={(v) => update({ general: { output_on_conflict: v } })} />
        <SwitchRow id="g-og" label={__('Open Graph tags', 'rankcraft-seo')} checked={s.general.opengraph} onChange={(v) => update({ general: { opengraph: v } })} />
        <SwitchRow id="g-tw" label={__('Twitter / X cards', 'rankcraft-seo')} checked={s.general.twitter_cards} onChange={(v) => update({ general: { twitter_cards: v } })} />
      </CardContent>
    </Card>
  );
}

function Advanced({ s, update }: { s: S; update: Update }) {
  const robots = useFetch<{ preview: string; physical: boolean; url: string }>('robots');
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Links & cleanup', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="divide-y divide-gray-100">
          <SwitchRow id="a-attach" label={__('Redirect attachment pages', 'rankcraft-seo')} help={__('Send attachment URLs to the parent post (or homepage) with a 301 redirect.', 'rankcraft-seo')} checked={s.advanced.redirect_attachments} onChange={(v) => update({ advanced: { redirect_attachments: v } })} />
          <SwitchRow id="a-nofollow" label={__('Add nofollow to external links', 'rankcraft-seo')} help={__('Applies to links in post content. Add rel="dofollow" to a link to skip it.', 'rankcraft-seo')} checked={s.advanced.nofollow_external} onChange={(v) => update({ advanced: { nofollow_external: v } })} />
          <SwitchRow id="a-blank" label={__('Open external links in a new tab', 'rankcraft-seo')} checked={s.advanced.open_external_blank} onChange={(v) => update({ advanced: { open_external_blank: v } })} />
          <SwitchRow id="a-short" label={__('Remove shortlink tag', 'rankcraft-seo')} checked={s.advanced.remove_shortlink} onChange={(v) => update({ advanced: { remove_shortlink: v } })} />
          <SwitchRow id="a-rsd" label={__('Remove RSD link', 'rankcraft-seo')} checked={s.advanced.remove_rsd} onChange={(v) => update({ advanced: { remove_rsd: v } })} />
          <SwitchRow id="a-gen" label={__('Remove WordPress generator tag', 'rankcraft-seo')} checked={s.advanced.remove_generator} onChange={(v) => update({ advanced: { remove_generator: v } })} />
          <SwitchRow id="a-catbase" label={__('Strip category base', 'rankcraft-seo')} help={__('/category/news/ becomes /news/. Old URLs redirect with a 301. Avoid if a page and a category share a slug.', 'rankcraft-seo')} checked={s.advanced.strip_category_base} onChange={(v) => update({ advanced: { strip_category_base: v } })} />
          <SwitchRow id="a-reply" label={__('Remove ?replytocom from URLs', 'rankcraft-seo')} help={__('Stops crawlers from indexing a copy of the post for every comment reply link.', 'rankcraft-seo')} checked={s.advanced.remove_replytocom} onChange={(v) => update({ advanced: { remove_replytocom: v } })} />
          <SwitchRow id="a-imgnf" label={__('Add nofollow to image file links', 'rankcraft-seo')} help={__('Links that point directly to .jpg, .png, .webp … files.', 'rankcraft-seo')} checked={s.advanced.nofollow_image_links} onChange={(v) => update({ advanced: { nofollow_image_links: v } })} />
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('RSS feed content', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Added before/after each item in your feeds, e.g. to credit the original when content is scraped. Variables: %%postlink%% %%sitelink%% %%authorlink%% %%title%% %%sitename%%', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <Field label={__('Before content', 'rankcraft-seo')} htmlFor="a-rss-b"><Textarea id="a-rss-b" rows={3} value={s.advanced.rss_before} onChange={(e) => update({ advanced: { rss_before: e.target.value } })} /></Field>
          <Field label={__('After content', 'rankcraft-seo')} htmlFor="a-rss-a"><Textarea id="a-rss-a" rows={3} value={s.advanced.rss_after} placeholder={'The post %%postlink%% appeared first on %%sitelink%%.'} onChange={(e) => update({ advanced: { rss_after: e.target.value } })} /></Field>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('Robots.txt', 'rankcraft-seo')}</CardTitle><CardDescription>{__('WordPress serves a virtual robots.txt. Enter custom rules to replace the default ones.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="grid gap-4 lg:grid-cols-2">
          <div className="space-y-3">
            {robots.data?.physical && <Notice tone="warning">{__('A physical robots.txt file exists in your site root and overrides these settings.', 'rankcraft-seo')}</Notice>}
            <Field label={__('Custom rules', 'rankcraft-seo')} htmlFor="rt-custom" help={__('Leave empty to keep WordPress defaults.', 'rankcraft-seo')}>
              <Textarea id="rt-custom" rows={10} className="font-mono text-xs" value={s.robots_txt.custom} placeholder={'User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php'} onChange={(e) => update({ robots_txt: { custom: e.target.value } })} />
            </Field>
            <SwitchRow id="rt-sitemap" label={__('Add sitemap URL', 'rankcraft-seo')} checked={s.robots_txt.include_sitemap} onChange={(v) => update({ robots_txt: { include_sitemap: v } })} />
          </div>
          <div>
            <p className="mb-1.5 text-[13px] font-medium text-gray-800">{__('Current live output', 'rankcraft-seo')}</p>
            {robots.data ? <pre className="min-h-[200px] whitespace-pre-wrap rounded-lg bg-gray-900 p-3 text-xs text-gray-100">{robots.data.preview}</pre> : <Skeleton className="h-48" />}
            {robots.data && <a href={robots.data.url} target="_blank" rel="noopener noreferrer" className="mt-2 inline-block text-xs text-neutral-900 hover:underline">{robots.data.url}</a>}
            <p className="mt-1 text-xs text-gray-500">{__('Save to refresh the preview.', 'rankcraft-seo')}</p>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

function Performance({ s, update }: { s: S; update: Update }) {
  return (
    <Card>
      <CardHeader><CardTitle>{__('Performance', 'rankcraft-seo')}</CardTitle></CardHeader>
      <CardContent className="divide-y divide-gray-100 pt-2">
        <SwitchRow id="p-cache" label={__('Cache analysis results', 'rankcraft-seo')} help={__('Identical content is not re-analyzed until the cache expires.', 'rankcraft-seo')} checked={s.performance.cache_analysis} onChange={(v) => update({ performance: { cache_analysis: v } })} />
        <div className="grid gap-4 py-3 sm:grid-cols-2">
          <Field label={__('Analysis cache (hours)', 'rankcraft-seo')} htmlFor="p-ttl"><Input id="p-ttl" type="number" min={1} value={s.performance.analysis_ttl} onChange={(e) => update({ performance: { analysis_ttl: Number(e.target.value) } })} /></Field>
          <Field label={__('Sitemap cache (hours)', 'rankcraft-seo')} htmlFor="p-sm"><Input id="p-sm" type="number" min={0} value={s.sitemap.cache_hours} onChange={(e) => update({ sitemap: { cache_hours: Number(e.target.value) } })} /></Field>
        </div>
        <p className="py-3 text-xs text-gray-500">{__('The admin interface loads only on RankCraft SEO screens and the post editor. No scripts are added to your public pages.', 'rankcraft-seo')}</p>
      </CardContent>
    </Card>
  );
}

function Breadcrumbs({ s, update }: { s: S; update: Update }) {
  const b = s.breadcrumbs;
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle>{__('Breadcrumbs', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="space-y-1 pt-2">
          <SwitchRow id="b-on" label={__('Enable breadcrumbs', 'rankcraft-seo')} help={__('Also adds BreadcrumbList schema.', 'rankcraft-seo')} checked={b.enabled} onChange={(v) => update({ breadcrumbs: { enabled: v } })} />
          <SwitchRow id="b-home" label={__('Show homepage link', 'rankcraft-seo')} checked={b.show_home} onChange={(v) => update({ breadcrumbs: { show_home: v } })} />
          <SwitchRow id="b-cur" label={__('Show current page', 'rankcraft-seo')} checked={b.show_current} onChange={(v) => update({ breadcrumbs: { show_current: v } })} />
          <div className="grid gap-4 pt-2 sm:grid-cols-2">
            <Field label={__('Separator', 'rankcraft-seo')} htmlFor="b-sep"><Input id="b-sep" value={b.separator} onChange={(e) => update({ breadcrumbs: { separator: e.target.value } })} /></Field>
            <Field label={__('Home label', 'rankcraft-seo')} htmlFor="b-hl"><Input id="b-hl" value={b.home_label} onChange={(e) => update({ breadcrumbs: { home_label: e.target.value } })} /></Field>
            <Field label={__('Prefix', 'rankcraft-seo')} htmlFor="b-pre"><Input id="b-pre" value={b.prefix} placeholder={__('You are here:', 'rankcraft-seo')} onChange={(e) => update({ breadcrumbs: { prefix: e.target.value } })} /></Field>
            <Field label={__('Search prefix', 'rankcraft-seo')} htmlFor="b-sp"><Input id="b-sp" value={b.search_prefix} onChange={(e) => update({ breadcrumbs: { search_prefix: e.target.value } })} /></Field>
            <Field label={__('404 label', 'rankcraft-seo')} htmlFor="b-404"><Input id="b-404" value={b.notfound_label} onChange={(e) => update({ breadcrumbs: { notfound_label: e.target.value } })} /></Field>
          </div>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('How to display breadcrumbs', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="space-y-3 text-sm text-gray-700">
          <p><b>{__('Block editor / site editor:', 'rankcraft-seo')}</b> {__('add the “RankCraft Breadcrumbs” block.', 'rankcraft-seo')}</p>
          <p><b>{__('Shortcode:', 'rankcraft-seo')}</b> <code>[rankcraft_breadcrumbs]</code></p>
          <p><b>{__('Theme template (PHP):', 'rankcraft-seo')}</b></p>
          <pre className="overflow-x-auto rounded-lg bg-gray-900 p-3 text-xs text-gray-100">{"<?php if ( function_exists( 'rankcraft_seo_breadcrumbs' ) ) {\n\trankcraft_seo_breadcrumbs();\n} ?>"}</pre>
          <div className="rounded-lg border border-gray-200 p-3">
            <p className="mb-1 text-xs text-gray-500">{__('Preview', 'rankcraft-seo')}</p>
            <p className="text-sm">{b.prefix && <span>{b.prefix} </span>}{b.show_home && <><span className="text-neutral-900">{b.home_label}</span> {b.separator} </>}<span className="text-neutral-900">{__('Category', 'rankcraft-seo')}</span>{b.show_current && <> {b.separator} <span>{__('Post title', 'rankcraft-seo')}</span></>}</p>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

function Webmaster({ s, update }: { s: S; update: Update }) {
  const items: [keyof S['webmaster'], string, string][] = [
    ['google', 'Google Search Console', 'google-site-verification'],
    ['bing', 'Bing Webmaster Tools', 'msvalidate.01'],
    ['yandex', 'Yandex Webmaster', 'yandex-verification'],
    ['baidu', 'Baidu Webmaster', 'baidu-site-verification'],
    ['pinterest', 'Pinterest', 'p:domain_verify'],
  ];
  return (
    <Card>
      <CardHeader><CardTitle>{__('Site verification', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Paste the verification code (or the whole meta tag). Tags are printed on the homepage only.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="grid gap-4 md:grid-cols-2">
        {items.map(([key, label, name]) => (
          <Field key={key} label={label} htmlFor={`wm-${key}`} help={<code>{name}</code>}>
            <Input id={`wm-${key}`} value={s.webmaster[key]} onChange={(e) => update({ webmaster: { [key]: e.target.value } })} />
          </Field>
        ))}
      </CardContent>
    </Card>
  );
}

function Roles({ s, meta, update }: { s: S; meta: SettingsMeta; update: Update }) {
  const toggle = (list: 'manage_settings' | 'edit_post_seo', role: string, on: boolean) => {
    const cur = s.roles[list];
    update({ roles: { [list]: on ? Array.from(new Set([...cur, role])) : cur.filter((r) => r !== role) } });
  };
  return (
    <Card>
      <CardHeader><CardTitle>{__('Role Manager', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Choose which roles can manage RankCraft SEO settings and edit SEO fields on content. Administrators always have full access.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent>
        <Table>
          <thead><tr><th className="py-2">{__('Role', 'rankcraft-seo')}</th><th className="py-2 text-center">{__('Manage settings & tools', 'rankcraft-seo')}</th><th className="py-2 text-center">{__('Edit content SEO', 'rankcraft-seo')}</th></tr></thead>
          <tbody>
            {meta.roles.map((r) => {
              const admin = r.value === 'administrator';
              return (
                <tr key={r.value} className="">
                  <td className="py-2.5 font-medium">{r.label}</td>
                  <td className="py-2.5"><div className="flex justify-center"><Checkbox checked={admin || s.roles.manage_settings.includes(r.value)} disabled={admin} onCheckedChange={(v) => toggle('manage_settings', r.value, Boolean(v))} aria-label={`${r.label}: ${__('Manage settings & tools', 'rankcraft-seo')}`} /></div></td>
                  <td className="py-2.5"><div className="flex justify-center"><Checkbox checked={admin || s.roles.edit_post_seo.includes(r.value)} disabled={admin} onCheckedChange={(v) => toggle('edit_post_seo', r.value, Boolean(v))} aria-label={`${r.label}: ${__('Edit content SEO', 'rankcraft-seo')}`} /></div></td>
                </tr>
              );
            })}
          </tbody>
        </Table>
        <p className="mt-3 text-xs text-gray-500">{__('Editing content SEO still requires permission to edit that content.', 'rankcraft-seo')}</p>
      </CardContent>
    </Card>
  );
}

function Other({ s, update }: { s: S; update: Update }) {
  const log = useFetch<ActivityItem[]>('activity', { limit: 30 });
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Analyzer thresholds', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <Field label={__('Minimum words', 'rankcraft-seo')} htmlFor="an-words"><Input id="an-words" type="number" min={50} value={s.analyzer.min_words} onChange={(e) => update({ analyzer: { min_words: Number(e.target.value) } })} /></Field>
          <Field label={__('Title min', 'rankcraft-seo')} htmlFor="an-tmin"><Input id="an-tmin" type="number" value={s.analyzer.title_min} onChange={(e) => update({ analyzer: { title_min: Number(e.target.value) } })} /></Field>
          <Field label={__('Title max', 'rankcraft-seo')} htmlFor="an-tmax"><Input id="an-tmax" type="number" value={s.analyzer.title_max} onChange={(e) => update({ analyzer: { title_max: Number(e.target.value) } })} /></Field>
          <Field label={__('Description min', 'rankcraft-seo')} htmlFor="an-dmin"><Input id="an-dmin" type="number" value={s.analyzer.description_min} onChange={(e) => update({ analyzer: { description_min: Number(e.target.value) } })} /></Field>
          <Field label={__('Description max', 'rankcraft-seo')} htmlFor="an-dmax"><Input id="an-dmax" type="number" value={s.analyzer.description_max} onChange={(e) => update({ analyzer: { description_max: Number(e.target.value) } })} /></Field>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('Data', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="divide-y divide-gray-100 pt-2">
          <SwitchRow id="o-upgrade" label={__('Show Pro feature hints', 'rankcraft-seo')} help={__('Small, dismissible tips about RankCraft SEO Pro inside these screens.', 'rankcraft-seo')} checked={s.other.show_upgrade_prompts} onChange={(v) => update({ other: { show_upgrade_prompts: v } })} />
          <SwitchRow id="o-remove" label={__('Remove all data on uninstall', 'rankcraft-seo')} help={__('Off by default: deleting the plugin keeps your SEO titles, descriptions and settings. Turn on only if you want everything erased.', 'rankcraft-seo')} checked={s.other.remove_data_on_uninstall} onChange={(v) => update({ other: { remove_data_on_uninstall: v } })} />
        </CardContent>
      </Card>
      {s.other.remove_data_on_uninstall && <Notice tone="warning">{__('When you delete RankCraft SEO from the Plugins screen, all of its data will be permanently removed.', 'rankcraft-seo')}</Notice>}
      <Card>
        <CardHeader><CardTitle>{__('Activity log', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Stored locally in your database. Never transmitted.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent>
          {log.data ? (
            log.data.length ? (
              <ul className="divide-y divide-gray-100 text-sm">
                {log.data.map((a) => (
                  <li key={a.id} className="flex flex-wrap justify-between gap-2 py-2"><span>{a.message}</span><span className="text-xs text-gray-500">{formatDate(a.date)}{a.user ? ` · ${a.user}` : ''}</span></li>
                ))}
              </ul>
            ) : <p className="text-sm text-gray-500">{__('No activity yet.', 'rankcraft-seo')}</p>
          ) : <Skeleton className="h-24" />}
        </CardContent>
      </Card>
    </div>
  );
}

function Indexing({ s, meta, update }: { s: S; meta: SettingsMeta; update: Update }) {
  const on = s.modules.instant_indexing;
  const st = useFetch<{ key: string; key_url: string; log: { time: number; source: string; urls: string[]; count: number; status: number; message: string }[] }>(on ? 'indexnow' : null);
  const [urls, setUrls] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const submit = async () => {
    setBusy(true);
    try {
      const r = await api.post<{ ok: boolean; message: string; log: never }>('indexnow/submit', { urls: urls.split(/\s+/).filter(Boolean) });
      (r.ok ? toast.success : toast.error)(r.message);
      st.reload();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Instant Indexing (IndexNow)', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Tells Bing, Yandex, Seznam, Naver and other IndexNow search engines when content is published, updated or removed. No account needed. Google does not use IndexNow.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="divide-y divide-gray-100">
          <SwitchRow id="in-on" label={__('Enable Instant Indexing', 'rankcraft-seo')} checked={on} onChange={(v) => update({ modules: { instant_indexing: v } })} />
          <SwitchRow id="in-auto" label={__('Submit automatically', 'rankcraft-seo')} help={__('Skipped on local and development sites.', 'rankcraft-seo')} checked={s.indexnow.auto_submit} onChange={(v) => update({ indexnow: { auto_submit: v } })} />
          <div className="py-3"><Field label={__('Content types to submit', 'rankcraft-seo')}><div className="flex flex-wrap gap-4">{meta.post_types.map((pt) => <label key={pt.name} className="flex items-center gap-2 text-sm"><Checkbox checked={s.indexnow.post_types.includes(pt.name)} onCheckedChange={(v) => update({ indexnow: { post_types: v ? [...s.indexnow.post_types, pt.name] : s.indexnow.post_types.filter((x) => x !== pt.name) } })} />{pt.label}</label>)}</div></Field></div>
        </CardContent>
      </Card>
      {on && st.data && (
        <Card>
          <CardHeader><CardTitle>{__('Submit URLs', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Key file:', 'rankcraft-seo')} <a href={st.data.key_url} target="_blank" rel="noopener noreferrer" className="underline">{st.data.key_url}</a></CardDescription></CardHeader>
          <CardContent className="space-y-3">
            <Textarea rows={4} value={urls} placeholder={'https://…\nhttps://…'} onChange={(e) => setUrls(e.target.value)} aria-label={__('URLs, one per line', 'rankcraft-seo')} />
            <Button loading={busy} disabled={!urls.trim()} onClick={submit}>{__('Submit', 'rankcraft-seo')}</Button>
            {st.data.log.length > 0 && (
              <Table><thead><tr><th>{__('When', 'rankcraft-seo')}</th><th>{__('Source', 'rankcraft-seo')}</th><th>URLs</th><th>{__('Response', 'rankcraft-seo')}</th></tr></thead>
                <tbody>{st.data.log.slice(0, 15).map((l, i) => <tr key={i}><td>{formatDate(new Date(l.time * 1000).toISOString())}</td><td>{l.source}</td><td className="max-w-[320px] truncate" title={l.urls.join('\n')}>{l.count}</td><td>{l.status ? `${l.status} · ` : ''}{l.message}</td></tr>)}</tbody>
              </Table>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}

function Llms({ s, meta, update }: { s: S; meta: SettingsMeta; update: Update }) {
  const { data } = useApp();
  return (
    <Card>
      <CardHeader><CardTitle>llms.txt</CardTitle><CardDescription>{__('Serves /llms.txt, a Markdown index of your most important indexable content for AI tools (llmstxt.org). Noindexed content is never listed.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="divide-y divide-gray-100">
        <SwitchRow id="ll-on" label={__('Enable llms.txt', 'rankcraft-seo')} checked={s.modules.llms_txt} onChange={(v) => update({ modules: { llms_txt: v } })} />
        <div className="grid gap-4 py-3 md:grid-cols-2">
          <Field label={__('Content types', 'rankcraft-seo')}><div className="flex flex-wrap gap-4">{meta.post_types.map((pt) => <label key={pt.name} className="flex items-center gap-2 text-sm"><Checkbox checked={s.llms.post_types.includes(pt.name)} onCheckedChange={(v) => update({ llms: { post_types: v ? [...s.llms.post_types, pt.name] : s.llms.post_types.filter((x) => x !== pt.name) } })} />{pt.label}</label>)}</div></Field>
          <Field label={__('Items per content type', 'rankcraft-seo')} htmlFor="ll-limit"><Input id="ll-limit" type="number" min={1} max={500} className="w-28" value={s.llms.limit} onChange={(e) => update({ llms: { limit: Number(e.target.value) } })} /></Field>
          <Field label={__('Introduction', 'rankcraft-seo')} htmlFor="ll-intro" className="md:col-span-2"><Textarea id="ll-intro" rows={3} value={s.llms.intro} onChange={(e) => update({ llms: { intro: e.target.value } })} /></Field>
        </div>
        {s.modules.llms_txt && <p className="pt-3 text-sm"><a className="underline" href={data.homeUrl.replace(/\/$/, '') + '/llms.txt'} target="_blank" rel="noopener noreferrer">{__('View llms.txt', 'rankcraft-seo')}</a></p>}
      </CardContent>
    </Card>
  );
}

function LinksAndCommunity({ s, update }: { s: S; update: Update }) {
  const { data } = useApp();
  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>{__('Links', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Link counts appear in Content SEO; suggestions appear in the editor sidebar.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="divide-y divide-gray-100">
          <SwitchRow id="lk-on" label={__('Link counter & suggestions', 'rankcraft-seo')} checked={s.modules.link_counter} onChange={(v) => update({ modules: { link_counter: v } })} />
          <SwitchRow id="lk-sug" label={__('Show internal link suggestions in the editor', 'rankcraft-seo')} checked={s.links.suggestions} onChange={(v) => update({ links: { suggestions: v } })} />
          <div className="py-3"><Field label={__('Number of suggestions', 'rankcraft-seo')} htmlFor="lk-n"><Input id="lk-n" type="number" min={1} max={20} className="w-28" value={s.links.suggestion_count} onChange={(e) => update({ links: { suggestion_count: Number(e.target.value) } })} /></Field></div>
        </CardContent>
      </Card>
      {data.modules.buddypress && (
        <Card>
          <CardHeader><CardTitle>BuddyPress</CardTitle><CardDescription>{__('%%name%% is the member or group name.', 'rankcraft-seo')}</CardDescription></CardHeader>
          <CardContent className="grid gap-4 md:grid-cols-2">
            <Field label={__('Member profile title', 'rankcraft-seo')} htmlFor="bp-m"><Input id="bp-m" value={s.buddypress.member_title} onChange={(e) => update({ buddypress: { member_title: e.target.value } })} /></Field>
            <Field label={__('Group title', 'rankcraft-seo')} htmlFor="bp-g"><Input id="bp-g" value={s.buddypress.group_title} onChange={(e) => update({ buddypress: { group_title: e.target.value } })} /></Field>
            <SwitchRow id="bp-nm" label={__('Noindex member profiles', 'rankcraft-seo')} checked={s.buddypress.noindex_members} onChange={(v) => update({ buddypress: { noindex_members: v } })} />
            <SwitchRow id="bp-ng" label={__('Noindex groups', 'rankcraft-seo')} checked={s.buddypress.noindex_groups} onChange={(v) => update({ buddypress: { noindex_groups: v } })} />
          </CardContent>
        </Card>
      )}
    </div>
  );
}

export default function Settings() {
  const { params, setParam } = useApp();
  const { settings: s, meta, loading, error, update, save, saving, dirty, reset, reload } = useSettings();
  const tab = params.get('tab') ?? 'general';
  if (error) return <ErrorState error={error} onRetry={reload} />;
  if (loading || !s || !meta) return <Skeleton className="h-96" />;
  return (
    <div>
      <PageHeader icon={<SettingsIcon />} title={__('SEO Settings', 'rankcraft-seo')} />
      <Tabs value={tab} onValueChange={(v) => setParam('tab', v)}>
        <TabsList section>
          <TabsTrigger value="general">{__('General', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="advanced">{__('Advanced', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="performance">{__('Performance', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="breadcrumbs">{__('Breadcrumbs', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="webmaster">{__('Webmaster Tools', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="roles">{__('Role Manager', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="indexing">{__('Instant Indexing', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="llms">llms.txt</TabsTrigger>
          <TabsTrigger value="links">{__('Links & community', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="other">{__('Other', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>
        <TabsContent value="general" className="max-w-3xl"><General s={s} update={update} /></TabsContent>
        <TabsContent value="advanced" className="max-w-3xl"><Advanced s={s} update={update} /></TabsContent>
        <TabsContent value="performance" className="max-w-3xl"><Performance s={s} update={update} /></TabsContent>
        <TabsContent value="breadcrumbs"><Breadcrumbs s={s} update={update} /></TabsContent>
        <TabsContent value="webmaster" className="max-w-3xl"><Webmaster s={s} update={update} /></TabsContent>
        <TabsContent value="roles" className="max-w-3xl"><Roles s={s} meta={meta} update={update} /></TabsContent>
        <TabsContent value="indexing" className="max-w-3xl"><Indexing s={s} meta={meta} update={update} /></TabsContent>
        <TabsContent value="llms" className="max-w-3xl"><Llms s={s} meta={meta} update={update} /></TabsContent>
        <TabsContent value="links" className="max-w-3xl"><LinksAndCommunity s={s} update={update} /></TabsContent>
        <TabsContent value="other" className="max-w-3xl"><Other s={s} update={update} /></TabsContent>
      </Tabs>
      <SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} />
    </div>
  );
}
