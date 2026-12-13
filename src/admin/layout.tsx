/**
 * RankCraft SEO app shell: AppSidebar, AppHeader (breadcrumb, search, notifications,
 * help, account, plan), mobile navigation drawer and the sticky save bar.
 */
import React, { useMemo, useState } from 'react';
import {
  ArrowLeftRight, Bell, BookOpen, Braces, ChartLine, ChevronDown, ChevronRight, CircleHelp, ExternalLink, FileSearch, FileText, FileX, Heading, Image as ImageIcon, Info,
  LayoutDashboard, Link2, ListChecks, Lock, MapPin, Menu, Mic, Network, Newspaper, PlayCircle, Puzzle, Search, Settings, Settings2, Shuffle, ShoppingBag, Sparkles, TrendingUp, User, Wrench, AlertTriangle, XCircle, BarChart3, Cloud,
} from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from './context';
import { api } from '@/lib/api';
import type { Issue } from '@/lib/types';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Kbd } from '@/components/ui/data';
import {
  Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger,
  Popover, PopoverContent, PopoverTrigger, Sheet, SheetContent, SheetTitle,
} from '@/components/ui/overlay';

const PRO_ROUTES: Record<string, string> = { redirections: 'redirects', local: 'local_seo', woocommerce: 'woocommerce_seo', ai: 'ai', analytics: 'search_console' };

/* ------------------------------------------------------------------ Navigation model */
type Icon = React.ComponentType<{ className?: string }>;
interface NavItem { key: string; route: string; tab?: string; label: string; icon: Icon; proOnly?: boolean; description?: string }
interface NavGroup { label: string; items: NavItem[] }

const ICONS: Record<string, Icon> = {
  dashboard: LayoutDashboard, analyzer: FileSearch, content: FileText, titles: Heading, schema: Braces, sitemap: Network, redirections: Shuffle, images: ImageIcon,
  'link-tools': Link2, local: MapPin, woocommerce: ShoppingBag, ai: Sparkles, analytics: ChartLine, 'rank-tracker': TrendingUp, settings: Settings, import: ArrowLeftRight,
  modules: Puzzle, status: Wrench, 'news-sitemap': Newspaper, 'video-sitemap': PlayCircle, podcast: Mic, reports: BarChart3, 'pro-settings': Settings2, hub: Cloud,
};

/** Groups and order. Routes that are not registered on this site are skipped, except Pro-only items (shown locked). */
const LAYOUT: { label: string; items: (string | [string, string, string] | ['pro', string])[] }[] = [
  { label: __('Overview', 'rankcraft-seo'), items: ['dashboard', 'analytics', ['pro', 'rank-tracker'], 'reports'] },
  { label: __('Optimize', 'rankcraft-seo'), items: ['analyzer', 'content', 'titles', 'schema', 'images', ['pro', 'link-tools'], 'ai'] },
  { label: __('Technical SEO', 'rankcraft-seo'), items: ['sitemap', 'news-sitemap', 'video-sitemap', 'podcast', 'redirections', ['redirections', '404', __('404 Monitor', 'rankcraft-seo')]] },
  { label: __('Business', 'rankcraft-seo'), items: ['local', 'woocommerce'] },
  { label: __('System', 'rankcraft-seo'), items: ['settings', 'modules', 'import', 'status', 'pro-settings', 'hub'] },
];
const PRO_ONLY: Record<string, { label: string; description: string }> = {
  'rank-tracker': { label: __('Rank Tracker', 'rankcraft-seo'), description: __('Track positions, groups and search visibility for the keywords you choose, from your own Search Console data.', 'rankcraft-seo') },
  'link-tools': { label: __('Link Tools', 'rankcraft-seo'), description: __('Find orphan content and broken links, edit SEO metadata in bulk with CSV, and analyze competitor pages.', 'rankcraft-seo') },
};

