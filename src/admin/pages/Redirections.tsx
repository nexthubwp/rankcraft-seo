import React, { useEffect, useRef, useState } from 'react';
import { ArrowRight, Download, Pencil, Plus, Search, Shuffle, Trash2, Upload } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api, downloadText, errMsg, fmtDate, hooks, toast, ui, useSectionSettings } from './_kit';
import { registry } from '@/lib/registry';

interface Redirect { id: number; source: string; match_type: 'exact' | 'contains' | 'starts' | 'ends' | 'regex'; target: string; code: number; status: 'active' | 'inactive'; hits: number; last_hit: string | null; notes: string }
interface List<T> { items: T[]; total: number; pages: number }
interface Log404 { id: number; url: string; referrer: string; user_agent: string; hits: number; first_seen: string; last_seen: string; redirected: boolean }

const CODES = [
  { v: 301, l: __('301 Moved permanently', 'rankcraft-seo') },
  { v: 302, l: __('302 Found (temporary)', 'rankcraft-seo') },
  { v: 307, l: __('307 Temporary redirect', 'rankcraft-seo') },
  { v: 410, l: __('410 Content deleted', 'rankcraft-seo') },
  { v: 451, l: __('451 Unavailable for legal reasons', 'rankcraft-seo') },
];

const MATCH_LABELS: Record<string, string> = {
  exact: __('Exact', 'rankcraft-seo'),
  contains: __('Contains', 'rankcraft-seo'),
  starts: __('Starts with', 'rankcraft-seo'),
  ends: __('Ends with', 'rankcraft-seo'),
  regex: __('Regex (Pro)', 'rankcraft-seo'),
};

