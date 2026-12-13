import React, { useState } from 'react';
import { ExternalLink, Map, RefreshCw } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useFetch, useSettings } from '../hooks';
import { SaveBar } from '../layout';
import { api } from '@/lib/api';
import { registry } from '@/lib/registry';
import { relativeTime } from '@/lib/utils';
import { Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, Skeleton, Textarea, Table } from '@/components/ui/primitives';
import { SwitchRow } from '@/components/ui/radix';
import { ErrorState, Notice, PageHeader } from '@/components/common';
import { LockedItem } from '@/components/pro';
import { toast } from '@/components/toast';

interface Status {
  enabled: boolean; index_url: string; total_urls: number; last_generated: number; blog_public: boolean; physical_file: boolean; pretty_permalinks: boolean;
  providers: { name: string; label: string; count: number; url: string; pages: number; tier: string }[];
}

export default function Sitemap() {
  const status = useFetch<Status>('sitemap');
  const { settings: s, meta, loading, error, update, save, saving, dirty, reset, reload } = useSettings();
  const [regen, setRegen] = useState(false);
  const Advanced = registry.page('sitemap.advanced');

  const regenerate = async () => {
    setRegen(true);
    try {
      const res = await api.post<Status>('sitemap/regenerate');
      status.setData(res);
      toast.success(__('Sitemap cache cleared and rebuilt on next request.', 'rankcraft-seo'));
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setRegen(false);
    }
  };

  const onSave = async () => {
    await save();
    status.reload();
  };

  if (error) return <ErrorState error={error} onRetry={reload} />;
  const st = status.data;

  return (
    <div>
      <PageHeader
        icon={<Map />}
        title={__('Sitemap', 'rankcraft-seo')}
        description={__('XML sitemaps help search engines discover your content. Submit the index URL in Google Search Console and Bing Webmaster Tools.', 'rankcraft-seo')}
        actions={<Button variant="outline" onClick={regenerate} loading={regen} disabled={!st?.enabled}><RefreshCw />{__('Regenerate', 'rankcraft-seo')}</Button>}
      />

      {st && !st.blog_public && <Notice tone="error" className="mb-4">{__('Search engines are discouraged from indexing this site (Settings → Reading). The sitemap is still generated but will not be used.', 'rankcraft-seo')}</Notice>}
      {st?.physical_file && <Notice tone="warning" className="mb-4">{__('A physical sitemap file exists in your site root. Delete it so the dynamic sitemap can be served.', 'rankcraft-seo')}</Notice>}

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader className="flex-row items-center justify-between">
            <div>
              <CardTitle>{__('Sitemap index', 'rankcraft-seo')}</CardTitle>
              {st && <CardDescription>{sprintf(/* translators: 1: urls, 2: last regenerated */ __('%1$d URLs · last regenerated %2$s', 'rankcraft-seo'), st.total_urls, st.last_generated ? relativeTime(st.last_generated) : __('automatically on change', 'rankcraft-seo'))}</CardDescription>}
            </div>
            {st && (st.enabled ? <Badge variant="success">{__('Active', 'rankcraft-seo')}</Badge> : <Badge>{__('Disabled', 'rankcraft-seo')}</Badge>)}
          </CardHeader>
          <CardContent>
            {status.loading && !st ? <Skeleton className="h-40" /> : st && st.enabled ? (
              <>
                <a href={st.index_url} target="_blank" rel="noopener noreferrer" className="mb-4 flex items-center gap-2 rounded-lg border border-neutral-100 bg-neutral-100 px-3 py-2 text-sm font-medium text-neutral-950 hover:underline">
                  {st.index_url}<ExternalLink className="size-3.5" />
                </a>
                <Table>
                  <thead><tr><th className="py-2">{__('Sitemap', 'rankcraft-seo')}</th><th className="py-2">{__('URLs', 'rankcraft-seo')}</th><th className="py-2">{__('Files', 'rankcraft-seo')}</th><th /></tr></thead>
                  <tbody>
                    {st.providers.map((p) => (
                      <tr key={p.name} className="">
                        <td className="py-2.5 font-medium text-gray-900">{p.label}{p.tier === 'pro' && <Badge variant="brand" className="ml-2">Pro</Badge>}</td>
                        <td className="py-2.5">{p.count}</td>
                        <td className="py-2.5">{p.pages || 0}</td>
                        <td className="py-2.5 text-right">{p.count > 0 && <a href={p.url} target="_blank" rel="noopener noreferrer" className="text-neutral-900 hover:underline">{__('View', 'rankcraft-seo')}</a>}</td>
                      </tr>
                    ))}
                  </tbody>
                </Table>
              </>
            ) : (
              <p className="text-sm text-gray-500">{__('The RankCraft SEO sitemap is turned off. WordPress’ built-in sitemap (/wp-sitemap.xml) is used instead.', 'rankcraft-seo')}</p>
            )}
          </CardContent>
        </Card>

        {Advanced ? <Advanced /> : (
          <Card>
            <CardHeader><CardTitle>{__('Advanced sitemaps', 'rankcraft-seo')}</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              <LockedItem label={__('Video sitemap', 'rankcraft-seo')} description={__('Help Google find videos embedded in your content.', 'rankcraft-seo')} />
              <LockedItem label={__('News sitemap', 'rankcraft-seo')} description={__('Google News sitemap for articles published in the last 48 hours.', 'rankcraft-seo')} />
              <LockedItem label={__('Per post type rules', 'rankcraft-seo')} description={__('Priorities, change frequencies and conditional exclusions per content type.', 'rankcraft-seo')} />
            </CardContent>
          </Card>
        )}
        <Card>
          <CardHeader><CardTitle>{__('HTML sitemap', 'rankcraft-seo')}</CardTitle><CardDescription>{__('A visitor-facing list of your content. Add this shortcode to any page:', 'rankcraft-seo')}</CardDescription></CardHeader>
          <CardContent className="space-y-1 text-sm">
            <code className="block rounded bg-gray-100 px-2 py-1">[rankcraft_html_sitemap]</code>
            <p className="text-xs text-gray-500">{__('Optional attributes: post_types="post,page" taxonomies="category" limit="200". Uses the same inclusion rules as the XML sitemap.', 'rankcraft-seo')}</p>
          </CardContent>
        </Card>
      </div>

      {loading || !s || !meta ? <Skeleton className="mt-4 h-64" /> : (
        <div className="mt-4 grid gap-4 lg:grid-cols-2">
          <Card>
            <CardHeader><CardTitle>{__('Sitemap settings', 'rankcraft-seo')}</CardTitle></CardHeader>
            <CardContent className="divide-y divide-gray-100">
              <SwitchRow id="sm-enabled" label={__('Enable XML sitemap', 'rankcraft-seo')} checked={s.sitemap.enabled} onChange={(v) => update({ sitemap: { enabled: v } })} />
              <SwitchRow id="sm-images" label={__('Include images', 'rankcraft-seo')} help={__('Featured images and images in content (same domain).', 'rankcraft-seo')} checked={s.sitemap.include_images} onChange={(v) => update({ sitemap: { include_images: v } })} />
              <SwitchRow id="sm-authors" label={__('Author sitemap', 'rankcraft-seo')} checked={s.sitemap.authors} onChange={(v) => update({ sitemap: { authors: v } })} />
              <div className="grid gap-4 py-3 sm:grid-cols-2">
                <Field label={__('Links per sitemap', 'rankcraft-seo')} htmlFor="sm-per" help={__('10–50,000. Lower values are faster to generate.', 'rankcraft-seo')}><Input id="sm-per" type="number" min={10} max={50000} value={s.sitemap.links_per_sitemap} onChange={(e) => update({ sitemap: { links_per_sitemap: Number(e.target.value) } })} /></Field>
                <Field label={__('Cache lifetime (hours)', 'rankcraft-seo')} htmlFor="sm-cache" help={__('0 disables caching. Cache is cleared whenever content changes.', 'rankcraft-seo')}><Input id="sm-cache" type="number" min={0} value={s.sitemap.cache_hours} onChange={(e) => update({ sitemap: { cache_hours: Number(e.target.value) } })} /></Field>
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle>{__('Included content', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Noindexed types and items are always excluded.', 'rankcraft-seo')}</CardDescription></CardHeader>
            <CardContent className="divide-y divide-gray-100">
              {meta.post_types.map((p) => (
                <SwitchRow key={p.name} id={`sm-pt-${p.name}`} label={p.label} checked={Boolean(s.post_types[p.name]?.sitemap)} disabled={Boolean(s.post_types[p.name]?.noindex)} help={s.post_types[p.name]?.noindex ? __('Set to noindex in Titles & Meta', 'rankcraft-seo') : undefined} onChange={(v) => update({ post_types: { [p.name]: { sitemap: v } } })} />
              ))}
              {meta.taxonomies.map((t) => (
                <SwitchRow key={t.name} id={`sm-tax-${t.name}`} label={t.label} checked={Boolean(s.taxonomies[t.name]?.sitemap)} disabled={Boolean(s.taxonomies[t.name]?.noindex)} onChange={(v) => update({ taxonomies: { [t.name]: { sitemap: v } } })} />
              ))}
            </CardContent>
          </Card>
          <Card className="lg:col-span-2">
            <CardHeader><CardTitle>{__('Exclusions', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Comma-separated IDs. You can also exclude a single item from its editor panel.', 'rankcraft-seo')}</CardDescription></CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-2">
              <Field label={__('Exclude posts / pages (IDs)', 'rankcraft-seo')} htmlFor="sm-ex-posts"><Textarea id="sm-ex-posts" rows={2} value={s.sitemap.exclude_posts} placeholder="12, 48, 103" onChange={(e) => update({ sitemap: { exclude_posts: e.target.value } })} /></Field>
              <Field label={__('Exclude terms (IDs)', 'rankcraft-seo')} htmlFor="sm-ex-terms"><Textarea id="sm-ex-terms" rows={2} value={s.sitemap.exclude_terms} placeholder="5, 9" onChange={(e) => update({ sitemap: { exclude_terms: e.target.value } })} /></Field>
            </CardContent>
          </Card>
        </div>
      )}
      <SaveBar dirty={dirty} saving={saving} onSave={onSave} onReset={reset} />
    </div>
  );
}