function useNav(): NavGroup[] {
  const { data } = useApp();
  return useMemo(() => {
    const pages = new Map(data.pages.map((p) => [p.route, p]));
    const used = new Set<string>(['wizard']);
    const groups: NavGroup[] = LAYOUT.map((g) => ({
      label: g.label,
      items: g.items.flatMap((it): NavItem[] => {
        if (typeof it === 'string') {
          const p = pages.get(it);
          if (!p) return [];
          used.add(it);
          return [{ key: it, route: it, label: p.label, icon: ICONS[it] ?? FileText }];
        }
        if (it[0] === 'pro') {
          const route = it[1];
          const p = pages.get(route);
          used.add(route);
          if (p) return [{ key: route, route, label: p.label, icon: ICONS[route] ?? FileText }];
          return [{ key: route, route, label: PRO_ONLY[route].label, icon: ICONS[route] ?? FileText, proOnly: true, description: PRO_ONLY[route].description }];
        }
        const [route, tab, label] = it as [string, string, string];
        if (!pages.has(route) || (tab === '404' && data.modules && data.modules.monitor_404 === false)) return [];
        return [{ key: `${route}-${tab}`, route, tab, label, icon: FileX }];
      }),
    }));
    // Pages registered by extensions that the layout does not know yet.
    const extra = data.pages.filter((p) => !used.has(p.route));
    if (extra.length) groups[groups.length - 1].items.push(...extra.map((p) => ({ key: p.route, route: p.route, label: p.label, icon: ICONS[p.route] ?? FileText })));
    return groups.filter((g) => g.items.length);
  }, [data.pages, data.modules]);
}

function isActive(item: NavItem, route: string, params: URLSearchParams): boolean {
  if (item.route !== route) return false;
  const tab = params.get('tab');
  if (item.tab) return tab === item.tab;
  if (route === 'redirections') return tab !== '404';
  return true;
}

/* ------------------------------------------------------------------ Logo */
export function RankCraftMark({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 32" className={cn('size-7 shrink-0', className)} aria-hidden="true">
      <rect width="32" height="32" rx="8" fill="#000" />
      <path fill="#fff" fillRule="evenodd" d="M9.5 8H17a5 5 0 0 1 2.5 9.33L23 24h-4l-3-6h-3v6H9.5zM13 11v4h3.8a2 2 0 0 0 0-4z" />
    </svg>
  );
}

function PlanBadge() {
  const { data } = useApp();
  const pro = Boolean(data.pro?.active);
  return pro ? <Badge variant="pro">PRO</Badge> : <Badge variant="outline">{__('Free', 'rankcraft-seo')}</Badge>;
}