function Editor({ initial, onClose, onSaved, matchTypes }: { initial: Partial<Redirect>; onClose: () => void; onSaved: () => void; matchTypes: string[] }) {
  const { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle, Field, Input, Select, Notice } = ui;
  const [f, setF] = useState<Partial<Redirect>>({ code: 301, match_type: 'exact', status: 'active', ...initial });
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState('');
  const noTarget = f.code === 410 || f.code === 451;
  const save = async () => {
    setSaving(true);
    setErr('');
    try {
      await api.post(f.id ? `redirects/${f.id}` : 'redirects', { source: f.source, target: noTarget ? '' : f.target, code: f.code, match_type: f.match_type, status: f.status, notes: f.notes ?? '' });
      toast.success(__('Redirect saved.', 'rankcraft-seo'));
      onSaved();
      onClose();
    } catch (e) {
      setErr(errMsg(e));
    } finally {
      setSaving(false);
    }
  };
  return (
    <Dialog open onOpenChange={(o: boolean) => !o && onClose()}>
      <DialogContent>
        <DialogTitle>{f.id ? __('Edit redirect', 'rankcraft-seo') : __('Add redirect', 'rankcraft-seo')}</DialogTitle>
        <DialogDescription>{__('Paths are matched without the domain, case-insensitively, ignoring a trailing slash.', 'rankcraft-seo')}</DialogDescription>
        <div className="mt-4 space-y-4">
          <div className="grid grid-cols-[1fr_140px] gap-3">
            <Field label={__('Source URL', 'rankcraft-seo')} htmlFor="rd-src" help={f.match_type === 'regex' ? __('PHP regular expression, e.g. ^/blog/(\\d+)/(.*)$', 'rankcraft-seo') : f.match_type === 'exact' ? __('e.g. /old-page/', 'rankcraft-seo') : __('Part of the path, e.g. /old-blog/ (matched without the domain, lower-case)', 'rankcraft-seo')}>
              <Input id="rd-src" value={f.source ?? ''} onChange={(e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, source: e.target.value })} autoFocus />
            </Field>
            <Field label={__('Match', 'rankcraft-seo')} htmlFor="rd-match">
              <Select id="rd-match" value={f.match_type} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setF({ ...f, match_type: e.target.value as Redirect['match_type'] })}>
                {matchTypes.map((m) => <option key={m} value={m}>{MATCH_LABELS[m] ?? m}</option>)}
              </Select>
            </Field>
          </div>
          <Field label={__('Redirect type', 'rankcraft-seo')} htmlFor="rd-code">
            <Select id="rd-code" value={f.code} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setF({ ...f, code: Number(e.target.value) })}>
              {CODES.map((c) => <option key={c.v} value={c.v}>{c.l}</option>)}
            </Select>
          </Field>
          {!noTarget && (
            <Field label={__('Destination URL', 'rankcraft-seo')} htmlFor="rd-target" help={f.match_type === 'regex' ? __('Use $1, $2… for captured groups.', 'rankcraft-seo') : __('A path on this site (/new-page/) or a full URL.', 'rankcraft-seo')}>
              <Input id="rd-target" value={f.target ?? ''} onChange={(e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, target: e.target.value })} />
            </Field>
          )}
          <Field label={__('Notes', 'rankcraft-seo')} htmlFor="rd-notes"><Input id="rd-notes" value={f.notes ?? ''} onChange={(e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, notes: e.target.value })} /></Field>
          {err && <Notice tone="error">{err}</Notice>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>{__('Cancel', 'rankcraft-seo')}</Button>
          <Button onClick={save} loading={saving}>{__('Save redirect', 'rankcraft-seo')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function RedirectsTab({ onAdd }: { onAdd: (r: Partial<Redirect>) => void }) {
  const { Badge, Button, Card, Checkbox, EmptyState, ErrorState, Input, Pagination, Select, Skeleton, Table } = ui;
  const [q, setQ] = useState('');
  const dq = hooks.useDebounced(q);
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [sel, setSel] = useState<number[]>([]);
  const [test, setTest] = useState('');
  const [testRes, setTestRes] = useState<string>('');
  const list = hooks.useFetch<List<Redirect>>('redirects', { search: dq, status, page, per_page: 25 });
  useEffect(() => {
    const h = () => list.reload();
    document.addEventListener('nxseo-redirects-changed', h);
    return () => document.removeEventListener('nxseo-redirects-changed', h);
  }, [list]);

  const bulk = async (action: string) => {
    try {
      await api.post('redirects/bulk', { ids: sel, action });
      setSel([]);
      list.reload();
      toast.success(__('Done.', 'rankcraft-seo'));
    } catch (e) {
      toast.error(errMsg(e));
    }
  };
  const runTest = async () => {
    const r = await api.post<{ match: boolean; target?: string; code?: number }>('redirects/test', { url: test });
    setTestRes(r.match ? sprintf(/* translators: 1: code, 2: target */ __('Matches → %1$d %2$s', 'rankcraft-seo'), r.code ?? 0, r.target || '') : __('No redirect matches this URL.', 'rankcraft-seo'));
  };

  return (
    <Card>
      <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 p-4">
        <div className="relative min-w-[220px] flex-1">
          <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
          <Input className="pl-9" value={q} placeholder={__('Search source, destination or notes…', 'rankcraft-seo')} onChange={(e: React.ChangeEvent<HTMLInputElement>) => { setQ(e.target.value); setPage(1); }} aria-label={__('Search redirects', 'rankcraft-seo')} />
        </div>
        <Select className="w-auto" value={status} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => { setStatus(e.target.value); setPage(1); }} aria-label={__('Status', 'rankcraft-seo')}>
          <option value="">{__('All statuses', 'rankcraft-seo')}</option>
          <option value="active">{__('Active', 'rankcraft-seo')}</option>
          <option value="inactive">{__('Inactive', 'rankcraft-seo')}</option>
        </Select>
        <div className="flex items-center gap-1">
          <Input className="w-56" value={test} placeholder={__('Test a URL…', 'rankcraft-seo')} onChange={(e: React.ChangeEvent<HTMLInputElement>) => setTest(e.target.value)} onKeyDown={(e: React.KeyboardEvent) => e.key === 'Enter' && runTest()} aria-label={__('Test URL', 'rankcraft-seo')} />
          <Button variant="outline" onClick={runTest} disabled={!test}>{__('Test', 'rankcraft-seo')}</Button>
        </div>
      </div>
      {testRes && <p className="border-b border-gray-100 bg-gray-50 px-4 py-2 text-sm text-gray-700">{testRes}</p>}
      {sel.length > 0 && (
        <div className="flex items-center gap-2 border-b border-neutral-100 bg-neutral-100 px-4 py-2 text-sm">
          <span className="mr-2 font-medium">{sprintf(/* translators: %d: count */ __('%d selected', 'rankcraft-seo'), sel.length)}</span>
          <Button size="sm" variant="outline" onClick={() => bulk('activate')}>{__('Activate', 'rankcraft-seo')}</Button>
          <Button size="sm" variant="outline" onClick={() => bulk('deactivate')}>{__('Deactivate', 'rankcraft-seo')}</Button>
          <Button size="sm" variant="destructive" onClick={() => bulk('delete')}><Trash2 />{__('Delete', 'rankcraft-seo')}</Button>
        </div>
      )}
      {list.error ? <div className="p-4"><ErrorState error={list.error} onRetry={list.reload} /></div> : (
        <div className="overflow-x-auto">
          <Table>
            <thead>
              <tr>
                <th className="w-10 px-4 py-3"><Checkbox checked={!!list.data?.items.length && list.data.items.every((r) => sel.includes(r.id))} onCheckedChange={(v: boolean) => setSel(v ? list.data?.items.map((r) => r.id) ?? [] : [])} aria-label={__('Select all', 'rankcraft-seo')} /></th>
                <th className="px-2 py-3">{__('Source', 'rankcraft-seo')}</th>
                <th className="px-2 py-3">{__('Destination', 'rankcraft-seo')}</th>
                <th className="px-2 py-3">{__('Type', 'rankcraft-seo')}</th>
                <th className="px-2 py-3">{__('Hits', 'rankcraft-seo')}</th>
                <th className="px-2 py-3">{__('Status', 'rankcraft-seo')}</th>
                <th className="w-12 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {list.loading && !list.data ? <tr><td colSpan={7} className="p-4"><Skeleton className="h-24" /></td></tr> : list.data?.items.map((r) => (
                <tr key={r.id} className="hover:bg-gray-50/60">
                  <td className="px-4 py-3"><Checkbox checked={sel.includes(r.id)} onCheckedChange={(v: boolean) => setSel((s) => (v ? [...s, r.id] : s.filter((x) => x !== r.id)))} aria-label={__('Select', 'rankcraft-seo')} /></td>
                  <td className="max-w-[320px] px-2 py-3"><code className="break-all">{r.source}</code>{r.match_type !== 'exact' && <Badge variant="info" className="ml-1">regex</Badge>}{r.notes && <p className="mt-0.5 text-xs text-gray-500">{r.notes}</p>}</td>
                  <td className="max-w-[320px] break-all px-2 py-3 text-gray-700">{r.target ? <span className="inline-flex items-center gap-1"><ArrowRight className="size-3.5 shrink-0 text-gray-400" />{r.target}</span> : <span className="text-gray-400">—</span>}</td>
                  <td className="px-2 py-3"><Badge>{r.code}</Badge></td>
                  <td className="px-2 py-3"><span className="font-medium">{r.hits}</span>{r.last_hit && <p className="text-xs text-gray-500">{fmtDate(r.last_hit)}</p>}</td>
                  <td className="px-2 py-3">{r.status === 'active' ? <Badge variant="success">{__('Active', 'rankcraft-seo')}</Badge> : <Badge>{__('Inactive', 'rankcraft-seo')}</Badge>}</td>
                  <td className="px-4 py-3"><Button variant="ghost" size="icon" onClick={() => onAdd(r)} aria-label={__('Edit', 'rankcraft-seo')}><Pencil /></Button></td>
                </tr>
              ))}
            </tbody>
          </Table>
          {list.data && list.data.items.length === 0 && <EmptyState icon={<Shuffle />} title={__('No redirects yet', 'rankcraft-seo')} action={<Button onClick={() => onAdd({})}><Plus />{__('Add redirect', 'rankcraft-seo')}</Button>} />}
        </div>
      )}
      {list.data && <div className="border-t border-gray-100 px-4 py-3"><Pagination page={page} pages={list.data.pages} total={list.data.total} onChange={setPage} /></div>}
    </Card>
  );
}

