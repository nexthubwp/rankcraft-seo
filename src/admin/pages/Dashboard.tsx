/**
 * Dashboard (main content area only — the app header, sidebar and WordPress chrome are rendered by layout.tsx).
 *
 * Layout follows the shadcn/ui dashboard blocks: KPI section cards, a chart card with a segmented control, a tabbed
 * data card, and supporting cards. All numbers come from GET /dashboard and GET /modules; nothing is mocked.
 */
import React from 'react';
import {
  Activity, AlertTriangle, ArrowRight, ArrowUpRight, Check, Minus, FileSearch, FileText, Image as ImageIcon, Info, ListChecks,
  Network, RefreshCw, Search, Target, Upload, XCircle, LineChart as LineChartIcon,
} from 'lucide-react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useFetch } from '../hooks';
import type { ActivityItem, Issue } from '@/lib/types';
import { cn, relativeTime } from '@/lib/utils';
import { api } from '@/lib/api';
import { Button, Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle, Skeleton } from '@/components/ui/primitives';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/radix';
import { DayChart, EmptyState, ErrorState, MetricStrip, PageHeader, ScorePill, ScoreRing, StatusBadge } from '@/components/common';
import { toast } from '@/components/toast';
import { registry } from '@/lib/registry';

interface DashboardData {
  content: { published: number; scored: number; average: number; good: number; ok: number; poor: number; unscored: number; missing_description: number; missing_keyword: number; noindex: number; indexable: number };
  images: { total: number; missing_alt: number; alt_coverage: number };
  sitemap: { enabled: boolean; url: string; total_urls: number; sitemaps: number; last_generated: number };
  issues: Issue[];
  keywords: { keyword: string; post_id: number; title: string; score: number; edit: string }[];
  activity: ActivityItem[];
  search: null | { impressions: number; clicks: number; ctr: number; position: number; range?: string; chart?: { date: string; clicks: number; impressions: number }[] };
  pro: null | { active: boolean };
  conflicts: Record<string, string>;
}
interface ModuleRow { id: string; label: string; description: string; enabled: boolean; available: boolean; requires: string }

const n = (v: number) => v.toLocaleString();


/* Cards: subtle border, very soft shadow, consistent 10 px radius (shared Card) and paddings. */
const CARD = '';

/* ------------------------------------------------------------------ Metrics + search charts */

const stripRange = (r?: string) => (r ?? __('Last 28 days', 'rankcraft-seo')).replace(/\s*\([^)]*\)\s*$/, '');

function Kpis({ data, loading }: { data: DashboardData | null; loading: boolean }) {
  const { navigate, data: app } = useApp();
  if (loading && !data) return <Skeleton className="h-[98px] rounded-lg" />;
  const c = data?.content;
  const s = data?.search ?? null;
  const rating = !c || !c.scored ? '' : c.average >= 80 ? __('Good', 'rankcraft-seo') : c.average >= 50 ? __('Needs work', 'rankcraft-seo') : __('Poor', 'rankcraft-seo');
  const unavailable = app.features.search_console?.available === false;
  const connect = (
    <button type="button" onClick={() => navigate('analytics')} className="inline-flex cursor-pointer items-center gap-1 font-medium text-neutral-900 underline-offset-4 hover:underline">
      {unavailable ? __('Available with Search Console', 'rankcraft-seo') : __('Connect Search Console', 'rankcraft-seo')}<ArrowUpRight className="size-3" />
    </button>
  );
  return (
    <MetricStrip
      testId="dash-metrics"
      items={[
        { testId: 'kpi-score', label: __('SEO score', 'rankcraft-seo'), value: c && c.scored ? <>{c.average}<span className="text-sm font-medium text-muted-foreground">/100</span></> : '—', hint: c && c.scored ? <span className="inline-flex items-center gap-1.5"><Badge variant={c.average >= 80 ? 'success' : c.average >= 50 ? 'warning' : 'danger'}>{rating}</Badge>{sprintf(/* translators: %d: analyzed items */ _n('%d item', '%d items', c.scored, 'rankcraft-seo'), c.scored)}</span> : __('No content analyzed yet', 'rankcraft-seo') },
        { testId: 'kpi-clicks', label: __('Organic clicks', 'rankcraft-seo'), value: s ? n(s.clicks) : '—', hint: s ? stripRange(s.range) : connect },
        { testId: 'kpi-impressions', label: __('Search impressions', 'rankcraft-seo'), value: s ? n(s.impressions) : '—', hint: s ? sprintf(/* translators: %s: click-through rate */ __('CTR %s', 'rankcraft-seo'), `${(s.ctr * 100).toFixed(1)}%`) : __('From Google Search Console', 'rankcraft-seo') },
        { testId: 'kpi-position', label: __('Average position', 'rankcraft-seo'), value: s ? s.position.toFixed(1) : '—', hint: s ? __('Across all queries', 'rankcraft-seo') : __('From Google Search Console', 'rankcraft-seo') },
        { testId: 'kpi-indexable', label: __('Indexable pages', 'rankcraft-seo'), value: c ? n(c.indexable) : '—', hint: c ? sprintf(/* translators: %s: count */ __('of %s published', 'rankcraft-seo'), n(c.published)) : undefined },
      ]}
    />
  );
}

