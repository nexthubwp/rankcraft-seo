import React from 'react';
import { Activity, AlertTriangle, ArrowRight, ArrowUpRight, FileSearch, FileText, Gauge, Image as ImageIcon, Info, Lightbulb, ListChecks, MousePointerClick, Network, Puzzle, RefreshCw, Search, Target, TrendingUp, Upload, XCircle, Eye } from 'lucide-react';
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useFetch } from '../hooks';
import type { ActivityItem, Issue } from '@/lib/types';
import { cn, relativeTime } from '@/lib/utils';
import { api } from '@/lib/api';
import { Badge, Button, Card, Skeleton } from '@/components/ui/primitives';
import { EmptyState, ErrorState, PageHeader, ScorePill, ScoreRing, SettingsCard, StatCard, StatusBadge } from '@/components/common';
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

/** Four headline metrics. Search metrics come from Google Search Console only; without it they say how to get them. */
function Headline({ data, loading }: { data: DashboardData | null; loading: boolean }) {
  const { navigate, data: app } = useApp();
  const c = data?.content;
  const s = data?.search ?? null;
  const rating = !c || !c.scored ? '' : c.average >= 80 ? __('Good', 'rankcraft-seo') : c.average >= 50 ? __('Needs work', 'rankcraft-seo') : __('Poor', 'rankcraft-seo');
  const connect = (
    <button type="button" onClick={() => navigate('analytics')} className="inline-flex items-center gap-1 font-medium text-neutral-900 underline decoration-neutral-300 underline-offset-4 hover:decoration-neutral-900">
      {app.features.search_console?.available === false ? __('Available with Search Console', 'rankcraft-seo') : __('Connect Search Console', 'rankcraft-seo')}
      <ArrowUpRight className="size-3" />
    </button>
  );
  if (loading && !data) return <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-[124px] rounded-lg" />)}</div>;
  return (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <StatCard label={__('SEO score', 'rankcraft-seo')} icon={<Gauge />} value={c && c.scored ? <>{c.average}<span className="text-base font-normal text-neutral-400">/100</span></> : '—'} hint={c ? (c.scored ? sprintf(/* translators: 1: rating, 2: analyzed items */ __('%1$s · average of %2$d analyzed items', 'rankcraft-seo'), rating, c.scored) : __('No content analyzed yet', 'rankcraft-seo')) : undefined} />
      <StatCard label={__('Organic traffic', 'rankcraft-seo')} icon={<MousePointerClick />} value={s ? n(s.clicks) : '—'} hint={s ? sprintf(/* translators: %s: date range */ __('Clicks from Google · %s', 'rankcraft-seo'), s.range ?? __('last 28 days', 'rankcraft-seo')) : connect} />
      <StatCard label={__('Search impressions', 'rankcraft-seo')} icon={<Eye />} value={s ? n(s.impressions) : '—'} hint={s ? sprintf(/* translators: %s: click-through rate */ __('CTR %s', 'rankcraft-seo'), `${(s.ctr * 100).toFixed(1)}%`) : __('From Google Search Console', 'rankcraft-seo')} />
      <StatCard label={__('Average position', 'rankcraft-seo')} icon={<TrendingUp />} value={s ? s.position.toFixed(1) : '—'} hint={s ? __('Across all queries', 'rankcraft-seo') : __('From Google Search Console', 'rankcraft-seo')} />
    </div>
  );
}