function MonitorTab({ onAdd }: { onAdd: (r: Partial<Redirect>) => void }) {
  const { Button, Card, EmptyState, Input, Pagination, Select, Badge, Table } = ui;
  const [q, setQ] = useState('');
  const dq = hooks.useDebounced(q);
  const [orderby, setOrderby] = useState('last_seen');
  const [page, setPage] = useState(1);
  const logs = hooks.useFetch<List<Log404>>('404', { search: dq, orderby, page, per_page: 25 });
  useEffect(() => {
    const h = () => logs.reload();
    document.addEventListener('nxseo-redirects-changed', h);
    return () => document.removeEventListener('nxseo-redirects-changed', h);
  }, [logs]);
  const del = async (ids: number[], all = false) => {
    await api.post('404/delete', { ids, all });
    logs.reload();
  };
  return (
    <Card>
      <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 p-4">
        <Input className="flex-1" value={q} placeholder={__('Search URLs…', 'rankcraft-seo')} onChange={(e: React.ChangeEvent<HTMLInputElement>) => { setQ(e.target.value); setPage(1); }} aria-label={__('Search 404s', 'rankcraft-seo')} />
        <Select className="w-auto" value={orderby} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setOrderby(e.target.value)} aria-label={__('Sort', 'rankcraft-seo')}>
          <option value="last_seen">{__('Most recent', 'rankcraft-seo')}</option>
          <option value="hits">{__('Most hits', 'rankcraft-seo')}</option>
        </Select>
        <Button variant="outline" onClick={() => window.confirm(__('Clear the whole 404 log?', 'rankcraft-seo')) && del([], true)}><Trash2 />{__('Clear log', 'rankcraft-seo')}</Button>
      </div>
      <div className="overflow-x-auto">
        <Table>
          <thead><tr><th className="px-4 py-3">URL</th><th className="px-2 py-3">{__('Hits', 'rankcraft-seo')}</th><th className="px-2 py-3">{__('Last seen', 'rankcraft-seo')}</th><th className="px-2 py-3">{__('Referrer', 'rankcraft-seo')}</th><th className="px-4 py-3" /></tr></thead>
          <tbody>
            {logs.data?.items.map((l) => (
              <tr key={l.id} className="">
                <td className="max-w-[360px] break-all px-4 py-3"><code>{l.url}</code></td>
                <td className="px-2 py-3 font-medium">{l.hits}</td>
                <td className="px-2 py-3 text-xs text-gray-600">{fmtDate(l.last_seen)}</td>
                <td className="max-w-[240px] truncate px-2 py-3 text-xs text-gray-500" title={l.referrer}>{l.referrer || '—'}</td>
                <td className="whitespace-nowrap px-4 py-3 text-right">
                  {l.redirected ? <Badge variant="success">{__('Redirected', 'rankcraft-seo')}</Badge> : <Button size="sm" onClick={() => onAdd({ source: l.url })}><Shuffle />{__('Redirect', 'rankcraft-seo')}</Button>}
                  <Button size="icon" variant="ghost" onClick={() => del([l.id])} aria-label={__('Delete', 'rankcraft-seo')}><Trash2 /></Button>
                </td>
              </tr>
            ))}
          </tbody>
        </Table>
        {logs.data && logs.data.items.length === 0 && <EmptyState title={__('No 404 errors recorded', 'rankcraft-seo')} description={__('Broken URLs visitors hit are listed here (no IP addresses are stored).', 'rankcraft-seo')} />}
      </div>
      {logs.data && <div className="border-t border-gray-100 px-4 py-3"><Pagination page={page} pages={logs.data.pages} total={logs.data.total} onChange={setPage} /></div>}
    </Card>
  );
}