/* ------------------------------------------------------------------ Sidebar */
function ProLockedDialog({ item, onClose }: { item: NavItem | null; onClose: () => void }) {
  const { data, navigate } = useApp();
  return (
    <Dialog open={!!item} onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <div className="mb-2 inline-flex size-10 items-center justify-center rounded-lg border border-neutral-200"><Lock className="size-4" aria-hidden /></div>
          <DialogTitle className="flex items-center gap-2">{item?.label} <Badge variant="pro">PRO</Badge></DialogTitle>
          <DialogDescription>{item?.description}</DialogDescription>
        </DialogHeader>
        <p className="text-[13px] leading-5 text-neutral-500">{__('RankCraft SEO Pro is included with an eligible NextPress Hub membership. Your existing settings and data are kept either way.', 'rankcraft-seo')}</p>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>{__('Close', 'rankcraft-seo')}</Button>
          {data.proInstalled ? (
            <Button onClick={() => { onClose(); navigate('hub'); }}>{__('Check membership', 'rankcraft-seo')}</Button>
          ) : data.showUpgrade && data.upgradeUrl ? (
            <Button asChild><a href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">{__('Learn about Pro', 'rankcraft-seo')}<ExternalLink /></a></Button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function SidebarNav({ onNavigate }: { onNavigate?: () => void }) {
  const { data, route, params, navigate } = useApp();
  const groups = useNav();
  const [locked, setLocked] = useState<NavItem | null>(null);
  return (
    <>
      <nav className="flex flex-col gap-5 px-3 py-4" aria-label={__('RankCraft SEO', 'rankcraft-seo')}>
        {groups.map((g) => (
          <div key={g.label}>
            <p className="mb-1 px-2 text-[11px] font-medium uppercase tracking-[0.06em] text-neutral-400">{g.label}</p>
            <ul className="flex flex-col gap-0.5">
              {g.items.map((it) => {
                const active = isActive(it, route, params);
                const ItemIcon = it.icon;
                const proLocked = it.proOnly || (PRO_ROUTES[it.route] === 'ai' && data.features.ai && !data.features.ai.available);
                return (
                  <li key={it.key}>
                    <button
                      type="button"
                      onClick={() => {
                        if (it.proOnly) { setLocked(it); return; }
                        navigate(it.tab ? `${it.route}?tab=${it.tab}` : it.route);
                        onNavigate?.();
                      }}
                      aria-current={active ? 'page' : undefined}
                      className={cn(
                        'group flex h-8 w-full items-center gap-2.5 rounded-md px-2 text-left text-[13px] transition-colors',
                        active ? 'bg-neutral-900 font-medium text-white' : 'text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900'
                      )}
                    >
                      <ItemIcon className={cn('size-4 shrink-0', active ? 'text-white' : 'text-neutral-400 group-hover:text-neutral-900')} />
                      <span className="min-w-0 flex-1 truncate">{it.label}</span>
                      {proLocked && <span className={cn('rounded border border-solid px-1 text-[9px] font-semibold leading-[14px] tracking-wide', active ? 'border-white/40 text-white' : 'border-neutral-300 text-neutral-500')}>PRO</span>}
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        ))}
      </nav>
      <ProLockedDialog item={locked} onClose={() => setLocked(null)} />
    </>
  );
}

function SidebarFooter() {
  const { data, navigate } = useApp();
  const pro = data.pro;
  return (
    <div className="border-t border-neutral-200 p-3">
      <div className="rounded-lg border border-neutral-200 p-3">
        <div className="flex items-center justify-between gap-2">
          <p className="text-[13px] font-medium text-neutral-900">{pro?.active ? __('RankCraft SEO Pro', 'rankcraft-seo') : __('RankCraft SEO Free', 'rankcraft-seo')}</p>
          <PlanBadge />
        </div>
        <p className="mt-1 text-xs leading-5 text-neutral-500">
          {pro?.active ? (pro.plan ? sprintf(/* translators: %s: plan name */ __('Membership: %s', 'rankcraft-seo'), pro.plan) : __('Membership active', 'rankcraft-seo')) : data.proInstalled ? (pro?.message || __('Pro is installed but not active.', 'rankcraft-seo')) : sprintf(/* translators: %s: version */ __('Version %s', 'rankcraft-seo'), data.version)}
        </p>
        {data.proInstalled && !pro?.active && <Button size="sm" variant="outline" className="mt-2 w-full" onClick={() => navigate('hub')}>{__('Check membership', 'rankcraft-seo')}</Button>}
      </div>
    </div>
  );
}

function Brand() {
  const { navigate } = useApp();
  return (
    <button type="button" onClick={() => navigate('dashboard')} className="flex items-center gap-2.5" aria-label={__('RankCraft SEO dashboard', 'rankcraft-seo')}>
      <RankCraftMark />
      <span className="text-[15px] font-semibold tracking-[-0.01em] text-neutral-900">RankCraft SEO</span>
    </button>
  );
}

export function AppSidebar() {
  return (
    <aside className="sticky top-8 hidden h-[calc(100vh-32px)] w-[248px] shrink-0 flex-col border-r border-neutral-200 bg-white xl:flex">
      <div className="flex h-14 shrink-0 items-center border-b border-neutral-200 px-5"><Brand /></div>
      <div className="nx-scroll min-h-0 flex-1 overflow-y-auto"><SidebarNav /></div>
      <SidebarFooter />
    </aside>
  );
}

/* ------------------------------------------------------------------ Header pieces */
function useSearchIndex() {
  const { data } = useApp();
  return useMemo(() => {
    const items: { label: string; hint: string; route: string; keywords: string }[] = data.pages.filter((p) => p.route !== 'wizard').map((p) => ({ label: p.label, hint: __('Page', 'rankcraft-seo'), route: p.route, keywords: p.label }));
    const sections: [string, string, string][] = [
      [__('Separator & homepage title', 'rankcraft-seo'), 'titles?tab=global', 'separator home title description'],
      [__('Knowledge graph & logo', 'rankcraft-seo'), 'titles?tab=global', 'organization person logo social profiles'],
      [__('Social sharing (Open Graph, Twitter)', 'rankcraft-seo'), 'titles?tab=global', 'facebook og image twitter card'],
      [__('Author archives', 'rankcraft-seo'), 'titles?tab=authors', 'author archive noindex'],
      [__('Date, search & 404 titles', 'rankcraft-seo'), 'titles?tab=archives', 'archive date search 404 paginated'],
      [__('Sitemap settings', 'rankcraft-seo'), 'sitemap', 'xml sitemap exclude images'],
      [__('404 Monitor', 'rankcraft-seo'), 'redirections?tab=404', '404 not found monitor log'],
      [__('Robots.txt editor', 'rankcraft-seo'), 'settings?tab=advanced', 'robots txt crawl'],
      [__('Breadcrumbs', 'rankcraft-seo'), 'settings?tab=breadcrumbs', 'breadcrumb trail shortcode'],
      [__('Webmaster verification', 'rankcraft-seo'), 'settings?tab=webmaster', 'google bing yandex verification console'],
      [__('Role Manager', 'rankcraft-seo'), 'settings?tab=roles', 'roles capabilities permissions'],
      [__('Uninstall & data removal', 'rankcraft-seo'), 'settings?tab=other', 'uninstall delete data'],
      [__('Import from Yoast, Rank Math, AIOSEO', 'rankcraft-seo'), 'import', 'migrate import yoast rank math aioseo'],
      [__('Export / backup SEO data', 'rankcraft-seo'), 'import?tab=export', 'export backup json restore'],
      [__('Missing image ALT text', 'rankcraft-seo'), 'images', 'alt image media'],
      [__('JSON-LD schema preview', 'rankcraft-seo'), 'schema', 'schema structured data json-ld'],
    ];
    sections.forEach(([label, route, keywords]) => items.push({ label, hint: __('Setting', 'rankcraft-seo'), route, keywords }));
    return items;
  }, [data.pages]);
}

function GlobalSearch() {
  const { navigate } = useApp();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [active, setActive] = useState(0);
  const index = useSearchIndex();
  const results = useMemo(() => {
    const s = q.trim().toLowerCase();
    return (s ? index.filter((i) => (i.label + ' ' + i.keywords).toLowerCase().includes(s)) : index.slice(0, 8)).slice(0, 10);
  }, [q, index]);
  React.useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      // "/" opens search (Ctrl/Cmd+K belongs to the WordPress command palette).
      const t = e.target as HTMLElement | null;
      const typing = !!t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName));
      if (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) {
        e.preventDefault();
        setOpen(true);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, []);
  const go = (route: string) => {
    setOpen(false);
    setQ('');
    navigate(route);
  };
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} className="hidden h-9 w-60 items-center gap-2 rounded-md border border-solid border-neutral-200 bg-white px-3 text-left text-[13px] text-neutral-500 transition-colors hover:bg-neutral-50 md:flex">
        <Search className="size-4" aria-hidden />
        <span className="flex-1">{__('Search…', 'rankcraft-seo')}</span>
        <Kbd>/</Kbd>
      </button>
      <Button variant="ghost" size="icon" className="md:hidden" onClick={() => setOpen(true)} aria-label={__('Search', 'rankcraft-seo')}><Search /></Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent hideClose className="top-[18%] max-w-[560px] translate-y-0 gap-0 overflow-hidden p-0 data-[state=open]:animate-nx-fade">
          <DialogTitle className="sr-only">{__('Search RankCraft SEO', 'rankcraft-seo')}</DialogTitle>
          <div className="flex items-center gap-2 border-b border-neutral-200 px-3">
            <Search className="size-4 shrink-0 text-neutral-400" aria-hidden />
            <Input
              autoFocus
              value={q}
              className="h-12 border-0 px-1 shadow-none focus:ring-0"
              placeholder={__('Search pages and settings…', 'rankcraft-seo')}
              onChange={(e) => { setQ(e.target.value); setActive(0); }}
              onKeyDown={(e) => {
                if (e.key === 'ArrowDown') { e.preventDefault(); setActive((a) => Math.min(results.length - 1, a + 1)); }
                if (e.key === 'ArrowUp') { e.preventDefault(); setActive((a) => Math.max(0, a - 1)); }
                if (e.key === 'Enter' && results[active]) go(results[active].route);
              }}
              aria-label={__('Search', 'rankcraft-seo')}
            />
          </div>
          <ul className="max-h-80 overflow-y-auto p-1.5" role="listbox">
            {results.length === 0 && <li className="px-3 py-8 text-center text-sm text-neutral-500">{__('No matches.', 'rankcraft-seo')}</li>}
            {results.map((r, i) => (
              <li key={r.label + r.route} role="option" aria-selected={i === active}>
                <button type="button" onMouseEnter={() => setActive(i)} onClick={() => go(r.route)} className={cn('flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-[13px]', i === active ? 'bg-neutral-100 text-neutral-900' : 'text-neutral-700')}>
                  <span>{r.label}</span>
                  <span className="text-xs text-neutral-400">{r.hint}</span>
                </button>
              </li>
            ))}
          </ul>
        </DialogContent>
      </Dialog>
    </>
  );
}

function Notifications() {
  const { navigate, data } = useApp();
  const [issues, setIssues] = useState<Issue[] | null>(null);
  const [open, setOpen] = useState(false);
  React.useEffect(() => {
    if (!data.canManage) return;
    api.get<{ issues: Issue[] }>('dashboard').then((d) => setIssues(d.issues)).catch(() => setIssues([]));
  }, [data.canManage]);
  const important = (issues ?? []).filter((i) => i.severity !== 'info');
  if (!data.canManage) return null;
  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button variant="ghost" size="icon" className="relative" aria-label={sprintf(/* translators: %d: count */ __('Notifications (%d)', 'rankcraft-seo'), important.length)}>
          <Bell />
          {important.length > 0 && <span className="absolute right-1.5 top-1.5 flex min-w-4 items-center justify-center rounded-full bg-black px-1 text-[10px] font-semibold leading-4 text-white">{important.length}</span>}
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-96 p-0">
        <div className="border-b border-neutral-200 px-4 py-3"><p className="text-sm font-semibold">{__('Notifications', 'rankcraft-seo')}</p></div>
        <ul className="max-h-96 divide-y divide-neutral-100 overflow-y-auto">
          {issues === null && <li className="px-4 py-6 text-center text-sm text-neutral-500">{__('Loading…', 'rankcraft-seo')}</li>}
          {issues?.length === 0 && <li className="px-4 py-6 text-center text-sm text-neutral-500">{__('All clear. No issues found.', 'rankcraft-seo')}</li>}
          {issues?.map((i) => {
            const IssueIcon = i.severity === 'critical' ? XCircle : i.severity === 'warning' ? AlertTriangle : Info;
            return (
              <li key={i.title}>
                <button type="button" className="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-neutral-50" onClick={() => { setOpen(false); if (i.route) navigate(i.route); else if (i.link) window.location.href = i.link; }}>
                  <IssueIcon className={cn('mt-0.5 size-4 shrink-0', i.severity === 'critical' ? 'text-neutral-900' : 'text-neutral-400')} />
                  <span className="min-w-0"><span className="block text-[13px] font-medium text-neutral-900">{i.title}</span><span className="block text-xs leading-5 text-neutral-500">{i.description}</span></span>
                </button>
              </li>
            );
          })}
        </ul>
      </PopoverContent>
    </Popover>
  );
}

function HelpMenu() {
  const { data, navigate } = useApp();
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" aria-label={__('Help', 'rankcraft-seo')}><CircleHelp /></Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent>
        <DropdownMenuItem onSelect={() => window.open(data.helpUrl, '_blank', 'noopener')}><BookOpen />{__('Support forum', 'rankcraft-seo')}</DropdownMenuItem>
        <DropdownMenuItem onSelect={() => navigate('settings?tab=breadcrumbs')}><Info />{__('Breadcrumbs usage', 'rankcraft-seo')}</DropdownMenuItem>
        {data.pages.some((p) => p.route === 'wizard') && <DropdownMenuItem onSelect={() => navigate('wizard')}><ListChecks />{__('Setup wizard', 'rankcraft-seo')}</DropdownMenuItem>}
        <DropdownMenuSeparator />
        <DropdownMenuLabel>{sprintf(/* translators: %s: version */ __('Version %s', 'rankcraft-seo'), data.version)}</DropdownMenuLabel>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

function AccountMenu() {
  const { data, navigate } = useApp();
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <button type="button" className="flex h-9 items-center gap-2 rounded-md pl-1 pr-1.5 transition-colors hover:bg-neutral-100" aria-label={__('Account menu', 'rankcraft-seo')}>
          <img src={data.user.avatar} alt="" className="size-7 rounded-full grayscale" />
          <span className="hidden max-w-[120px] truncate text-[13px] font-medium text-neutral-700 xl:inline">{data.user.name}</span>
          <ChevronDown className="size-3.5 text-neutral-400" aria-hidden />
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent>
        <DropdownMenuLabel>{data.user.name}</DropdownMenuLabel>
        <DropdownMenuItem onSelect={() => (window.location.href = data.user.profile)}><User />{__('Your profile', 'rankcraft-seo')}</DropdownMenuItem>
        {data.proInstalled && <DropdownMenuItem onSelect={() => navigate('hub')}><Link2 />{__('NextPress Hub connection', 'rankcraft-seo')}</DropdownMenuItem>}
        <DropdownMenuSeparator />
        <DropdownMenuItem onSelect={() => window.open(data.homeUrl, '_blank', 'noopener')}><ExternalLink />{__('Visit site', 'rankcraft-seo')}</DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

function Breadcrumb() {
  const { data, route, params, navigate } = useApp();
  const page = data.pages.find((p) => p.route === route);
  const tab = route === 'redirections' && params.get('tab') === '404' ? __('404 Monitor', 'rankcraft-seo') : null;
  const current = tab ?? page?.label ?? __('Dashboard', 'rankcraft-seo');
  return (
    <nav aria-label={__('Breadcrumb', 'rankcraft-seo')} className="min-w-0">
      <ol className="flex min-w-0 items-center gap-1.5 text-[13px]">
        <li className="hidden shrink-0 sm:block"><button type="button" onClick={() => navigate('dashboard')} className="text-neutral-500 hover:text-neutral-900">RankCraft SEO</button></li>
        {route !== 'dashboard' && tab && page && (
          <>
            <li className="hidden sm:block" aria-hidden><ChevronRight className="size-3.5 text-neutral-300" /></li>
            <li className="hidden shrink-0 sm:block"><button type="button" onClick={() => navigate(route)} className="text-neutral-500 hover:text-neutral-900">{page.label}</button></li>
          </>
        )}
        <li className="hidden sm:block" aria-hidden><ChevronRight className="size-3.5 text-neutral-300" /></li>
        <li className="min-w-0 truncate font-medium text-neutral-900" aria-current="page">{current}</li>
      </ol>
    </nav>
  );
}

export function AppHeader() {
  const [menu, setMenu] = useState(false);
  return (
    <header className="sticky top-8 z-[50] flex h-14 shrink-0 items-center gap-3 border-b border-neutral-200 bg-white px-4 sm:px-6 max-[782px]:top-[46px] max-[600px]:top-0">
      <Sheet open={menu} onOpenChange={setMenu}>
        <Button variant="ghost" size="icon" className="-ml-2 xl:hidden" onClick={() => setMenu(true)} aria-label={__('Open navigation', 'rankcraft-seo')}><Menu /></Button>
        <SheetContent aria-describedby={undefined}>
          <SheetTitle className="sr-only">{__('Navigation', 'rankcraft-seo')}</SheetTitle>
          <div className="flex h-14 shrink-0 items-center border-b border-neutral-200 px-5"><Brand /></div>
          <div className="nx-scroll min-h-0 flex-1 overflow-y-auto"><SidebarNav onNavigate={() => setMenu(false)} /></div>
          <SidebarFooter />
        </SheetContent>
      </Sheet>
      <div className="flex min-w-0 flex-1 items-center gap-3">
        <span className="xl:hidden"><RankCraftMark className="size-6" /></span>
        <Breadcrumb />
      </div>
      <div className="flex shrink-0 items-center gap-1">
        <GlobalSearch />
        <Notifications />
        <HelpMenu />
        <span className="mx-1 hidden h-5 w-px bg-neutral-200 sm:block" aria-hidden />
        <span className="hidden sm:inline-flex"><PlanBadge /></span>
        <AccountMenu />
      </div>
    </header>
  );
}

/* ------------------------------------------------------------------ Save bar */
export function SaveBar({ dirty, saving, onSave, onReset }: { dirty: boolean; saving: boolean; onSave: () => void; onReset: () => void }) {
  return (
    <div className="sticky bottom-0 z-40 -mx-4 mt-6 flex flex-wrap items-center justify-end gap-2 border-t border-neutral-200 bg-white px-4 py-3 sm:-mx-6 sm:px-6 xl:-mx-8 xl:px-8">
      {dirty && <span className="mr-auto flex items-center gap-2 text-[13px] text-neutral-600"><span className="size-1.5 rounded-full bg-black" aria-hidden />{__('You have unsaved changes.', 'rankcraft-seo')}</span>}
      <Button variant="outline" onClick={onReset} disabled={!dirty || saving}>{__('Discard', 'rankcraft-seo')}</Button>
      <Button onClick={onSave} loading={saving} disabled={!dirty}>{__('Save changes', 'rankcraft-seo')}</Button>
    </div>
  );
}



export { PRO_ROUTES };