/** Score distribution as monochrome bars. */
function Distribution({ c }: { c: DashboardData['content'] }) {
  const total = Math.max(1, c.good + c.ok + c.poor + c.unscored);
  const rows = [
    { label: __('Good (80+)', 'rankcraft-seo'), value: c.good, fill: 'bg-black', route: 'content?status=good' },
    { label: __('Needs work (50–79)', 'rankcraft-seo'), value: c.ok, fill: 'bg-neutral-500', route: 'content?status=ok' },
    { label: __('Poor (under 50)', 'rankcraft-seo'), value: c.poor, fill: 'bg-neutral-300', route: 'content?status=poor' },
    { label: __('Not analyzed', 'rankcraft-seo'), value: c.unscored, fill: 'bg-neutral-100', route: 'content?status=unscored' },
  ];
  const { navigate } = useApp();
  return (
    <ul className="flex flex-col gap-3">
      {rows.map((r) => (
        <li key={r.label}>
          <button type="button" onClick={() => navigate(r.route)} className="group w-full text-left">
            <div className="mb-1 flex items-center justify-between text-[13px]"><span className="text-neutral-600 group-hover:text-neutral-900">{r.label}</span><span className="font-medium tabular-nums text-neutral-900">{r.value}</span></div>
            <div className="h-1.5 w-full overflow-hidden rounded-full bg-neutral-100"><div className={cn('h-full rounded-full', r.fill)} style={{ width: `${(r.value / total) * 100}%` }} /></div>
          </button>
        </li>
      ))}
    </ul>
  );
}

function HealthRow({ label, value, hint, route }: { label: string; value: React.ReactNode; hint?: string; route?: string }) {
  const { navigate } = useApp();
  const inner = (
    <>
      <span className="min-w-0"><span className="block text-[13px] text-neutral-900">{label}</span>{hint && <span className="block text-xs text-neutral-500">{hint}</span>}</span>
      <span className="flex items-center gap-2 text-sm font-medium tabular-nums text-neutral-900">{value}{route && <ArrowRight className="size-3.5 text-neutral-300 transition-colors group-hover:text-neutral-900" />}</span>
    </>
  );
  return route ? (
    <li><button type="button" onClick={() => navigate(route)} className="group flex w-full items-center justify-between gap-3 py-2.5 text-left">{inner}</button></li>
  ) : (
    <li className="flex items-center justify-between gap-3 py-2.5">{inner}</li>
  );
}