function SearchPerformance({ data }: { data: DashboardData | null }) {
  const { navigate, data: app } = useApp();
  const s = data?.search ?? null;
  const chart = s?.chart ?? [];
  const unavailable = app.features.search_console?.available === false;
  return (
    <section className="space-y-3" data-testid="dash-search">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-semibold tracking-tight text-neutral-950">{__('Search performance', 'rankcraft-seo')}</h2>
        {s && <span className="text-[13px] text-muted-foreground">{sprintf(/* translators: %s: date range */ __('Google Search Console · %s', 'rankcraft-seo'), stripRange(s.range))}</span>}
      </div>
      {!data ? (
        <div className="grid gap-6 lg:grid-cols-2"><Skeleton className="h-[260px] rounded-lg" /><Skeleton className="h-[260px] rounded-lg" /></div>
      ) : s ? (
        <div className="grid gap-6 lg:grid-cols-2">
          <DayChart testId="dash-chart-clicks" title={__('Clicks', 'rankcraft-seo')} total={n(s.clicks)} points={chart.map((d) => ({ day: d.date, value: d.clicks }))} format={n} empty={__('No clicks in this period.', 'rankcraft-seo')} />
          <DayChart testId="dash-chart-impressions" title={__('Impressions', 'rankcraft-seo')} total={n(s.impressions)} points={chart.map((d) => ({ day: d.date, value: d.impressions }))} format={n} empty={__('No impressions in this period.', 'rankcraft-seo')} />
        </div>
      ) : (
        <Card className="flex flex-col items-center px-6 py-10 text-center">
          <LineChartIcon className="size-6 text-muted-foreground" strokeWidth={1.5} aria-hidden />
          <p className="mt-3 text-sm font-medium text-neutral-950">{__('No search data yet', 'rankcraft-seo')}</p>
          <p className="mt-1 max-w-sm text-[13px] text-muted-foreground">{unavailable ? __('Search performance is available with the Search Console integration.', 'rankcraft-seo') : __('Connect Google Search Console to see clicks and impressions over time.', 'rankcraft-seo')}</p>
          <Button size="sm" variant="outline" className="mt-4" onClick={() => navigate('analytics')}>{unavailable ? __('Learn more', 'rankcraft-seo') : __('Connect Search Console', 'rankcraft-seo')}<ArrowRight /></Button>
        </Card>
      )}
    </section>
  );
}

/* ------------------------------------------------------------------ SEO health */

