import React, { useRef, useState } from 'react';
import { ArrowDownToLine, ArrowUpFromLine, CheckCircle2, FileJson, History, RotateCcw, Upload } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useFetch } from '../hooks';
import { api } from '@/lib/api';
import type { ActivityItem } from '@/lib/types';
import { download, formatDate } from '@/lib/utils';
import { Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Progress, Skeleton, Table } from '@/components/ui/primitives';
import { Checkbox, Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle, SwitchRow, Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/radix';
import { EmptyState, ErrorState, Notice, PageHeader } from '@/components/common';
import { toast } from '@/components/toast';

interface Source { source: string; label: string; detected: boolean; posts: number; terms: number; duplicates: number; settings: boolean; sample: { id: number; title: string; values: Record<string, unknown> }[] }
interface RunResult { batch: string; offset: number; total: number; imported: number; skipped: number; terms: number; errors: string[]; done: boolean }
interface HistoryRes { batches: { batch: string; source: string; posts: number; terms: number; date: number; rolled_back: boolean }[]; logs: ActivityItem[] }

function Importer({ src, onDone }: { src: Source; onDone: () => void }) {
  const [overwrite, setOverwrite] = useState(false);
  const [settings, setSettings] = useState(src.settings);
  const [progress, setProgress] = useState<RunResult | null>(null);
  const [running, setRunning] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [preview, setPreview] = useState(false);

  const run = async () => {
    setRunning(true);
    setErrors([]);
    let batch = '';
    let offset = 0;
    let totals = { imported: 0, skipped: 0 };
    try {
      for (;;) {
        const res = await api.post<RunResult>('import/run', { source: src.source, batch, offset, overwrite, settings });
        batch = res.batch;
        offset = res.offset;
        totals = { imported: totals.imported + res.imported, skipped: totals.skipped + res.skipped };
        setProgress({ ...res, ...totals });
        if (res.errors.length) setErrors((e) => [...e, ...res.errors]);
        if (res.done) break;
      }
      toast.success(sprintf(/* translators: %s: plugin */ __('Import from %s complete.', 'rankcraft-seo'), src.label));
      onDone();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setRunning(false);
    }
  };

  return (
    <Card>
      <CardHeader className="flex-row items-start justify-between gap-3">
        <div>
          <CardTitle>{src.label}</CardTitle>
          <CardDescription>{src.detected ? sprintf(/* translators: 1: posts, 2: terms */ __('SEO data found: %1$d content items, %2$d terms.', 'rankcraft-seo'), src.posts, src.terms) : __('No data found on this site.', 'rankcraft-seo')}</CardDescription>
        </div>
        {src.detected ? <Badge variant="success">{__('Detected', 'rankcraft-seo')}</Badge> : <Badge>{__('Not found', 'rankcraft-seo')}</Badge>}
      </CardHeader>
      {src.detected && (
        <CardContent className="space-y-3">
          {src.duplicates > 0 && <Notice tone="warning">{sprintf(/* translators: %d: count */ __('Already set in RankCraft SEO with different values: %d. These are skipped unless you choose to overwrite.', 'rankcraft-seo'), src.duplicates)}</Notice>}
          <div className="divide-y divide-gray-100">
            <SwitchRow id={`ov-${src.source}`} label={__('Overwrite existing RankCraft SEO values', 'rankcraft-seo')} help={__('Previous values are backed up so you can roll back.', 'rankcraft-seo')} checked={overwrite} onChange={setOverwrite} disabled={running} />
            {src.settings && <SwitchRow id={`st-${src.source}`} label={__('Import title templates & site settings', 'rankcraft-seo')} checked={settings} onChange={setSettings} disabled={running} />}
          </div>
          {progress && (
            <div className="space-y-1.5">
              <Progress value={progress.total ? (progress.offset / progress.total) * 100 : 100} />
              <p className="text-xs text-gray-600">{sprintf(/* translators: 1: processed, 2: total, 3: imported, 4: skipped */ __('%1$d of %2$d processed · %3$d imported · %4$d skipped', 'rankcraft-seo'), progress.offset, progress.total, progress.imported, progress.skipped)}</p>
              {progress.done && <p className="flex items-center gap-1 text-xs font-medium text-neutral-900"><CheckCircle2 className="size-3.5" />{__('Done', 'rankcraft-seo')}</p>}
            </div>
          )}
          {errors.length > 0 && <Notice tone="error"><p className="font-medium">{__('Some items failed:', 'rankcraft-seo')}</p><ul className="mt-1 list-disc pl-4 text-xs">{errors.slice(0, 10).map((e) => <li key={e}>{e}</li>)}</ul></Notice>}
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => setPreview(true)} disabled={running}>{__('Preview', 'rankcraft-seo')}</Button>
            <Button onClick={run} loading={running}><ArrowDownToLine />{__('Import', 'rankcraft-seo')}</Button>
          </div>
        </CardContent>
      )}
      <Dialog open={preview} onOpenChange={setPreview}>
        <DialogContent wide>
          <DialogTitle>{sprintf(/* translators: %s: plugin */ __('Import preview — %s', 'rankcraft-seo'), src.label)}</DialogTitle>
          <DialogDescription>{__('A sample of what will be imported (values already converted to RankCraft variables).', 'rankcraft-seo')}</DialogDescription>
          <div className="mt-4 space-y-3">
            {src.sample.length === 0 && <p className="text-sm text-gray-500">{__('No sample available.', 'rankcraft-seo')}</p>}
            {src.sample.map((row) => (
              <div key={row.id} className="rounded-lg border border-gray-200 p-3">
                <p className="mb-1 text-sm font-medium text-gray-900">{row.title}</p>
                <dl className="grid grid-cols-[160px_1fr] gap-x-3 gap-y-1 text-xs">
                  {Object.entries(row.values).map(([k, v]) => (
                    <React.Fragment key={k}><dt className="text-gray-500">{k}</dt><dd className="break-all text-gray-800">{String(v)}</dd></React.Fragment>
                  ))}
                </dl>
              </div>
            ))}
          </div>
          <DialogFooter><Button onClick={() => setPreview(false)}>{__('Close', 'rankcraft-seo')}</Button></DialogFooter>
        </DialogContent>
      </Dialog>
    </Card>
  );
}

