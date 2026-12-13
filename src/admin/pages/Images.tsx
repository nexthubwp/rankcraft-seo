import React, { useState } from 'react';
import { Check, Image as ImageIcon, Search, Wand2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useDebounced, useFetch, useSettings } from '../hooks';
import { SaveBar } from '../layout';
import { api } from '@/lib/api';
import { registry } from '@/lib/registry';
import { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, Progress, Select, Skeleton } from '@/components/ui/primitives';
import { SwitchRow } from '@/components/ui/radix';
import { EmptyState, ErrorState, PageHeader, Pagination, StatCard } from '@/components/common';
import { LockedItem } from '@/components/pro';
import { toast } from '@/components/toast';

interface Stats { total: number; missing_alt: number; missing_title: number; alt_coverage: number; auto_alt: boolean }
interface Item { id: number; title: string; alt: string; thumb: string; url: string; filename: string; parent: { id: number; title: string; edit: string } | null; suggested: string; edit: string }

function ImageRow({ item, onSaved }: { item: Item; onSaved: () => void }) {
  const [alt, setAlt] = useState(item.alt);
  const [saving, setSaving] = useState(false);
  const save = async (value = alt) => {
    setSaving(true);
    try {
      await api.post(`images/${item.id}`, { alt: value });
      setAlt(value);
      toast.success(__('ALT text saved.', 'rankcraft-seo'));
      onSaved();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSaving(false);
    }
  };
  return (
    <li className="flex flex-wrap items-center gap-4 py-3">
      <img src={item.thumb || item.url} alt="" className="size-14 shrink-0 rounded-md border border-gray-200 object-cover" loading="lazy" />
      <div className="min-w-[180px] flex-1">
        <p className="truncate text-sm font-medium text-gray-900">{item.title || item.filename}</p>
        <p className="truncate text-xs text-gray-500">{item.filename}{item.parent ? ` · ${__('in', 'rankcraft-seo')} ${item.parent.title}` : ''}</p>
      </div>
      <div className="flex min-w-[320px] flex-[2] items-center gap-2">
        <Input value={alt} placeholder={item.suggested} onChange={(e) => setAlt(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && save()} aria-label={sprintf(/* translators: %s: file */ __('ALT text for %s', 'rankcraft-seo'), item.filename)} />
        {!alt && item.suggested && (
          <Button variant="ghost" size="icon" title={__('Use suggestion', 'rankcraft-seo')} aria-label={__('Use suggestion', 'rankcraft-seo')} onClick={() => setAlt(item.suggested)}><Wand2 /></Button>
        )}
        <Button size="sm" onClick={() => save()} loading={saving} disabled={alt === item.alt}><Check />{__('Save', 'rankcraft-seo')}</Button>
      </div>
    </li>
  );
}

export default function Images() {
  const stats = useFetch<Stats>('images/stats');
  const [filter, setFilter] = useState('missing_alt');
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const dq = useDebounced(q);
  const list = useFetch<{ items: Item[]; total: number; pages: number }>('images', { filter, page, per_page: 20, search: dq });
  const { settings: s, update, save, saving, dirty, reset } = useSettings();
  const Advanced = registry.page('images.advanced');
  const Tools = registry.page('images.tools');

  const refresh = () => {
    stats.reload();
  };

  return (
    <div>
      <PageHeader icon={<ImageIcon />} title={__('Image SEO', 'rankcraft-seo')} description={__('ALT text describes images for screen readers and image search. Find images without it and fix them here.', 'rankcraft-seo')} />

      {stats.error ? <ErrorState error={stats.error} onRetry={stats.reload} /> : null}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label={__('Images in library', 'rankcraft-seo')} value={stats.data?.total ?? '–'} icon={<ImageIcon />} />
        <StatCard label={__('Missing ALT text', 'rankcraft-seo')} value={stats.data?.missing_alt ?? '–'} icon={<ImageIcon />} tone={stats.data?.missing_alt ? 'red' : 'green'} />
        <StatCard label={__('Missing title', 'rankcraft-seo')} value={stats.data?.missing_title ?? '–'} icon={<ImageIcon />} tone="amber" />
        <StatCard label={__('ALT coverage', 'rankcraft-seo')} value={stats.data ? `${stats.data.alt_coverage}%` : '–'} icon={<Check />} tone="green" footer={stats.data ? <Progress value={stats.data.alt_coverage} tone={stats.data.alt_coverage >= 90 ? 'good' : stats.data.alt_coverage >= 60 ? 'ok' : 'poor'} /> : undefined} />
      </div>

      <div className="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
        <Card>
          <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 p-4">
            <div className="relative min-w-[200px] flex-1">
              <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
              <Input value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} placeholder={__('Search images…', 'rankcraft-seo')} className="pl-9" aria-label={__('Search images', 'rankcraft-seo')} />
            </div>
            <Select value={filter} onChange={(e) => { setFilter(e.target.value); setPage(1); }} className="w-auto" aria-label={__('Filter', 'rankcraft-seo')}>
              <option value="missing_alt">{__('Missing ALT', 'rankcraft-seo')}</option>
              <option value="missing_title">{__('Missing title', 'rankcraft-seo')}</option>
              <option value="all">{__('All images', 'rankcraft-seo')}</option>
            </Select>
          </div>
          <CardContent className="pt-1">
            {list.error ? <ErrorState error={list.error} onRetry={list.reload} /> : list.loading && !list.data ? (
              <div className="space-y-3 pt-3"><Skeleton className="h-14" /><Skeleton className="h-14" /><Skeleton className="h-14" /></div>
            ) : list.data && list.data.items.length ? (
              <ul className="divide-y divide-gray-100">
                {list.data.items.map((i) => <ImageRow key={i.id} item={i} onSaved={refresh} />)}
              </ul>
            ) : (
              <EmptyState icon={<Check />} title={filter === 'missing_alt' ? __('Every image has ALT text', 'rankcraft-seo') : __('No images found', 'rankcraft-seo')} />
            )}
          </CardContent>
          {list.data && <div className="border-t border-gray-100 px-5 py-3"><Pagination page={page} pages={list.data.pages} total={list.data.total} onChange={setPage} /></div>}
        </Card>

        <div className="space-y-4">
          <Card>
            <CardHeader><CardTitle>{__('Automatic ALT fallback', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Adds ALT text on the frontend when an image has none. Your media library is not changed.', 'rankcraft-seo')}</CardDescription></CardHeader>
            <CardContent>
              {s ? (
                <>
                  <SwitchRow id="img-auto" label={__('Add missing ALT attributes', 'rankcraft-seo')} checked={s.images.auto_alt} onChange={(v) => update({ images: { auto_alt: v } })} />
                  <Field label={__('ALT template', 'rankcraft-seo')} htmlFor="img-tpl" help={<>{__('Variables:', 'rankcraft-seo')} <code>%%filename%%</code> <code>%%image_title%%</code> <code>%%title%%</code> <code>%%sitename%%</code></>}>
                    <Input id="img-tpl" value={s.images.alt_template} onChange={(e) => update({ images: { alt_template: e.target.value } })} disabled={!s.images.auto_alt} />
                  </Field>
                  <SwitchRow id="img-title" label={__('Set title from filename on upload', 'rankcraft-seo')} checked={s.images.auto_title} onChange={(v) => update({ images: { auto_title: v } })} />
                </>
              ) : <Skeleton className="h-32" />}
            </CardContent>
          </Card>
          {Advanced ? <Advanced /> : (
            <Card>
              <CardHeader><CardTitle>{__('Advanced Image SEO', 'rankcraft-seo')}</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                <LockedItem label={__('Bulk ALT editing', 'rankcraft-seo')} description={__('Update ALT text for hundreds of images at once.', 'rankcraft-seo')} />
                <LockedItem label={__('AI ALT generation', 'rankcraft-seo')} description={__('Describe images automatically with your configured AI provider.', 'rankcraft-seo')} />
                <LockedItem label={__('Missing ALT reports', 'rankcraft-seo')} description={__('Scheduled reports of images missing ALT text across all content.', 'rankcraft-seo')} />
              </CardContent>
            </Card>
          )}
        </div>
      </div>
      {Tools && <div className="mt-6"><Tools /></div>}
      {dirty && <SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} />}
    </div>
  );
}