function Health({ data }: { data: DashboardData | null }) {
  const { navigate } = useApp();
  const c = data?.content;
  const rows = c ? [
    { label: __('Good (80+)', 'rankcraft-seo'), value: c.good, fill: 'bg-neutral-900', route: 'content?status=good' },
    { label: __('Needs work (50–79)', 'rankcraft-seo'), value: c.ok, fill: 'bg-neutral-400', route: 'content?status=ok' },
    { label: __('Poor (under 50)', 'rankcraft-seo'), value: c.poor, fill: 'bg-red-600', route: 'content?status=poor' },
    { label: __('Not analyzed', 'rankcraft-seo'), value: c.unscored, fill: 'bg-neutral-200', route: 'content?status=unscored' },
  ] : [];
  return (
    <Card className="flex h-full flex-col" data-testid="dash-health">
      <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
        <div className="min-w-0">
          <CardTitle>{__('SEO health', 'rankcraft-seo')}</CardTitle>
        </div>
        <Button variant="link" size="sm" className="h-auto text-[13px]" onClick={() => navigate('content')}>{__('Open Content SEO', 'rankcraft-seo')}<ArrowRight /></Button>
      </CardHeader>
      <CardContent className="flex-1 pt-4">
        {!c ? <Skeleton className="h-40" /> : (
          <>
            <div className="flex items-center gap-4">
              <ScoreRing score={c.average} size={72} stroke={7} />
              <div className="min-w-0">
                <p className="text-[13px] text-muted-foreground">{__('Average score', 'rankcraft-seo')}</p>
                <p className="text-sm font-medium text-neutral-950">{sprintf(/* translators: 1: analyzed, 2: published */ __('%1$s of %2$s items analyzed', 'rankcraft-seo'), n(c.scored), n(c.published))}</p>
              </div>
            </div>
            <div className="mt-4 flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-secondary" aria-hidden>
              {rows.map((r) => r.value > 0 && <span key={r.label} className={cn('min-w-1', r.fill)} style={{ flexGrow: r.value }} />)}
            </div>
            <ul className="mt-3 space-y-0.5">
              {rows.map((r) => (
                <li key={r.label}>
                  <button type="button" onClick={() => navigate(r.route)} className="-mx-2 flex h-8 w-[calc(100%+16px)] items-center gap-2.5 rounded-md px-2 text-left text-[13px] hover:bg-accent">
                    <span className={cn('size-2.5 shrink-0 rounded-sm', r.fill)} aria-hidden />
                    <span className="min-w-0 flex-1 truncate">{r.label}</span>
                    <span className="font-medium tabular-nums">{n(r.value)}</span>
                  </button>
                </li>
              ))}
            </ul>
          </>
        )}
      </CardContent>
    </Card>
  );
}

/* ------------------------------------------------------------------ Tabbed data card */

const TH = 'h-10 px-3 text-left align-middle text-xs font-medium text-neutral-500 first:pl-5 last:pr-5';
const TD = 'px-3 py-3 align-middle first:pl-5 last:pr-5';

function SeverityBadge({ severity }: { severity: Issue['severity'] }) {
  if (severity === 'critical') return <Badge variant="danger"><XCircle />{__('Critical', 'rankcraft-seo')}</Badge>;
  if (severity === 'warning') return <Badge variant="warning"><AlertTriangle />{__('Warning', 'rankcraft-seo')}</Badge>;
  return <Badge variant="default"><Info />{__('Info', 'rankcraft-seo')}</Badge>;
}

