import React, { useState } from 'react';
import { Activity, Database, RotateCcw, Wand2, Wrench } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api, errMsg, fmtDate, hooks, toast, ui } from './_kit';

/* eslint-disable @typescript-eslint/no-explicit-any */
interface StatusData {
  environment: Record<string, string | boolean>;
  tables: { name: string; exists: boolean; rows: number }[];
  cron: { hook: string; next: number }[];
  conflicts: Record<string, string>;
}
interface Migration { preview: any; log: any[]; done: string }

const ENV_LABELS: Record<string, string> = {
  rankcraft_seo: 'RankCraft SEO', db_version: __('Database version', 'rankcraft-seo'), wordpress: 'WordPress', php: 'PHP', database: __('Database server', 'rankcraft-seo'),
  multisite: __('Multisite', 'rankcraft-seo'), memory_limit: __('PHP memory limit', 'rankcraft-seo'), permalinks: __('Permalink structure', 'rankcraft-seo'), https: 'HTTPS',
  search_engines_discouraged: __('Discourage search engines', 'rankcraft-seo'), environment_type: __('Environment type', 'rankcraft-seo'), pro: 'RankCraft SEO Pro',
};

const TOOLS: { id: string; label: string; description: string; batch?: boolean; danger?: boolean }[] = [
  { id: 'recalculate_scores', label: __('Recalculate SEO scores', 'rankcraft-seo'), description: __('Re-run the analysis for all content (in batches of 25).', 'rankcraft-seo'), batch: true },
  { id: 'reindex_links', label: __('Recount links', 'rankcraft-seo'), description: __('Rebuild internal/external/incoming link counts for all published content.', 'rankcraft-seo'), batch: true },
  { id: 'flush_sitemap_cache', label: __('Clear sitemap & llms.txt cache', 'rankcraft-seo'), description: __('Sitemaps are rebuilt on the next request.', 'rankcraft-seo') },
  { id: 'clear_analysis_cache', label: __('Clear analysis cache', 'rankcraft-seo'), description: __('Cached SEO analysis results are removed.', 'rankcraft-seo') },
  { id: 'flush_rewrite_rules', label: __('Flush rewrite rules', 'rankcraft-seo'), description: __('Fixes 404s on sitemap URLs or after changing the category base.', 'rankcraft-seo') },
  { id: 'reset_redirect_hits', label: __('Reset redirect hit counters', 'rankcraft-seo'), description: __('Sets all hit counts to zero. Redirects are kept.', 'rankcraft-seo') },
  { id: 'clear_404_log', label: __('Clear 404 log', 'rankcraft-seo'), description: __('Deletes all recorded 404 URLs.', 'rankcraft-seo'), danger: true },
  { id: 'reset_settings', label: __('Reset all settings', 'rankcraft-seo'), description: __('Back to defaults. A snapshot is kept under Migrations so you can restore it. SEO data on posts is not touched.', 'rankcraft-seo'), danger: true },
];