function ImportExportTab() {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Notice, SwitchRow, Textarea } = ui;
  const [csv, setCsv] = useState('');
  const [update, setUpdate] = useState(false);
  const [res, setRes] = useState<{ created: number; updated: number; skipped: number; errors: string[] } | null>(null);
  const [busy, setBusy] = useState(false);
  const file = useRef<HTMLInputElement>(null);
  const doImport = async () => {
    setBusy(true);
    try {
      setRes(await api.post('redirects/import', { csv, update_existing: update }));
      document.dispatchEvent(new Event('nxseo-redirects-changed'));
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setBusy(false);
    }
  };
  const doExport = async () => {
    const r = await api.get<{ filename: string; csv: string }>('redirects/export');
    downloadText(r.filename, r.csv);
  };
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle>{__('Import CSV', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Header row required: source,target,code,match_type,status,notes (only source and target are mandatory).', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="space-y-3">
          <input ref={file} type="file" accept=".csv,text/csv" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) f.text().then(setCsv); }} />
          <Button variant="outline" onClick={() => file.current?.click()}><Upload />{__('Choose CSV file', 'rankcraft-seo')}</Button>
          <Textarea rows={8} className="font-mono text-xs" value={csv} onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => setCsv(e.target.value)} placeholder={'source,target,code\n/old-page/,/new-page/,301'} aria-label={__('CSV content', 'rankcraft-seo')} />
          <SwitchRow id="rd-upd" label={__('Update redirects that already exist', 'rankcraft-seo')} checked={update} onChange={setUpdate} />
          <Button onClick={doImport} loading={busy} disabled={!csv.trim()}>{__('Import', 'rankcraft-seo')}</Button>
          {res && <Notice tone={res.errors.length ? 'warning' : 'success'}>{sprintf(/* translators: 1: created 2: updated 3: skipped */ __('%1$d created, %2$d updated, %3$d skipped.', 'rankcraft-seo'), res.created, res.updated, res.skipped)}{res.errors.length > 0 && <ul className="mt-1 list-disc pl-4 text-xs">{res.errors.map((e) => <li key={e}>{e}</li>)}</ul>}</Notice>}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle>{__('Export CSV', 'rankcraft-seo')}</CardTitle><CardDescription>{__('All redirects with their hit counts.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent><Button variant="outline" onClick={doExport}><Download />{__('Download CSV', 'rankcraft-seo')}</Button></CardContent>
      </Card>
    </div>
  );
}

