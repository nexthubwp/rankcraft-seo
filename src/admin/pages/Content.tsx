import React, { useMemo, useState } from 'react';
import { ExternalLink, FileSearch, FileText, MoreHorizontal, Pencil, RefreshCw, Search } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useDebounced, useFetch } from '../hooks';
import { api } from '@/lib/api';
import { cn } from '@/lib/utils';
import { Badge, Button, Card, Field, Input, Select, Skeleton, Table } from '@/components/ui/primitives';
import { Checkbox, Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle, DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/radix';
import { EmptyState, ErrorState, PageHeader, Pagination, ScorePill } from '@/components/common';
import { LengthMeter } from '@/components/seo';
import { LockedItem } from '@/components/pro';
import { toast } from '@/components/toast';
import { registry } from '@/lib/registry';

interface Row {
  id: number; title: string; type: string; type_label: string; status: string; date: string; url: string; edit: string;
  score: number; keyword: string; seo_title: string; description: string; noindex: string; nofollow: boolean; sitemap_exclude: boolean; can_edit: boolean;
  links?: { internal: number; external: number; incoming: number } | null;
  perf?: { clicks: number; impressions: number; position: number } | null;
}
interface ListResponse { items: Row[]; total: number; pages: number; post_types: { value: string; label: string }[] }

function QuickEdit({ row, onClose, onSaved }: { row: Row; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState({ title: row.seo_title, description: row.description, focus_keyword: row.keyword, noindex: row.noindex, canonical: '' });
  const [saving, setSaving] = useState(false);
  const save = async () => {
    setSaving(true);
    try {
      const res = await api.post<{ score: number }>(`content/${row.id}`, { meta: form });
      toast.success(sprintf(/* translators: %d: score */ __('Saved. New SEO score: %d/100', 'rankcraft-seo'), res.score));
      onSaved();
      onClose();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSaving(false);
    }
  };
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogTitle>{__('Quick edit SEO', 'rankcraft-seo')}</DialogTitle>
        <DialogDescription className="truncate">{row.title}</DialogDescription>
        <div className="mt-4 space-y-4">
          <Field label={__('Focus keyword', 'rankcraft-seo')} htmlFor="qe-kw">
            <Input id="qe-kw" value={form.focus_keyword} onChange={(e) => setForm({ ...form, focus_keyword: e.target.value })} />
          </Field>
          <Field label={__('SEO title', 'rankcraft-seo')} htmlFor="qe-title" help={__('Leave empty to use the post type template. Variables like %%title%% work here.', 'rankcraft-seo')}>
            <Input id="qe-title" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            <LengthMeter length={form.title.length} min={30} max={60} />
          </Field>
          <Field label={__('Meta description', 'rankcraft-seo')} htmlFor="qe-desc">
            <textarea id="qe-desc" rows={3} className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-neutral-500 focus:outline-none focus:ring-2 focus:ring-neutral-100" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
            <LengthMeter length={form.description.length} min={120} max={160} />
          </Field>
          <Field label={__('Robots', 'rankcraft-seo')} htmlFor="qe-robots">
            <Select id="qe-robots" value={form.noindex} onChange={(e) => setForm({ ...form, noindex: e.target.value })}>
              <option value="">{__('Default for this post type', 'rankcraft-seo')}</option>
              <option value="0">{__('Index', 'rankcraft-seo')}</option>
              <option value="1">{__('Noindex', 'rankcraft-seo')}</option>
            </Select>
          </Field>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>{__('Cancel', 'rankcraft-seo')}</Button>
          <Button onClick={save} loading={saving}>{__('Save', 'rankcraft-seo')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

const STATUS_FILTERS: { value: string; label: string }[] = [
  { value: '', label: __('All', 'rankcraft-seo') },
  { value: 'good', label: __('Good (80+)', 'rankcraft-seo') },
  { value: 'ok', label: __('Needs work (50–79)', 'rankcraft-seo') },
  { value: 'poor', label: __('Poor (<50)', 'rankcraft-seo') },
  { value: 'unscored', label: __('Not analyzed', 'rankcraft-seo') },
  { value: 'no_keyword', label: __('No focus keyword', 'rankcraft-seo') },
  { value: 'no_description', label: __('No meta description', 'rankcraft-seo') },
  { value: 'noindex', label: __('Noindex', 'rankcraft-seo') },
];

export default function Content() {
  const { params, setParam, navigate, data: app } = useApp();
  const [search, setSearch] = useState('');
  const dsearch = useDebounced(search);
  const [postType, setPostType] = useState(params.get('post_type') ?? 'any');
  const status = params.get('status') ?? '';
  const [page, setPage] = useState(1);
  const [orderby, setOrderby] = useState('date');
  const [selected, setSelected] = useState<number[]>([]);
  const [editing, setEditing] = useState<Row | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const BulkEditor = registry.page('content.bulk-edit');

  const query = useMemo(() => ({ page, per_page: 20, search: dsearch, post_type: postType, status, orderby, order: orderby === 'title' ? 'asc' : 'desc' }), [page, dsearch, postType, status, orderby]);
  const { data, error, loading, reload } = useFetch<ListResponse>('content', query);

  const allSelected = data && data.items.length > 0 && data.items.every((r) => selected.includes(r.id));
  const toggleAll = () => setSelected(allSelected ? [] : data?.items.filter((r) => r.can_edit).map((r) => r.id) ?? []);
  const hasLinks = !!data?.items.some((r) => r.links !== undefined);
  const hasPerf = !!data?.items.some((r) => r.perf !== undefined);

  const bulk = async (action: string, ids = selected) => {
    if (!ids.length) return;
    setBusy(action);
    try {
      // Server caps a request at 100 items; process in chunks.
      for (let i = 0; i < ids.length; i += 25) {
        await api.post('content/bulk', { ids: ids.slice(i, i + 25), action });
      }
      toast.success(sprintf(/* translators: %d: count */ __('Updated %d items.', 'rankcraft-seo'), ids.length));
      setSelected([]);
      reload();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <div>
      <PageHeader icon={<FileText />} title={__('Content SEO', 'rankcraft-seo')} description={__('Review SEO scores, focus keywords and indexing for all your content.', 'rankcraft-seo')} />

      <Card>
        <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 p-4">
          <div className="relative min-w-[220px] flex-1">
            <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
            <Input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder={__('Search content…', 'rankcraft-seo')} className="pl-9" aria-label={__('Search content', 'rankcraft-seo')} />
          </div>
          <Select value={postType} onChange={(e) => { setPostType(e.target.value); setPage(1); }} className="w-auto" aria-label={__('Content type', 'rankcraft-seo')}>
            <option value="any">{__('All types', 'rankcraft-seo')}</option>
            {data?.post_types.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
          </Select>
          <Select value={status} onChange={(e) => { setParam('status', e.target.value); setPage(1); }} className="w-auto" aria-label={__('SEO status', 'rankcraft-seo')}>
            {[...STATUS_FILTERS, ...Object.entries((app.contentFilters ?? {}) as Record<string, string>).map(([value, label]) => ({ value, label }))].map((f) => <option key={f.value} value={f.value}>{f.label}</option>)}
          </Select>
          <Select value={orderby} onChange={(e) => setOrderby(e.target.value)} className="w-auto" aria-label={__('Sort by', 'rankcraft-seo')}>
            <option value="date">{__('Newest', 'rankcraft-seo')}</option>
            <option value="modified">{__('Recently modified', 'rankcraft-seo')}</option>
            <option value="title">{__('Title', 'rankcraft-seo')}</option>
            <option value="score">{__('Highest score', 'rankcraft-seo')}</option>
          </Select>
        </div>

        {selected.length > 0 && (
          <div className="flex flex-wrap items-center gap-2 border-b border-neutral-100 bg-neutral-100 px-4 py-2.5 text-sm">
            <span className="mr-2 font-medium text-neutral-950">{sprintf(/* translators: %d: count */ __('%d selected', 'rankcraft-seo'), selected.length)}</span>
            <Button size="sm" variant="outline" loading={busy === 'analyze'} onClick={() => bulk('analyze')}><RefreshCw />{__('Re-analyze', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="outline" loading={busy === 'noindex'} onClick={() => bulk('noindex')}>{__('Set noindex', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="outline" loading={busy === 'index'} onClick={() => bulk('index')}>{__('Set index', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="outline" loading={busy === 'default_index'} onClick={() => bulk('default_index')}>{__('Reset robots', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="outline" loading={busy === 'sitemap_exclude'} onClick={() => bulk('sitemap_exclude')}>{__('Exclude from sitemap', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="outline" loading={busy === 'sitemap_include'} onClick={() => bulk('sitemap_include')}>{__('Include in sitemap', 'rankcraft-seo')}</Button>
            <Button size="sm" variant="ghost" onClick={() => setSelected([])}>{__('Clear', 'rankcraft-seo')}</Button>
          </div>
        )}

        {error ? (
          <div className="p-4"><ErrorState error={error} onRetry={reload} /></div>
        ) : (
          <div className="overflow-x-auto">
            <Table>
              <thead>
                <tr>
                  <th className="w-10 px-4 py-3"><Checkbox checked={allSelected ? true : selected.length ? 'indeterminate' : false} onCheckedChange={toggleAll} aria-label={__('Select all', 'rankcraft-seo')} /></th>
                  <th className="px-2 py-3">{__('Title', 'rankcraft-seo')}</th>
                  <th className="px-2 py-3">{__('Focus keyword', 'rankcraft-seo')}</th>
                  <th className="px-2 py-3">{__('SEO score', 'rankcraft-seo')}</th>
                  <th className="px-2 py-3">{__('Meta', 'rankcraft-seo')}</th>
                  <th className="px-2 py-3">{__('Indexing', 'rankcraft-seo')}</th>
                  {hasPerf && <th className="px-2 py-3" title={__('Search Console, last 28 days', 'rankcraft-seo')}>{__('Search (28 d)', 'rankcraft-seo')}</th>}
                  {hasLinks && <th className="px-2 py-3" title={__('Internal / external links out · incoming internal links', 'rankcraft-seo')}>{__('Links', 'rankcraft-seo')}</th>}
                  <th className="w-12 px-4 py-3"><span className="sr-only">{__('Actions', 'rankcraft-seo')}</span></th>
                </tr>
              </thead>
              <tbody>
                {loading && !data
                  ? Array.from({ length: 6 }).map((_, i) => (
                      <tr key={i} className=""><td colSpan={7} className="px-4 py-3"><Skeleton className="h-6" /></td></tr>
                    ))
                  : data?.items.map((r) => (
                      <tr key={r.id} className={cn(selected.includes(r.id) && 'bg-neutral-100/40')}>
                        <td className="px-4 py-3"><Checkbox disabled={!r.can_edit} checked={selected.includes(r.id)} onCheckedChange={(v) => setSelected((s) => (v ? [...s, r.id] : s.filter((x) => x !== r.id)))} aria-label={sprintf(/* translators: %s: title */ __('Select %s', 'rankcraft-seo'), r.title)} /></td>
                        <td className="max-w-[340px] px-2 py-3">
                          <a href={r.edit} className="block truncate font-medium text-gray-900 hover:text-neutral-900">{r.title || __('(no title)', 'rankcraft-seo')}</a>
                          <div className="mt-0.5 flex items-center gap-1.5 text-xs text-gray-500">
                            <span>{r.type_label}</span>
                            {r.status !== 'publish' && <Badge className="py-0">{r.status}</Badge>}
                          </div>
                        </td>
                        <td className="px-2 py-3">{r.keyword ? <span className="text-gray-800">{r.keyword}</span> : <span className="text-xs text-gray-400">{__('Not set', 'rankcraft-seo')}</span>}</td>
                        <td className="px-2 py-3"><ScorePill score={r.score} /></td>
                        <td className="px-2 py-3">
                          <div className="flex gap-1">
                            <Badge variant={r.seo_title ? 'success' : 'default'} title={r.seo_title || __('Using template', 'rankcraft-seo')}>{__('Title', 'rankcraft-seo')}</Badge>
                            <Badge variant={r.description ? 'success' : 'warning'} title={r.description || __('Using template', 'rankcraft-seo')}>{__('Desc', 'rankcraft-seo')}</Badge>
                          </div>
                        </td>
                        <td className="px-2 py-3">
                          <div className="flex flex-wrap gap-1">
                            {r.noindex === '1' ? <Badge variant="danger">noindex</Badge> : r.noindex === '0' ? <Badge variant="success">index</Badge> : <Badge>{__('default', 'rankcraft-seo')}</Badge>}
                            {r.nofollow && <Badge variant="warning">nofollow</Badge>}
                            {r.sitemap_exclude && <Badge variant="info">{__('no sitemap', 'rankcraft-seo')}</Badge>}
                          </div>
                        </td>
                        {hasPerf && <td className="px-2 py-3 text-xs tabular-nums text-gray-700">{r.perf ? <span title={sprintf(/* translators: 1: clicks 2: impressions 3: position */ __('%1$d clicks, %2$d impressions, position %3$s', 'rankcraft-seo'), r.perf.clicks, r.perf.impressions, r.perf.position.toFixed(1))}>{r.perf.clicks} · {r.perf.impressions} · #{r.perf.position.toFixed(1)}</span> : '—'}</td>}
                        {hasLinks && <td className="px-2 py-3 text-xs tabular-nums text-gray-700">{r.links ? <span title={sprintf(/* translators: 1: internal 2: external 3: incoming */ __('%1$d internal, %2$d external, %3$d incoming', 'rankcraft-seo'), r.links.internal, r.links.external, r.links.incoming)}>{r.links.internal} · {r.links.external} · <strong>{r.links.incoming}</strong></span> : '—'}</td>}
                        <td className="px-4 py-3">
                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <Button variant="ghost" size="icon" aria-label={__('Row actions', 'rankcraft-seo')}><MoreHorizontal /></Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent>
                              <DropdownMenuItem disabled={!r.can_edit} onSelect={() => setEditing(r)}><Pencil />{__('Quick edit SEO', 'rankcraft-seo')}</DropdownMenuItem>
                              <DropdownMenuItem onSelect={() => navigate('analyzer', { post_id: String(r.id) })}><FileSearch />{__('Full analysis', 'rankcraft-seo')}</DropdownMenuItem>
                              <DropdownMenuItem disabled={!r.can_edit} onSelect={() => bulk('analyze', [r.id])}><RefreshCw />{__('Re-analyze', 'rankcraft-seo')}</DropdownMenuItem>
                              <DropdownMenuSeparator />
                              <DropdownMenuItem onSelect={() => (window.location.href = r.edit)}><Pencil />{__('Open editor', 'rankcraft-seo')}</DropdownMenuItem>
                              <DropdownMenuItem onSelect={() => window.open(r.url, '_blank', 'noopener')}><ExternalLink />{__('View', 'rankcraft-seo')}</DropdownMenuItem>
                            </DropdownMenuContent>
                          </DropdownMenu>
                        </td>
                      </tr>
                    ))}
              </tbody>
            </Table>
            {data && data.items.length === 0 && <EmptyState icon={<FileText />} title={__('No content matches these filters', 'rankcraft-seo')} />}
          </div>
        )}
        {data && (
          <div className="border-t border-gray-100 px-4 py-3">
            <Pagination page={page} pages={data.pages} total={data.total} onChange={setPage} />
          </div>
        )}
      </Card>

      <div className={BulkEditor ? 'mt-4' : 'mt-4 max-w-xl'}>
        {BulkEditor ? <BulkEditor /> : <LockedItem label={__('Bulk edit titles & descriptions', 'rankcraft-seo')} description={__('Edit SEO titles and meta descriptions for many posts at once in a spreadsheet-style editor.', 'rankcraft-seo')} />}
      </div>

      {editing && <QuickEdit row={editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </div>
  );
}