function Tools() {
  const { Button, Card, CardContent, CardHeader, CardTitle, Progress } = ui;
  const [busy, setBusy] = useState('');
  const [progress, setProgress] = useState<{ done: number; total: number } | null>(null);
  const run = async (t: (typeof TOOLS)[number]) => {
    if (t.danger && !window.confirm(sprintf(/* translators: %s: tool */ __('%s — are you sure?', 'rankcraft-seo'), t.label))) return;
    setBusy(t.id);
    try {
      if (t.batch) {
        let offset = 0;
        for (;;) {
          const r = await api.post<{ done: number; total: number; next: number }>(`tools/${t.id}`, { offset });
          setProgress({ done: r.done, total: r.total });
          if (r.next < 0) break;
          offset = r.next;
        }
      } else {
        await api.post(`tools/${t.id}`, { confirm: true });
      }
      toast.success(sprintf(/* translators: %s: tool */ __('Done: %s', 'rankcraft-seo'), t.label));
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setBusy('');
      setProgress(null);
    }
  };
  return (
    <Card>
      <CardHeader><CardTitle className="flex items-center gap-2"><Wrench />{__('Tools', 'rankcraft-seo')}</CardTitle></CardHeader>
      <CardContent className="divide-y divide-gray-100">
        {TOOLS.map((t) => (
          <div key={t.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0"><p className="font-medium text-gray-900">{t.label}</p><p className="text-sm text-gray-500">{t.description}</p>{busy === t.id && progress && <div className="mt-2 max-w-sm"><Progress value={progress.total ? (progress.done / progress.total) * 100 : 100} /><p className="mt-1 text-xs text-gray-500">{progress.done} / {progress.total}</p></div>}</div>
            <Button variant={t.danger ? 'destructive' : 'outline'} size="sm" loading={busy === t.id} disabled={!!busy && busy !== t.id} onClick={() => run(t)}>{__('Run', 'rankcraft-seo')}</Button>
          </div>
        ))}
      </CardContent>
    </Card>
  );
}

function Migrations() {
  const { Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, EmptyState, Skeleton, Table } = ui;
  const m = hooks.useFetch<Migration>('migration');
  const [busy, setBusy] = useState('');
  if (!m.data) return <Skeleton className="h-40" />;
  const p = m.data.preview;
  const act = async (path: string, body: object, key: string) => {
    setBusy(key);
    try {
      m.setData(await api.post<Migration>(path, body));
      toast.success(__('Done.', 'rankcraft-seo'));
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setBusy('');
    }
  };
  const label = (a: string) => ({ copy: __('Will be copied', 'rankcraft-seo'), in_place: __('Already in place', 'rankcraft-seo'), skip_free_not_empty: __('Skipped: Free already has data', 'rankcraft-seo'), skip_free_saved: __('Skipped: already set in Free', 'rankcraft-seo'), skip_free_set: __('Skipped: already set in Free', 'rankcraft-seo'), none: __('Nothing to move', 'rankcraft-seo') } as Record<string, string>)[a] ?? a;
  const typeLabel = (t: string) => ({ pro_to_free: __('Pro → Free data move', 'rankcraft-seo'), redirects_import: __('Redirect import', 'rankcraft-seo'), settings_reset: __('Settings reset', 'rankcraft-seo'), template_repair: __('Variable repair (1.0.x)', 'rankcraft-seo') } as Record<string, string>)[t] ?? t;
  return (
    <Card>
      <CardHeader><CardTitle className="flex items-center gap-2"><Database />{__('Migrations', 'rankcraft-seo')}</CardTitle><CardDescription>{__('RankCraft SEO 1.1 moved Redirections, the 404 Monitor, Local SEO, WooCommerce and Search Console from Pro into Free. Pro data is only read, Free data is never overwritten, and every step can be rolled back.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        <div>
          <p className="mb-2 text-sm font-semibold text-gray-900">{__('Preview', 'rankcraft-seo')}</p>
          <Table>
            <thead><tr><th>{__('Data', 'rankcraft-seo')}</th><th>{__('Status', 'rankcraft-seo')}</th></tr></thead>
            <tbody>
              {Object.entries(p.tables).map(([k, v]: [string, any]) => <tr key={k}><td>{k === 'redirects' ? __('Redirects', 'rankcraft-seo') : __('404 log', 'rankcraft-seo')} <span className="text-xs text-gray-500">({v.free_rows} {__('rows', 'rankcraft-seo')})</span></td><td>{label(v.action)}</td></tr>)}
              {Object.entries(p.settings).map(([k, v]: [string, any]) => <tr key={k}><td>{__('Settings:', 'rankcraft-seo')} {k}</td><td>{label(v.action)}</td></tr>)}
              {Object.entries(p.secrets).map(([k, v]: [string, any]) => <tr key={k}><td>{k.replace('nexpress_seo_', '')}</td><td>{label(v.action)}</td></tr>)}
            </tbody>
          </Table>
          <Button className="mt-3" variant="outline" size="sm" loading={busy === 'run'} onClick={() => act('migration/run', {}, 'run')}>{__('Run again (fills only empty data)', 'rankcraft-seo')}</Button>
        </div>
        <div>
          <p className="mb-2 text-sm font-semibold text-gray-900">{__('Log', 'rankcraft-seo')}</p>
          {m.data.log.length === 0 ? <EmptyState title={__('Nothing has been migrated or imported yet.', 'rankcraft-seo')} /> : (
            <Table>
              <thead><tr><th>{__('When', 'rankcraft-seo')}</th><th>{__('What', 'rankcraft-seo')}</th><th>{__('Details', 'rankcraft-seo')}</th><th /></tr></thead>
              <tbody>{m.data.log.map((e: any) => (
                <tr key={e.id}>
                  <td>{fmtDate(e.time)}</td>
                  <td>{typeLabel(e.type)}{e.rolled_back && <Badge className="ml-2">{__('Rolled back', 'rankcraft-seo')}</Badge>}</td>
                  <td className="text-xs text-gray-600">{e.type === 'redirects_import' ? sprintf(/* translators: 1: created 2: source */ __('%1$d created from %2$s', 'rankcraft-seo'), (e.created ?? []).length, e.source) : e.type === 'pro_to_free' ? [...(e.settings ?? []), ...(e.secrets ?? [])].join(', ') : e.type === 'template_repair' ? sprintf(/* translators: 1: settings 2: post fields 3: term fields */ __('%1$d settings, %2$d post fields, %3$d term fields', 'rankcraft-seo'), e.counts?.settings ?? 0, e.counts?.post ?? 0, e.counts?.term ?? 0) : ''}</td>
                  <td className="text-right">{!e.rolled_back && <Button size="sm" variant="outline" loading={busy === e.id} onClick={() => window.confirm(__('Roll this back?', 'rankcraft-seo')) && act('migration/rollback', { id: e.id }, e.id)}><RotateCcw />{__('Roll back', 'rankcraft-seo')}</Button>}</td>
                </tr>
              ))}</tbody>
            </Table>
          )}
        </div>
      </CardContent>
    </Card>
  );
}

export default function Status() {
  const { Badge, Button, Card, CardContent, CardHeader, CardTitle, ErrorState, Notice, PageHeader, Skeleton, Table } = ui;
  const { navigate } = hooks.useApp();
  const st = hooks.useFetch<StatusData>('status');
  if (st.error) return <ErrorState error={st.error} onRetry={st.reload} />;
  if (!st.data) return <Skeleton className="h-96" />;
  const env = st.data.environment;
  const show = (v: string | boolean) => (typeof v === 'boolean' ? (v ? __('Yes', 'rankcraft-seo') : __('No', 'rankcraft-seo')) : v || '—');
  return (
    <div className="space-y-4">
      <PageHeader icon={<Activity />} title={__('Status & Tools', 'rankcraft-seo')} description={__('System information, maintenance tools and the migration log.', 'rankcraft-seo')} actions={<Button variant="outline" onClick={() => navigate('wizard')}><Wand2 />{__('Setup wizard', 'rankcraft-seo')}</Button>} />
      {env.search_engines_discouraged === true && <Notice tone="warning">{__('Settings → Reading → "Discourage search engines" is on. Search engines are asked not to index this site.', 'rankcraft-seo')}</Notice>}
      {Object.keys(st.data.conflicts).length > 0 && <Notice tone="warning">{__('Other SEO plugins are active:', 'rankcraft-seo')} {Object.values(st.data.conflicts).join(', ')}</Notice>}
      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>{__('System', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent><Table><tbody>{Object.entries(env).map(([k, v]) => <tr key={k}><td className="text-gray-600">{ENV_LABELS[k] ?? k}</td><td className="font-medium">{show(v)}</td></tr>)}</tbody></Table></CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>{__('Database & scheduled tasks', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <Table><thead><tr><th>{__('Table', 'rankcraft-seo')}</th><th>{__('Rows', 'rankcraft-seo')}</th></tr></thead><tbody>{st.data.tables.map((t) => <tr key={t.name}><td><code>{t.name}</code></td><td>{t.exists ? t.rows : <Badge variant="danger">{__('Missing', 'rankcraft-seo')}</Badge>}</td></tr>)}</tbody></Table>
            <Table><thead><tr><th>{__('Scheduled task', 'rankcraft-seo')}</th><th>{__('Next run', 'rankcraft-seo')}</th></tr></thead><tbody>{st.data.cron.map((c) => <tr key={c.hook}><td><code>{c.hook}</code></td><td>{c.next ? fmtDate(c.next) : '—'}</td></tr>)}</tbody></Table>
          </CardContent>
        </Card>
      </div>
      <Tools />
      <Migrations />
    </div>
  );
}