function SettingsTab() {
  const { Card, CardContent, Field, Input, SaveBar, Select, Skeleton, SwitchRow, Textarea } = ui;
  const { s, update, save, saving, dirty, reset } = useSectionSettings();
  if (!s) return <Skeleton className="h-48" />;
  const r = s.redirections;
  const m = s.modules;
  return (
    <Card>
      <CardContent className="divide-y divide-gray-100 pt-2">
        <SwitchRow id="rd-on" label={__('Run redirects', 'rankcraft-seo')} checked={m.redirections} onChange={(v: boolean) => update({ modules: { redirections: v } })} />
        <SwitchRow id="rd-404" label={__('404 monitor', 'rankcraft-seo')} help={__('Records URL, hit count, referrer and user agent. No IP addresses.', 'rankcraft-seo')} checked={m.monitor_404} onChange={(v: boolean) => update({ modules: { monitor_404: v } })} />
        <SwitchRow id="rd-ref" label={__('Record referrer', 'rankcraft-seo')} checked={r.log_referrer} onChange={(v: boolean) => update({ redirections: { log_referrer: v } })} />
        <SwitchRow id="rd-auto" label={__('Redirect old URLs automatically', 'rankcraft-seo')} help={__('When the slug or parent of published content or a category changes, a 301 from the old URL is added.', 'rankcraft-seo')} checked={r.auto_post_redirect} onChange={(v: boolean) => update({ redirections: { auto_post_redirect: v } })} />
        <div className="grid gap-4 py-3 md:grid-cols-2">
          <Field label={__('Fallback for 404 pages', 'rankcraft-seo')} htmlFor="rd-fb" help={__('What visitors get when no page and no redirect matches. Showing the 404 page is best for SEO.', 'rankcraft-seo')}>
            <Select id="rd-fb" value={r.fallback} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => update({ redirections: { fallback: e.target.value } })}>
              <option value="none">{__('Show the 404 page (recommended)', 'rankcraft-seo')}</option>
              <option value="home">{__('301 to the home page', 'rankcraft-seo')}</option>
              <option value="custom">{__('301 to a custom URL', 'rankcraft-seo')}</option>
            </Select>
          </Field>
          {r.fallback === 'custom' && <Field label={__('Fallback URL', 'rankcraft-seo')} htmlFor="rd-fburl"><Input id="rd-fburl" value={r.fallback_url} placeholder="/search/" onChange={(e: React.ChangeEvent<HTMLInputElement>) => update({ redirections: { fallback_url: e.target.value } })} /></Field>}
        </div>
        <div className="grid gap-4 py-3 md:grid-cols-2">
          <Field label={__('Maximum 404 log rows', 'rankcraft-seo')} htmlFor="rd-max"><Input id="rd-max" type="number" min={100} value={r.max_404_rows} onChange={(e: React.ChangeEvent<HTMLInputElement>) => update({ redirections: { max_404_rows: Number(e.target.value) } })} /></Field>
          <Field label={__('Ignore 404s containing (one per line)', 'rankcraft-seo')} htmlFor="rd-ign"><Textarea id="rd-ign" rows={3} value={r.ignore_404} onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => update({ redirections: { ignore_404: e.target.value } })} /></Field>
        </div>
      </CardContent>
      <div className="px-6"><SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} /></div>
    </Card>
  );
}

