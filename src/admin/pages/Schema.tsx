import React, { useState } from 'react';
import { Braces, CheckCircle2, Copy, ExternalLink, Search } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { useApp } from '../context';
import { useDebounced, useFetch } from '../hooks';
import { registry } from '@/lib/registry';
import { Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, LinkButton, Skeleton } from '@/components/ui/primitives';
import { ErrorState, Notice, PageHeader } from '@/components/common';
import { LockedItem } from '@/components/pro';
import { toast } from '@/components/toast';

interface Preview { jsonld: unknown; types: string[]; validation: { errors: string[]; warnings: string[] }; test_url: string }
interface Hit { id: number; title: string; subtype: string }

const PRO_TYPES = ['Product', 'SoftwareApplication', 'LocalBusiness', 'Restaurant', 'Service', 'Event', 'Course', 'Book', 'Recipe', 'VideoObject', 'JobPosting', 'FAQPage', 'HowTo', 'Review', 'ItemList', 'ProfilePage', __('Custom schema', 'rankcraft-seo')];

export default function Schema() {
  const { data, navigate } = useApp();
  const [target, setTarget] = useState<{ id: number; title: string }>({ id: 0, title: __('Homepage', 'rankcraft-seo') });
  const [q, setQ] = useState('');
  const dq = useDebounced(q, 300);
  const hits = useFetch<Hit[]>(dq.length > 1 ? data.wpRestUrl + 'wp/v2/search' : null, { search: dq, type: 'post', per_page: 6 });
  const preview = useFetch<Preview>('schema/preview', { post_id: target.id });
  const Builder = registry.page('schema.builder');

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(JSON.stringify(preview.data?.jsonld, null, 2));
      toast.success(__('JSON-LD copied.', 'rankcraft-seo'));
    } catch {
      toast.error(__('Copy failed — select the code and copy manually.', 'rankcraft-seo'));
    }
  };

  return (
    <div>
      <PageHeader icon={<Braces />} title={__('Schema', 'rankcraft-seo')} description={__('RankCraft SEO outputs one connected JSON-LD graph per page: WebSite, WebPage, Organization or Person, Article/BlogPosting and BreadcrumbList.', 'rankcraft-seo')} />

      <div className="grid gap-4 lg:grid-cols-[340px_1fr]">
        <div className="space-y-4">
          <Card>
            <CardHeader><CardTitle>{__('Basic schema (active)', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Configured from your site settings — no setup per post required.', 'rankcraft-seo')}</CardDescription></CardHeader>
            <CardContent className="space-y-2">
              {['WebSite', 'WebPage', 'Organization / Person', 'Article / BlogPosting', 'BreadcrumbList'].map((t) => (
                <div key={t} className="flex items-center gap-2 text-sm"><CheckCircle2 className="size-4 text-neutral-900" />{t}</div>
              ))}
              <div className="flex flex-wrap gap-2 pt-2">
                <Button size="sm" variant="outline" onClick={() => navigate('titles?tab=global')}>{__('Knowledge graph settings', 'rankcraft-seo')}</Button>
                <Button size="sm" variant="ghost" onClick={() => navigate('titles?tab=pt-post')}>{__('Default type per post type', 'rankcraft-seo')}</Button>
              </div>
            </CardContent>
          </Card>
          {!Builder && (
            <Card>
              <CardHeader><CardTitle>{__('Advanced Schema Builder', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Templates, conditions, multiple schemas per page and custom properties.', 'rankcraft-seo')}</CardDescription></CardHeader>
              <CardContent className="space-y-2">
                <div className="flex flex-wrap gap-1.5 pb-2">
                  {PRO_TYPES.map((t) => <Badge key={t} className="text-gray-500">{t}</Badge>)}
                </div>
                <LockedItem label={__('Open Schema Builder', 'rankcraft-seo')} description={__('Build Product, FAQ, HowTo, Event, Recipe, LocalBusiness and custom schema with a visual builder, display conditions and validation.', 'rankcraft-seo')} />
              </CardContent>
            </Card>
          )}
        </div>

        <Card>
          <CardHeader className="flex-row flex-wrap items-start justify-between gap-3">
            <div>
              <CardTitle>{__('JSON-LD preview', 'rankcraft-seo')}</CardTitle>
              <CardDescription>{__('Exactly what is printed on the page.', 'rankcraft-seo')} — <b>{target.title}</b></CardDescription>
            </div>
            <div className="relative w-72">
              <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
              <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={__('Preview another page…', 'rankcraft-seo')} className="pl-9" aria-label={__('Choose content to preview', 'rankcraft-seo')} />
              {dq.length > 1 && hits.data && hits.data.length > 0 && (
                <ul className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg">
                  <li><button type="button" className="w-full cursor-pointer border-0 bg-white px-3 py-2 text-left text-sm hover:bg-neutral-100" onClick={() => { setTarget({ id: 0, title: __('Homepage', 'rankcraft-seo') }); setQ(''); }}>{__('Homepage', 'rankcraft-seo')}</button></li>
                  {hits.data.map((h) => (
                    <li key={h.id}><button type="button" className="w-full cursor-pointer truncate border-0 bg-white px-3 py-2 text-left text-sm hover:bg-neutral-100" onClick={() => { setTarget({ id: h.id, title: h.title }); setQ(''); }} dangerouslySetInnerHTML={{ __html: h.title }} /></li>
                  ))}
                </ul>
              )}
            </div>
          </CardHeader>
          <CardContent className="space-y-3">
            {preview.error ? <ErrorState error={preview.error} onRetry={preview.reload} /> : null}
            {preview.loading && <Skeleton className="h-80" />}
            {preview.data && !preview.loading && (
              <>
                <div className="flex flex-wrap items-center gap-1.5">
                  {preview.data.types.map((t) => <Badge key={t} variant="brand">{t}</Badge>)}
                </div>
                {preview.data.validation.errors.length === 0 ? (
                  <Notice tone="success">{__('No structural errors found.', 'rankcraft-seo')}</Notice>
                ) : (
                  <Notice tone="error"><ul className="list-disc pl-4">{preview.data.validation.errors.map((e) => <li key={e}>{e}</li>)}</ul></Notice>
                )}
                {preview.data.validation.warnings.length > 0 && <Notice tone="warning"><ul className="list-disc pl-4">{preview.data.validation.warnings.map((e) => <li key={e}>{e}</li>)}</ul></Notice>}
                <pre className="max-h-[520px] overflow-auto rounded-lg bg-gray-900 p-4 text-xs leading-relaxed text-gray-100">{JSON.stringify(preview.data.jsonld, null, 2)}</pre>
                <div className="flex flex-wrap gap-2">
                  <Button size="sm" variant="outline" onClick={copy}><Copy />{__('Copy', 'rankcraft-seo')}</Button>
                  <LinkButton size="sm" variant="outline" href={preview.data.test_url} target="_blank" rel="noopener noreferrer"><ExternalLink />{__('Open Schema.org validator', 'rankcraft-seo')}</LinkButton>
                </div>
                <p className="text-xs text-gray-500">{__('The validator opens in a new tab; paste the copied code there. RankCraft SEO does not send your content anywhere.', 'rankcraft-seo')}</p>
              </>
            )}
          </CardContent>
        </Card>
      </div>
      {Builder && <div className="mt-4"><Builder /></div>}
    </div>
  );
}