function Workboard({ data }: { data: DashboardData | null }) {
  const { navigate } = useApp();
  const [tab, setTab] = React.useState('recommendations');
  const c = data?.content;
  const checks: { label: string; hint?: string; value: string; route?: string }[] = c && data
    ? [
        { label: __('Indexable pages', 'rankcraft-seo'), hint: sprintf(/* translators: %s: count */ __('of %s published', 'rankcraft-seo'), n(c.published)), value: n(c.indexable) },
        { label: __('Missing meta description', 'rankcraft-seo'), value: n(c.missing_description), route: 'content?status=no_description' },
        { label: __('Missing focus keyword', 'rankcraft-seo'), value: n(c.missing_keyword), route: 'content?status=no_keyword' },
        { label: __('Set to noindex', 'rankcraft-seo'), value: n(c.noindex), route: 'content?status=noindex' },
        { label: __('Image ALT coverage', 'rankcraft-seo'), hint: sprintf(/* translators: %s: count */ __('%s images without ALT text', 'rankcraft-seo'), n(data.images.missing_alt)), value: `${data.images.alt_coverage}%`, route: 'images' },
      ]
    : [];
  const count = (v: number) => <span className="ml-0.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-secondary px-1.5 text-[11px] font-medium tabular-nums text-neutral-700">{v}</span>;
  return (
    <Card className={cn(CARD, 'flex h-full min-w-0 flex-col xl:col-span-2')} data-testid="dash-workboard">
      <Tabs value={tab} onValueChange={setTab} className="flex min-w-0 flex-1 flex-col">
        <div className="px-5 pt-1">
          <TabsList className="border-b-0">
            <TabsTrigger value="recommendations">{__('Recommendations', 'rankcraft-seo')}{data && count(data.issues.length)}</TabsTrigger>
            <TabsTrigger value="keywords">{__('Focus keywords', 'rankcraft-seo')}{data && count(data.keywords.length)}</TabsTrigger>
            <TabsTrigger value="checks">{__('Content checks', 'rankcraft-seo')}</TabsTrigger>
          </TabsList>
        </div>

        <div className="min-w-0 flex-1">
          {!data ? <div className="px-5 pb-5 pt-4"><Skeleton className="h-56" /></div> : (
            <>
              <TabsContent value="recommendations" className="mt-0">
                {data.issues.length ? (
                  <div className="overflow-x-auto border-t border-neutral-200">
                    <table className="w-full border-collapse text-[13px]">
                      <thead><tr className="border-b border-neutral-200"><th className={TH}>{__('Issue', 'rankcraft-seo')}</th><th className={cn(TH, 'hidden w-28 sm:table-cell')}>{__('Severity', 'rankcraft-seo')}</th><th className={cn(TH, 'w-20 text-right')}><span className="sr-only">{__('Action', 'rankcraft-seo')}</span></th></tr></thead>
                      <tbody>
                        {data.issues.slice(0, 8).map((i) => (
                          <tr key={i.title} className="border-b border-neutral-100 last:border-0 hover:bg-neutral-50/60">
                            <td className={TD}>
                              <p className="font-medium leading-5 text-neutral-900">{i.title}</p>
                              <p className="text-xs leading-5 text-neutral-500">{i.description}</p>
                              <span className="mt-1.5 inline-flex sm:hidden"><SeverityBadge severity={i.severity} /></span>
                            </td>
                            <td className={cn(TD, 'hidden sm:table-cell')}><SeverityBadge severity={i.severity} /></td>
                            <td className={cn(TD, 'text-right')}>
                              {(i.route || i.link) && <Button size="sm" variant="outline" onClick={() => (i.route ? navigate(i.route) : (window.location.href = i.link as string))}>{__('Fix', 'rankcraft-seo')}</Button>}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                ) : (
                  <div className="px-5 pb-5"><EmptyState icon={<ListChecks />} title={__('Nothing to fix right now', 'rankcraft-seo')} description={__('New recommendations appear as your content changes.', 'rankcraft-seo')} /></div>
                )}
              </TabsContent>

              <TabsContent value="keywords" className="mt-0">
                {data.keywords.length ? (
                  <div className="overflow-x-auto border-t border-neutral-200">
                    <table className="w-full border-collapse text-[13px]">
                      <thead><tr className="border-b border-neutral-200"><th className={TH}>{__('Focus keyword', 'rankcraft-seo')}</th><th className={cn(TH, 'hidden md:table-cell')}>{__('Page', 'rankcraft-seo')}</th><th className={cn(TH, 'w-24 text-right')}>{__('Score', 'rankcraft-seo')}</th></tr></thead>
                      <tbody>
                        {data.keywords.map((k) => (
                          <tr key={k.post_id + k.keyword} className="border-b border-neutral-100 last:border-0 hover:bg-neutral-50/60">
                            <td className={TD}>
                              <a href={k.edit} className="font-medium text-neutral-900 hover:underline hover:underline-offset-4">{k.keyword}</a>
                              <p className="truncate text-xs text-neutral-500 md:hidden">{k.title}</p>
                            </td>
                            <td className={cn(TD, 'hidden max-w-[320px] truncate text-neutral-600 md:table-cell')}>{k.title}</td>
                            <td className={cn(TD, 'text-right')}><ScorePill score={k.score} /></td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                ) : (
                  <div className="px-5 pb-5"><EmptyState icon={<Target />} title={__('No focus keywords yet', 'rankcraft-seo')} description={__('Set a focus keyword in the post editor’s RankCraft SEO panel.', 'rankcraft-seo')} /></div>
                )}
              </TabsContent>

              <TabsContent value="checks" className="mt-0">
                <div className="overflow-x-auto border-t border-neutral-200">
                  <table className="w-full border-collapse text-[13px]">
                    <thead><tr className="border-b border-neutral-200"><th className={TH}>{__('Check', 'rankcraft-seo')}</th><th className={cn(TH, 'w-24 text-right')}>{__('Value', 'rankcraft-seo')}</th><th className={cn(TH, 'w-12')}><span className="sr-only">{__('Open', 'rankcraft-seo')}</span></th></tr></thead>
                    <tbody>
                      {checks.map((r) => (
                        <tr key={r.label} className={cn('border-b border-neutral-100 last:border-0', r.route && 'cursor-pointer hover:bg-neutral-50/60')} onClick={r.route ? () => navigate(r.route as string) : undefined}>
                          <td className={TD}><p className="text-neutral-900">{r.label}</p>{r.hint && <p className="text-xs text-neutral-500">{r.hint}</p>}</td>
                          <td className={cn(TD, 'text-right font-medium tabular-nums text-neutral-900')}>{r.value}</td>
                          <td className={cn(TD, 'text-right')}>
                            {r.route && (
                              <button type="button" onClick={(e) => { e.stopPropagation(); navigate(r.route as string); }} className="inline-flex size-7 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-neutral-400 hover:bg-neutral-100 hover:text-neutral-900" aria-label={sprintf(/* translators: %s: check name */ __('Open: %s', 'rankcraft-seo'), r.label)}>
                                <ArrowRight className="size-3.5" />
                              </button>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </TabsContent>
            </>
          )}
        </div>
      </Tabs>
    </Card>
  );
}

/* ------------------------------------------------------------------ Activity */

function RecentActivity({ data }: { data: DashboardData | null }) {
  const { navigate, data: app } = useApp();
  return (
    <Card className={cn(CARD, 'flex h-full flex-col')} data-testid="dash-activity">
      <CardHeader>
        <CardTitle>{__('Recent activity', 'rankcraft-seo')}</CardTitle>
        <CardDescription>{__('Settings, imports, redirects and access changes.', 'rankcraft-seo')}</CardDescription>
      </CardHeader>
      <CardContent className="flex-1 pt-4">
        {!data ? <Skeleton className="h-48" /> : data.activity.length ? (
          <ul className="space-y-3">
            {data.activity.slice(0, 7).map((a) => (
              <li key={a.id} className="flex gap-3">
                <span className="mt-[7px] size-1.5 shrink-0 rounded-full bg-neutral-400" aria-hidden />
                <div className="min-w-0">
                  <p className="text-[13px] leading-5 text-neutral-950 [overflow-wrap:anywhere]">{a.message}</p>
                  <p className="text-xs text-muted-foreground">{relativeTime(a.date)}{a.user ? ` · ${a.user}` : ''}</p>
                </div>
              </li>
            ))}
          </ul>
        ) : (
          <EmptyState icon={<Activity />} title={__('No activity yet', 'rankcraft-seo')} description={__('Settings changes, imports and redirects are listed here.', 'rankcraft-seo')} />
        )}
      </CardContent>
      {app.canManage && data && data.activity.length > 0 && (
        <CardFooter className="justify-start">
          <Button size="sm" variant="ghost" className="-ml-2" onClick={() => navigate('settings?tab=other')}>{__('View activity log', 'rankcraft-seo')}<ArrowRight /></Button>
        </CardFooter>
      )}
    </Card>
  );
}

/* ------------------------------------------------------------------ Sitemap + modules */

function SitemapCard({ data, onRegenerate, regenerating }: { data: DashboardData | null; onRegenerate: () => void; regenerating: boolean }) {
  const { navigate } = useApp();
  return (
    <Card className={cn(CARD, 'flex h-full flex-col')} data-testid="dash-sitemap">
      <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
        <div className="min-w-0">
          <CardTitle>{__('Sitemap', 'rankcraft-seo')}</CardTitle>
          <CardDescription>{__('XML sitemap for search engines.', 'rankcraft-seo')}</CardDescription>
        </div>
        {data && <StatusBadge status={data.sitemap.enabled ? 'active' : 'inactive'}>{data.sitemap.enabled ? __('Active', 'rankcraft-seo') : __('Off', 'rankcraft-seo')}</StatusBadge>}
      </CardHeader>
      <CardContent className="flex-1 pt-4">
        {!data ? <Skeleton className="h-24" /> : data.sitemap.enabled ? (
          <div className="space-y-3">
            <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-neutral-200 bg-neutral-200">
              <div className="bg-white px-3 py-2.5"><dt className="text-xs text-neutral-500">{__('URLs', 'rankcraft-seo')}</dt><dd className="m-0 text-lg font-semibold tabular-nums text-neutral-950">{n(data.sitemap.total_urls)}</dd></div>
              <div className="bg-white px-3 py-2.5"><dt className="text-xs text-neutral-500">{__('Sitemaps', 'rankcraft-seo')}</dt><dd className="m-0 text-lg font-semibold tabular-nums text-neutral-950">{data.sitemap.sitemaps}</dd></div>
            </dl>
            <a href={data.sitemap.url} target="_blank" rel="noopener noreferrer" className="flex min-w-0 items-center gap-1.5 text-[13px] text-neutral-600 underline decoration-neutral-300 underline-offset-4 hover:text-neutral-900">
              <span className="truncate">{data.sitemap.url}</span><ArrowUpRight className="size-3 shrink-0" />
            </a>
          </div>
        ) : (
          <EmptyState icon={<Network />} title={__('XML sitemap is off', 'rankcraft-seo')} action={<Button size="sm" variant="outline" onClick={() => navigate('sitemap')}>{__('Turn on', 'rankcraft-seo')}</Button>} />
        )}
      </CardContent>
      {data?.sitemap.enabled && (
        <CardFooter>
          <Button size="sm" variant="ghost" onClick={() => navigate('sitemap')}>{__('Settings', 'rankcraft-seo')}</Button>
          <Button size="sm" variant="outline" onClick={onRegenerate} loading={regenerating}>{!regenerating && <RefreshCw />}{__('Regenerate', 'rankcraft-seo')}</Button>
        </CardFooter>
      )}
    </Card>
  );
}

function ModulesCard({ modules, canManage }: { modules: ModuleRow[] | null; canManage: boolean }) {
  const { navigate } = useApp();
  const mods = (modules ?? []).filter((m) => m.available);
  const on = mods.filter((m) => m.enabled).length;
  return (
    <Card data-testid="dash-modules">
      <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
        <div className="min-w-0">
          <CardTitle>{__('Modules', 'rankcraft-seo')}</CardTitle>
          <CardDescription>{modules ? sprintf(/* translators: 1: enabled, 2: total */ __('%1$d of %2$d on', 'rankcraft-seo'), on, mods.length) : __('Features you can turn on and off.', 'rankcraft-seo')}</CardDescription>
        </div>
        {canManage && <Button variant="link" size="sm" className="h-auto text-[13px]" onClick={() => navigate('modules')}>{__('Manage', 'rankcraft-seo')}</Button>}
      </CardHeader>
      <ul className="space-y-2 p-5 pt-3">
        {!modules ? Array.from({ length: 6 }, (_, i) => <li key={i}><Skeleton className="h-5" /></li>) : mods.map((m) => (
          <li key={m.id} className="flex items-center justify-between gap-4 text-[13px]" title={m.description}>
            <span className="flex min-w-0 items-center gap-2">
              {m.enabled ? <Check className="size-4 shrink-0 text-emerald-700" aria-label={__('On', 'rankcraft-seo')} /> : <Minus className="size-4 shrink-0 text-neutral-400" aria-label={__('Off', 'rankcraft-seo')} />}
              <span className="truncate">{m.label}</span>
            </span>
            <span className="shrink-0 text-muted-foreground">{m.enabled ? __('On', 'rankcraft-seo') : __('Off', 'rankcraft-seo')}</span>
          </li>
        ))}
      </ul>
    </Card>
  );
}

/* ------------------------------------------------------------------ Quick actions */

function QuickActions() {
  const { navigate } = useApp();
  const items = [
    { label: __('Analyze a page', 'rankcraft-seo'), icon: FileSearch, route: 'analyzer' },
    { label: __('Optimize content', 'rankcraft-seo'), icon: FileText, route: 'content' },
    { label: __('Fix missing ALT text', 'rankcraft-seo'), icon: ImageIcon, route: 'images' },
    { label: __('Import from another plugin', 'rankcraft-seo'), icon: Upload, route: 'import' },
  ];
  return (
    <Card data-testid="dash-quick">
      <CardHeader><CardTitle>{__('Quick actions', 'rankcraft-seo')}</CardTitle></CardHeader>
      <div className="p-2.5">
        {items.map((q) => (
          <button key={q.label} type="button" onClick={() => navigate(q.route)} className="flex h-10 w-full items-center gap-3 rounded-md px-2.5 text-left text-sm transition-colors hover:bg-accent [&_svg]:size-4">
            <q.icon className="text-neutral-700" /><span className="flex-1">{q.label}</span><ArrowRight className="text-muted-foreground" />
          </button>
        ))}
      </div>
    </Card>
  );
}

/* ------------------------------------------------------------------ Page */

export default function Dashboard() {
  const { navigate, data: app } = useApp();
  const [wizardHidden, setWizardHidden] = React.useState(false);
  const showWizard = app.canManage && !app.wizard?.completed && !app.wizard?.skipped && !wizardHidden;
  const { data, error, loading, reload } = useFetch<DashboardData>('dashboard');
  const modules = useFetch<ModuleRow[]>(app.canManage ? 'modules' : null);
  const [regenerating, setRegenerating] = React.useState(false);
  const Slots = registry.slot('dashboard.after-stats');

  if (error) return <ErrorState error={error} onRetry={reload} />;
  const c = data?.content;

  const regenerate = async () => {
    setRegenerating(true);
    try {
      await api.post('sitemap/regenerate');
      toast.success(__('Sitemap regenerated.', 'rankcraft-seo'));
      reload();
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setRegenerating(false);
    }
  };

  return (
    <div className="rankcraft-dashboard" data-testid="rankcraft-dashboard">
      <PageHeader
        title={__('Dashboard', 'rankcraft-seo')}
        description={__('Your site’s SEO health, search performance and what to work on next.', 'rankcraft-seo')}
        actions={
          <>
            <Button variant="outline" onClick={reload} loading={loading}>{!loading && <RefreshCw />}{__('Refresh', 'rankcraft-seo')}</Button>
            <Button onClick={() => navigate('analyzer')}><FileSearch />{__('Analyze a page', 'rankcraft-seo')}</Button>
          </>
        }
      />

      <div className="flex flex-col gap-6">
        {showWizard && (
          <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg bg-primary px-5 py-4 text-primary-foreground shadow-card">
            <div className="min-w-0">
              <p className="text-[15px] font-semibold">{__('Finish setting up RankCraft SEO', 'rankcraft-seo')}</p>
              <p className="mt-0.5 text-[13px] text-neutral-400">{__('The setup wizard configures your site type, sitemap, indexing and modules in about two minutes.', 'rankcraft-seo')}</p>
            </div>
            <div className="flex flex-wrap gap-2">
              <Button variant="ghost" className="text-neutral-300 hover:bg-white/10 hover:text-white" onClick={() => { setWizardHidden(true); void api.post('setup', { skip: true }).catch(() => undefined); }}>{__('Dismiss', 'rankcraft-seo')}</Button>
              <Button variant="secondary" onClick={() => navigate('wizard')}>{__('Start setup', 'rankcraft-seo')}<ArrowRight /></Button>
            </div>
          </div>
        )}

        {data && Object.keys(data.conflicts).length > 0 && (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-100 bg-amber-50 px-4 py-3 text-[13px] text-amber-800 shadow-card" role="alert">
            <p className="flex min-w-0 flex-1 items-start gap-2"><AlertTriangle className="mt-0.5 size-4 shrink-0" />{sprintf(/* translators: %s: plugin names */ __('%s is active. To avoid duplicate tags RankCraft SEO is not printing frontend SEO output. Import your data, then deactivate the other plugin.', 'rankcraft-seo'), Object.values(data.conflicts).join(', '))}</p>
            <Button size="sm" variant="outline" onClick={() => navigate('import')}>{__('Go to Import', 'rankcraft-seo')}</Button>
          </div>
        )}

        <Kpis data={data} loading={loading} />

        {Slots.length > 0 && <div className="space-y-4">{Slots.map((S, i) => <S key={i} />)}</div>}

        <SearchPerformance data={data} />

        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
          <div className="min-w-0 space-y-6">
            <Workboard data={data} />
            <div className="grid gap-6 md:grid-cols-2">
              <Health data={data} />
              <SitemapCard data={data} onRegenerate={regenerate} regenerating={regenerating} />
            </div>
          </div>
          <div className="min-w-0 space-y-6">
            <QuickActions />
            <RecentActivity data={data} />
            {app.canManage && <ModulesCard modules={modules.data ?? null} canManage={app.canManage} />}
          </div>
        </div>

        {data && !data.search && c && c.published === 0 && <p className="text-center text-xs text-neutral-400"><Search className="mr-1 inline size-3" />{__('Publish content to see SEO scores here.', 'rankcraft-seo')}</p>}
      </div>
    </div>
  );
}