interface RedirectPreview { source: string; found: number; new: number; duplicates: number; invalid: string[]; unsupported: string[] }

function RedirectImport({ onDone }: { onDone: () => void }) {
  const { data: app } = useApp();
  const src = useFetch<Record<string, { label: string; rows: number }>>(app.modules?.redirections ? 'import/redirects' : null);
  const [preview, setPreview] = useState<RedirectPreview | null>(null);
  const [busy, setBusy] = useState('');
  if (!app.modules?.redirections) return null;
  const found = Object.entries(src.data ?? {}).filter(([, v]) => v.rows > 0);
  if (!src.data || !found.length) return null;
  const go = async (step: 'preview' | 'run', source: string) => {
    setBusy(step + source);
    try {
      if (step === 'preview') setPreview(await api.post<RedirectPreview>('import/redirects/preview', { source }));
      else {
        const r = await api.post<{ created: number[]; failed: number }>('import/redirects/run', { source });
        toast.success(sprintf(/* translators: %d: count */ __('%d redirects imported. You can roll this back under Status & Tools → Migrations.', 'rankcraft-seo'), r.created.length));
        setPreview(null);
        onDone();
      }
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setBusy('');
    }
  };
  return (
    <Card>
      <CardHeader><CardTitle>{__('Import redirects', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Existing rules and duplicates are skipped; nothing is overwritten.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="space-y-3">
        {found.map(([id, v]) => (
          <div key={id} className="flex flex-wrap items-center justify-between gap-2">
            <span className="text-sm"><strong>{v.label}</strong> — {sprintf(/* translators: %d: rules */ __('%d rules found', 'rankcraft-seo'), v.rows)}</span>
            <span className="flex gap-2">
              <Button size="sm" variant="outline" loading={busy === 'preview' + id} onClick={() => go('preview', id)}>{__('Preview', 'rankcraft-seo')}</Button>
              {preview?.source === id && preview.new > 0 && <Button size="sm" loading={busy === 'run' + id} onClick={() => go('run', id)}>{sprintf(/* translators: %d: count */ __('Import %d', 'rankcraft-seo'), preview.new)}</Button>}
            </span>
          </div>
        ))}
        {preview && (
          <div className="rounded-lg bg-gray-50 p-3 text-sm">
            <p>{sprintf(/* translators: 1: new 2: duplicates 3: invalid 4: unsupported */ __('%1$d new · %2$d already exist · %3$d invalid · %4$d unsupported', 'rankcraft-seo'), preview.new, preview.duplicates, preview.invalid.length, preview.unsupported.length)}</p>
            {[...preview.invalid, ...preview.unsupported].length > 0 && <ul className="mt-2 max-h-40 list-disc overflow-auto pl-5 text-xs text-gray-600">{[...preview.invalid, ...preview.unsupported].map((x, i) => <li key={i}>{x}</li>)}</ul>}
          </div>
        )}
      </CardContent>
    </Card>
  );
}

function ImportTab() {
  const sources = useFetch<Source[]>('import/sources');
  const history = useFetch<HistoryRes>('import/history');
  const [rolling, setRolling] = useState<string | null>(null);
  const [confirm, setConfirm] = useState<string | null>(null);

  const rollback = async (batch: string) => {
    setRolling(batch);
    try {
      const res = await api.post<{ restored: number }>('import/rollback', { batch });
      toast.success(sprintf(/* translators: %d: count */ __('Rolled back. %d values restored.', 'rankcraft-seo'), res.restored));
      history.reload();
      sources.reload();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setRolling(null);
      setConfirm(null);
    }
  };

  return (
    <div className="space-y-4">
      <Notice tone="info">{__('Data is read directly from your database — the other plugin does not need to be active. Every import is backed up so it can be rolled back.', 'rankcraft-seo')}</Notice>
      {sources.error ? <ErrorState error={sources.error} onRetry={sources.reload} /> : null}
      <div className="grid gap-4 lg:grid-cols-3">
        {sources.loading && !sources.data ? [1, 2, 3].map((i) => <Skeleton key={i} className="h-48" />) : sources.data?.map((s) => <Importer key={s.source} src={s} onDone={() => { history.reload(); sources.reload(); }} />)}
      </div>
      <RedirectImport onDone={() => history.reload()} />
      <Card>
        <CardHeader><CardTitle className="flex items-center gap-2"><History className="size-4 text-neutral-900" />{__('Migration history', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent>
          {history.data && history.data.batches.length ? (
            <Table>
              <thead><tr><th className="py-2">{__('Date', 'rankcraft-seo')}</th><th className="py-2">{__('Source', 'rankcraft-seo')}</th><th className="py-2">{__('Items', 'rankcraft-seo')}</th><th className="py-2">{__('Status', 'rankcraft-seo')}</th><th /></tr></thead>
              <tbody>
                {history.data.batches.map((b) => (
                  <tr key={b.batch} className="">
                    <td className="py-2.5">{formatDate(b.date)}</td>
                    <td className="py-2.5">{b.source}</td>
                    <td className="py-2.5">{b.posts} / {b.terms}</td>
                    <td className="py-2.5">{b.rolled_back ? <Badge>{__('Rolled back', 'rankcraft-seo')}</Badge> : <Badge variant="success">{__('Imported', 'rankcraft-seo')}</Badge>}</td>
                    <td className="py-2.5 text-right">{!b.rolled_back && <Button size="sm" variant="outline" loading={rolling === b.batch} onClick={() => setConfirm(b.batch)}><RotateCcw />{__('Roll back', 'rankcraft-seo')}</Button>}</td>
                  </tr>
                ))}
              </tbody>
            </Table>
          ) : <EmptyState icon={<History />} title={__('No imports yet', 'rankcraft-seo')} />}
          {history.data && history.data.logs.length > 0 && (
            <details className="mt-4">
              <summary className="cursor-pointer text-sm font-medium text-gray-700">{__('Migration logs', 'rankcraft-seo')}</summary>
              <ul className="mt-2 space-y-1 text-xs text-gray-600">
                {history.data.logs.map((l) => <li key={l.id}>{formatDate(l.date)} — {l.message}</li>)}
              </ul>
            </details>
          )}
        </CardContent>
      </Card>
      <Dialog open={Boolean(confirm)} onOpenChange={(o) => !o && setConfirm(null)}>
        <DialogContent>
          <DialogTitle>{__('Roll back this import?', 'rankcraft-seo')}</DialogTitle>
          <DialogDescription>{__('Every RankCraft SEO value changed by this import is restored to what it was before. Changes you made afterwards to the same fields are also reverted.', 'rankcraft-seo')}</DialogDescription>
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirm(null)}>{__('Cancel', 'rankcraft-seo')}</Button>
            <Button variant="destructive" loading={Boolean(rolling)} onClick={() => confirm && rollback(confirm)}>{__('Roll back', 'rankcraft-seo')}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

function ExportTab() {
  const { data } = useApp();
  const [incSettings, setIncSettings] = useState(true);
  const [incMeta, setIncMeta] = useState(true);
  const [exporting, setExporting] = useState(false);
  const [file, setFile] = useState<{ name: string; data: Record<string, unknown> } | null>(null);
  const [restoring, setRestoring] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  const doExport = async () => {
    setExporting(true);
    try {
      const res = await api.get<unknown>('export', { settings: incSettings, meta: incMeta });
      const host = new URL(data.homeUrl).host.replace(/[^a-z0-9.-]/gi, '');
      download(`rankcraft-seo-${host}-${new Date().toISOString().slice(0, 10)}.json`, JSON.stringify(res, null, 2));
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setExporting(false);
    }
  };

  const onFile = (f: File | undefined) => {
    if (!f) return;
    if (f.size > 20 * 1024 * 1024) {
      toast.error(__('File is too large (20 MB max).', 'rankcraft-seo'));
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      try {
        const parsed = JSON.parse(String(reader.result));
        if (parsed?.format !== 'rankcraft-seo') throw new Error('format');
        setFile({ name: f.name, data: parsed });
      } catch {
        toast.error(__('This is not a valid RankCraft SEO export file.', 'rankcraft-seo'));
      }
    };
    reader.readAsText(f);
  };

  const restore = async () => {
    if (!file) return;
    setRestoring(true);
    try {
      const res = await api.post<{ settings: boolean; posts: number; terms: number; unmatched: number }>('import/file', { data: file.data });
      toast.success(sprintf(/* translators: 1: posts, 2: terms, 3: unmatched */ __('Restored %1$d items and %2$d terms (%3$d not matched).', 'rankcraft-seo'), res.posts, res.terms, res.unmatched));
      setFile(null);
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setRestoring(false);
    }
  };

  const fd = file?.data as { exported_at?: string; site?: string; settings?: unknown; posts?: unknown[]; terms?: unknown[] } | undefined;

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle className="flex items-center gap-2"><ArrowUpFromLine className="size-4 text-neutral-900" />{__('Export', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Download a JSON backup of RankCraft SEO data.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="space-y-3">
          <label className="flex items-center gap-2 text-sm"><Checkbox checked={incSettings} onCheckedChange={(v) => setIncSettings(Boolean(v))} />{__('Settings', 'rankcraft-seo')}</label>
          <label className="flex items-center gap-2 text-sm"><Checkbox checked={incMeta} onCheckedChange={(v) => setIncMeta(Boolean(v))} />{__('Post & term SEO data', 'rankcraft-seo')}</label>
          <Button onClick={doExport} loading={exporting} disabled={!incSettings && !incMeta}><FileJson />{__('Download export', 'rankcraft-seo')}</Button>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="flex items-center gap-2"><Upload className="size-4 text-neutral-900" />{__('Restore from backup', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Content is matched by ID and slug, so backups also work on staging copies.', 'rankcraft-seo')}</CardDescription></CardHeader>
        <CardContent className="space-y-3">
          <input ref={inputRef} type="file" accept="application/json,.json" className="hidden" onChange={(e) => onFile(e.target.files?.[0])} />
          <button type="button" onClick={() => inputRef.current?.click()} className="flex w-full cursor-pointer flex-col items-center gap-1 rounded-lg border-2 border-dashed border-gray-300 bg-gray-50 px-4 py-6 text-sm text-gray-600 hover:border-neutral-300 hover:bg-neutral-100">
            <Upload className="size-5 text-gray-400" />
            {file ? file.name : __('Choose a .json export file', 'rankcraft-seo')}
          </button>
          {fd && (
            <div className="rounded-lg border border-gray-200 p-3 text-xs text-gray-700">
              <p>{__('Exported:', 'rankcraft-seo')} {fd.exported_at ? formatDate(fd.exported_at) : '—'}</p>
              <p className="break-all">{__('From:', 'rankcraft-seo')} {fd.site}</p>
              <p>{sprintf(/* translators: 1: posts, 2: terms */ __('%1$d items, %2$d terms', 'rankcraft-seo'), fd.posts?.length ?? 0, fd.terms?.length ?? 0)}{fd.settings ? ` · ${__('includes settings', 'rankcraft-seo')}` : ''}</p>
            </div>
          )}
          <Button onClick={restore} loading={restoring} disabled={!file}>{__('Restore', 'rankcraft-seo')}</Button>
        </CardContent>
      </Card>
    </div>
  );
}

export default function ImportExport() {
  const { params, setParam } = useApp();
  return (
    <div>
      <PageHeader icon={<ArrowDownToLine />} title={__('Import & Export', 'rankcraft-seo')} description={__('Migrate from Yoast SEO, Rank Math, All in One SEO or SEOPress (including redirects), and back up your RankCraft SEO data.', 'rankcraft-seo')} />
      <Tabs value={params.get('tab') ?? 'import'} onValueChange={(v) => setParam('tab', v)}>
        <TabsList section>
          <TabsTrigger value="import">{__('Import from other plugins', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="export">{__('Export & backup', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>
        <TabsContent value="import"><ImportTab /></TabsContent>
        <TabsContent value="export"><ExportTab /></TabsContent>
      </Tabs>
    </div>
  );
}