export default function Redirections() {
  const { Button, PageHeader, Tabs, TabsContent, TabsList, TabsTrigger, StatCard } = ui;
  const { params, setParam } = hooks.useApp();
  const [editing, setEditing] = useState<Partial<Redirect> | null>(null);
  const stats = hooks.useFetch<{ total: number; active: number; hits: number; match_types?: string[] }>('redirects/stats');
  const ProTools = registry.page('redirections.tools');
  const matchTypes = stats.data?.match_types ?? ['exact', 'contains', 'starts', 'ends'];
  const changed = () => {
    document.dispatchEvent(new Event('nxseo-redirects-changed'));
    stats.reload();
  };
  return (
    <div>
      <PageHeader icon={<Shuffle />} title={__('Redirections', 'rankcraft-seo')} description={__('301, 302, 307, 410 and 451 redirects (exact, contains, starts with, ends with), hit counters, import/export and a 404 monitor. Regex rules come with RankCraft SEO Pro.', 'rankcraft-seo')} actions={<Button onClick={() => setEditing({})}><Plus />{__('Add redirect', 'rankcraft-seo')}</Button>} />
      <div className="mb-4 grid gap-4 sm:grid-cols-3">
        <StatCard label={__('Redirects', 'rankcraft-seo')} value={stats.data?.total ?? '–'} icon={<Shuffle />} />
        <StatCard label={__('Active', 'rankcraft-seo')} value={stats.data?.active ?? '–'} icon={<Shuffle />} tone="green" />
        <StatCard label={__('Total hits', 'rankcraft-seo')} value={stats.data?.hits ?? '–'} icon={<ArrowRight />} tone="sky" />
      </div>
      <Tabs value={params.get('tab') ?? 'redirects'} onValueChange={(v: string) => setParam('tab', v)}>
        <TabsList>
          <TabsTrigger value="redirects">{__('Redirects', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="404">{__('404 Monitor', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="io">{__('Import & Export', 'rankcraft-seo')}</TabsTrigger>
          {ProTools && <TabsTrigger value="pro">{__('Categories & Rules', 'rankcraft-seo')}</TabsTrigger>}
          <TabsTrigger value="settings">{__('Settings', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>
        <TabsContent value="redirects"><RedirectsTab onAdd={setEditing} /></TabsContent>
        <TabsContent value="404"><MonitorTab onAdd={setEditing} /></TabsContent>
        <TabsContent value="io"><ImportExportTab /></TabsContent>
        {ProTools && <TabsContent value="pro"><ProTools /></TabsContent>}
        <TabsContent value="settings"><SettingsTab /></TabsContent>
      </Tabs>
      {editing && <Editor initial={editing} onClose={() => setEditing(null)} onSaved={changed} matchTypes={matchTypes} />}
    </div>
  );
}