function IssueRow({ issue }: { issue: Issue }) {
  const { navigate } = useApp();
  const Icon = issue.severity === 'critical' ? XCircle : issue.severity === 'warning' ? AlertTriangle : Info;
  return (
    <li className="flex items-start gap-3 py-3">
      <span className={cn('mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-md border border-solid', issue.severity === 'critical' ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-200 text-neutral-600')}><Icon className="size-3.5" /></span>
      <div className="min-w-0 flex-1">
        <p className="text-[13px] font-medium leading-5 text-neutral-900">{issue.title}</p>
        <p className="text-xs leading-5 text-neutral-500">{issue.description}</p>
      </div>
      {(issue.route || issue.link) && (
        <Button size="sm" variant="outline" onClick={() => (issue.route ? navigate(issue.route) : (window.location.href = issue.link as string))}>{__('Fix', 'rankcraft-seo')}</Button>
      )}
    </li>
  );
}

function TrafficChart({ chart }: { chart: { date: string; clicks: number; impressions: number }[] }) {
  return (
    <div className="h-[220px] w-full">
      <ResponsiveContainer width="100%" height="100%">
        <AreaChart data={chart} margin={{ left: -16, right: 8, top: 8, bottom: 0 }}>
          <defs>
            <linearGradient id="nxClicks" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stopColor="#000" stopOpacity={0.12} /><stop offset="100%" stopColor="#000" stopOpacity={0} /></linearGradient>
          </defs>
          <CartesianGrid stroke="#F5F5F5" vertical={false} />
          <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} minTickGap={28} />
          <YAxis tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} allowDecimals={false} />
          <Tooltip contentStyle={{ borderRadius: 8, border: '1px solid #E5E5E5', fontSize: 12, boxShadow: 'none' }} />
          <Area type="monotone" dataKey="clicks" name={__('Clicks', 'rankcraft-seo')} stroke="#000" strokeWidth={2} fill="url(#nxClicks)" />
        </AreaChart>
      </ResponsiveContainer>
    </div>
  );
}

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

  const mods = (modules.data ?? []).filter((m) => m.available);
  const enabledCount = mods.filter((m) => m.enabled).length;

  return (
    <div>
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

      {showWizard && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-lg bg-neutral-900 p-5 text-white">
          <div className="min-w-0">
            <p className="text-[15px] font-semibold">{__('Finish setting up RankCraft SEO', 'rankcraft-seo')}</p>
            <p className="mt-0.5 text-[13px] text-neutral-400">{__('The setup wizard configures your site type, sitemap, indexing and modules in about two minutes.', 'rankcraft-seo')}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button variant="ghost" className="text-neutral-300 hover:bg-white/10 hover:text-white" onClick={() => { setWizardHidden(true); void api.post('setup', { skip: true }).catch(() => undefined); }}>{__('Dismiss', 'rankcraft-seo')}</Button>
            <Button variant="outline" className="border-white" onClick={() => navigate('wizard')}>{__('Start setup', 'rankcraft-seo')}<ArrowRight /></Button>
          </div>
        </div>
      )}

      {data && Object.keys(data.conflicts).length > 0 && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-neutral-900 bg-white px-4 py-3 text-[13px]">
          <p className="min-w-0 flex-1">{sprintf(/* translators: %s: plugin names */ __('%s is active. To avoid duplicate tags RankCraft SEO is not printing frontend SEO output. Import your data, then deactivate the other plugin.', 'rankcraft-seo'), Object.values(data.conflicts).join(', '))}</p>
          <Button size="sm" variant="outline" onClick={() => navigate('import')}>{__('Go to Import', 'rankcraft-seo')}</Button>
        </div>
      )}

      <Headline data={data} loading={loading} />

      {Slots.length > 0 && <div className="mt-4 space-y-4">{Slots.map((S, i) => <S key={i} />)}</div>}

      {/* SEO health + recommendations */}
      <div className="mt-4 grid gap-4 xl:grid-cols-3">
        <SettingsCard className="xl:col-span-2" icon={<Gauge />} title={__('SEO health', 'rankcraft-seo')} description={__('Calculated from your published content and settings — no external data.', 'rankcraft-seo')} actions={<Button size="sm" variant="outline" onClick={() => navigate('content')}>{__('Open Content SEO', 'rankcraft-seo')}</Button>}>
          {!c ? <Skeleton className="h-56" /> : (
            <div className="grid items-start gap-6 md:grid-cols-[auto_1fr_1fr]">
              <div className="flex justify-center"><ScoreRing score={c.average} size={132} stroke={10} /></div>
              <div><p className="mb-3 text-xs font-medium uppercase tracking-[0.06em] text-neutral-400">{__('Score distribution', 'rankcraft-seo')}</p><Distribution c={c} /></div>
              <div>
                <p className="mb-1 text-xs font-medium uppercase tracking-[0.06em] text-neutral-400">{__('Checks', 'rankcraft-seo')}</p>
                <ul className="divide-y divide-neutral-100">
                  <HealthRow label={__('Indexable pages', 'rankcraft-seo')} value={c.indexable} hint={sprintf(/* translators: %d: count */ __('of %d published', 'rankcraft-seo'), c.published)} />
                  <HealthRow label={__('Missing meta description', 'rankcraft-seo')} value={c.missing_description} route="content?status=no_description" />
                  <HealthRow label={__('Missing focus keyword', 'rankcraft-seo')} value={c.missing_keyword} route="content?status=no_keyword" />
                  <HealthRow label={__('Set to noindex', 'rankcraft-seo')} value={c.noindex} route="content?status=noindex" />
                  {data && <HealthRow label={__('Image ALT coverage', 'rankcraft-seo')} value={`${data.images.alt_coverage}%`} route="images" />}
                </ul>
              </div>
            </div>
          )}
        </SettingsCard>

        <SettingsCard icon={<Lightbulb />} title={__('Recommendations', 'rankcraft-seo')} description={__('Most important first', 'rankcraft-seo')} actions={data && data.issues.length > 0 ? <Badge>{data.issues.length}</Badge> : undefined}>
          {!data ? <Skeleton className="h-48" /> : data.issues.length ? (
            <ul className="-my-3 divide-y divide-neutral-100">{data.issues.slice(0, 6).map((i) => <IssueRow key={i.title} issue={i} />)}</ul>
          ) : (
            <EmptyState icon={<ListChecks />} title={__('Nothing to fix right now', 'rankcraft-seo')} description={__('New recommendations appear as your content changes.', 'rankcraft-seo')} />
          )}
        </SettingsCard>
      </div>

      {/* Content performance + activity */}
      <div className="mt-4 grid gap-4 xl:grid-cols-3">
        <SettingsCard className="xl:col-span-2" icon={<Target />} title={__('Content performance', 'rankcraft-seo')} description={data?.search?.chart?.length ? __('Clicks from Google search, and the on-page score of your focus keywords.', 'rankcraft-seo') : __('On-page score of the pages you set focus keywords for.', 'rankcraft-seo')}>
          {!data ? <Skeleton className="h-56" /> : (
            <div className="space-y-5">
              {data.search?.chart && data.search.chart.length > 1 && <TrafficChart chart={data.search.chart} />}
              {data.keywords.length ? (
                <ul className="divide-y divide-neutral-100">
                  {data.keywords.map((k) => (
                    <li key={k.post_id + k.keyword} className="flex items-center justify-between gap-3 py-2.5">
                      <div className="min-w-0">
                        <a href={k.edit} className="block truncate text-[13px] font-medium text-neutral-900 hover:underline hover:underline-offset-4">{k.keyword}</a>
                        <p className="truncate text-xs text-neutral-500">{k.title}</p>
                      </div>
                      <ScorePill score={k.score} />
                    </li>
                  ))}
                </ul>
              ) : (
                <EmptyState icon={<Target />} title={__('No focus keywords yet', 'rankcraft-seo')} description={__('Set a focus keyword in the post editor’s RankCraft SEO panel.', 'rankcraft-seo')} action={<Button size="sm" variant="outline" onClick={() => navigate('content')}>{__('Open Content SEO', 'rankcraft-seo')}</Button>} />
              )}
            </div>
          )}
        </SettingsCard>

        <SettingsCard icon={<Activity />} title={__('Recent SEO activity', 'rankcraft-seo')}>
          {!data ? <Skeleton className="h-48" /> : data.activity.length ? (
            <ol className="relative -my-1 border-l border-neutral-200 pl-4">
              {data.activity.slice(0, 7).map((a) => (
                <li key={a.id} className="relative py-1.5">
                  <span className="absolute -left-[21px] top-[11px] size-2 rounded-full border-2 border-solid border-white bg-neutral-900" aria-hidden />
                  <p className="text-[13px] leading-5 text-neutral-900 [overflow-wrap:anywhere]">{a.message}</p>
                  <p className="text-xs text-neutral-500">{relativeTime(a.date)}{a.user ? ` · ${a.user}` : ''}</p>
                </li>
              ))}
            </ol>
          ) : (
            <EmptyState icon={<Activity />} title={__('No activity yet', 'rankcraft-seo')} description={__('Settings changes, imports and redirects are listed here.', 'rankcraft-seo')} />
          )}
        </SettingsCard>
      </div>

      {/* Sitemap + modules */}
      <div className="mt-4 grid gap-4 xl:grid-cols-3">
        <SettingsCard icon={<Network />} title={__('Sitemap', 'rankcraft-seo')} actions={data ? <StatusBadge status={data.sitemap.enabled ? 'active' : 'inactive'}>{data.sitemap.enabled ? __('Active', 'rankcraft-seo') : __('Off', 'rankcraft-seo')}</StatusBadge> : undefined}
          footer={data?.sitemap.enabled ? <><Button size="sm" variant="ghost" onClick={() => navigate('sitemap')}>{__('Settings', 'rankcraft-seo')}</Button><Button size="sm" variant="outline" onClick={regenerate} loading={regenerating}>{!regenerating && <RefreshCw />}{__('Regenerate', 'rankcraft-seo')}</Button></> : undefined}>
          {!data ? <Skeleton className="h-24" /> : data.sitemap.enabled ? (
            <div className="space-y-3">
              <div className="grid grid-cols-2 gap-3">
                <div className="rounded-md bg-neutral-50 p-3"><p className="text-xs text-neutral-500">{__('URLs', 'rankcraft-seo')}</p><p className="text-lg font-semibold tabular-nums">{n(data.sitemap.total_urls)}</p></div>
                <div className="rounded-md bg-neutral-50 p-3"><p className="text-xs text-neutral-500">{__('Sitemaps', 'rankcraft-seo')}</p><p className="text-lg font-semibold tabular-nums">{data.sitemap.sitemaps}</p></div>
              </div>
              <a href={data.sitemap.url} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5 truncate text-[13px] text-neutral-600 underline decoration-neutral-300 underline-offset-4 hover:text-neutral-900">{data.sitemap.url}<ArrowUpRight className="size-3 shrink-0" /></a>
            </div>
          ) : (
            <EmptyState icon={<Network />} title={__('XML sitemap is off', 'rankcraft-seo')} action={<Button size="sm" variant="outline" onClick={() => navigate('sitemap')}>{__('Turn on', 'rankcraft-seo')}</Button>} />
          )}
        </SettingsCard>

        <SettingsCard className="xl:col-span-2" icon={<Puzzle />} title={__('Module status', 'rankcraft-seo')} description={modules.data ? sprintf(/* translators: 1: enabled, 2: total */ __('%1$d of %2$d modules on', 'rankcraft-seo'), enabledCount, mods.length) : undefined} actions={app.canManage ? <Button size="sm" variant="outline" onClick={() => navigate('modules')}>{__('Manage', 'rankcraft-seo')}</Button> : undefined}>
          {!modules.data ? <Skeleton className="h-28" /> : (
            <ul className="grid gap-x-6 sm:grid-cols-2">
              {mods.map((m) => (
                <li key={m.id} className="flex items-center justify-between gap-3 border-b border-neutral-100 py-2.5">
                  <span className="min-w-0 truncate text-[13px] text-neutral-900" title={m.description}>{m.label}</span>
                  <StatusBadge status={m.enabled ? 'active' : 'inactive'}>{m.enabled ? __('On', 'rankcraft-seo') : __('Off', 'rankcraft-seo')}</StatusBadge>
                </li>
              ))}
            </ul>
          )}
        </SettingsCard>
      </div>

      {/* Quick actions */}
      <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {[
          { label: __('Analyze a page', 'rankcraft-seo'), hint: __('Score any URL on this site', 'rankcraft-seo'), icon: FileSearch, route: 'analyzer' },
          { label: __('Optimize content', 'rankcraft-seo'), hint: __('Titles, descriptions, keywords', 'rankcraft-seo'), icon: FileText, route: 'content' },
          { label: __('Fix missing ALT text', 'rankcraft-seo'), hint: __('Image SEO', 'rankcraft-seo'), icon: ImageIcon, route: 'images' },
          { label: __('Import from another plugin', 'rankcraft-seo'), hint: __('Yoast, Rank Math, AIOSEO, SEOPress', 'rankcraft-seo'), icon: Upload, route: 'import' },
        ].map((q) => (
          <Card key={q.label} className="transition-colors hover:border-neutral-400">
            <button type="button" onClick={() => navigate(q.route)} className="flex w-full items-center gap-3 p-4 text-left">
              <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-md border border-neutral-200"><q.icon className="size-4" /></span>
              <span className="min-w-0 flex-1"><span className="block text-[13px] font-medium text-neutral-900">{q.label}</span><span className="block truncate text-xs text-neutral-500">{q.hint}</span></span>
              <ArrowRight className="size-4 shrink-0 text-neutral-300" />
            </button>
          </Card>
        ))}
      </div>
      {data && !data.search && c && c.published === 0 && <p className="mt-6 text-center text-xs text-neutral-400"><Search className="mr-1 inline size-3" />{__('Publish content to see SEO scores here.', 'rankcraft-seo')}</p>}
    </div>
  );
}
