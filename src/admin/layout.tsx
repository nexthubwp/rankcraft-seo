/**
 * RankCraft SEO app shell: the PixelCraft AppLayout (same sidebar, header, content width and
 * behaviour) with RankCraft branding and SEO navigation. RankCraft SEO Pro renders its pages
 * inside this same frame; there is no separate Pro dashboard.
 */
import React, { useMemo, useState } from 'react';
import {
  ArrowRight, Bell, BookOpen, Braces, ChartLine, ClipboardCheck, FileSearch, FileX, Gauge, Heading, Link2, MapPin, Menu as MenuIcon, Network, PanelLeft, Puzzle, ScanSearch, Search,
  Settings2, ShieldCheck, Shuffle, Sparkles, TrendingUp,
} from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from './context';
import { api } from '@/lib/api';
import type { Issue } from '@/lib/types';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Card } from '@/components/ui/card';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import { Dialog, DialogContent, DialogTitle, DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger, portalContainer, SectionTabsContext, type SectionLink } from '@/components/ui/overlay';
import { NpEmptyState } from '@/components/np/feedback';
import { MembershipFree, ProLock } from '@/components/pro';

const PRO_ROUTES: Record<string, string> = { redirections: 'redirects', local: 'local_seo', woocommerce: 'woocommerce_seo', ai: 'ai', analytics: 'search_console' };

/* ------------------------------------------------------------------ Navigation model */
type Icon = React.ComponentType<{ className?: string }>;
interface Spec { id: string; label: string; icon: Icon; routes: string[]; tab?: string; pro?: boolean; description?: string }
interface NavItem extends Spec { available: string[]; locked: boolean }

/** The sixteen RankCraft SEO sections, in order. A section can hold several pages, shown as tabs. */
const SPECS: Spec[] = [
  { id: 'overview', label: __('SEO Overview', 'rankcraft-seo'), icon: Gauge, routes: ['dashboard'] },
  { id: 'plugins', label: __('SEO Plugins', 'rankcraft-seo'), icon: Puzzle, routes: ['modules'] },
  { id: 'analytics', label: __('Analytics', 'rankcraft-seo'), icon: ChartLine, routes: ['analytics'] },
  { id: 'analysis', label: __('SEO Analysis', 'rankcraft-seo'), icon: FileSearch, routes: ['analyzer'] },
  { id: 'titles', label: __('Titles & Meta', 'rankcraft-seo'), icon: Heading, routes: ['titles'] },
  { id: 'appearance', label: __('Search Appearance', 'rankcraft-seo'), icon: ScanSearch, routes: ['content', 'images'] },
  { id: 'sitemap', label: __('XML Sitemap', 'rankcraft-seo'), icon: Network, routes: ['sitemap', 'news-sitemap', 'video-sitemap', 'podcast'] },
  { id: 'schema', label: __('Schema', 'rankcraft-seo'), icon: Braces, routes: ['schema'] },
  { id: 'redirects', label: __('Redirects', 'rankcraft-seo'), icon: Shuffle, routes: ['redirections'] },
  { id: '404', label: __('404 Monitor', 'rankcraft-seo'), icon: FileX, routes: ['redirections'], tab: '404' },
  { id: 'rank-tracker', label: __('Keyword Rank Tracker', 'rankcraft-seo'), icon: TrendingUp, routes: ['rank-tracker'], pro: true, description: __('Track positions, groups and search visibility for the keywords you choose, from your own Search Console data.', 'rankcraft-seo') },
  { id: 'audit', label: __('SEO Audit', 'rankcraft-seo'), icon: ClipboardCheck, routes: ['reports'], pro: true, description: __('Scheduled SEO reports with score trends, issues and search performance, sent by email.', 'rankcraft-seo') },
  { id: 'ai', label: __('AI SEO', 'rankcraft-seo'), icon: Sparkles, routes: ['ai'] },
  { id: 'linking', label: __('Internal Linking', 'rankcraft-seo'), icon: Link2, routes: ['link-tools'], pro: true, description: __('Find orphan content and broken links, edit SEO metadata in bulk with CSV, and analyze competitor pages.', 'rankcraft-seo') },
  { id: 'local', label: __('Local SEO', 'rankcraft-seo'), icon: MapPin, routes: ['local', 'woocommerce'] },
  { id: 'settings', label: __('Settings', 'rankcraft-seo'), icon: Settings2, routes: ['settings', 'import', 'status', 'pro-settings'] },
];

/** PixelCraft's Membership screen (sidebar footer, header button). With Pro installed it is the NextPress Hub page. */
const MEMBERSHIP: NavItem = { id: 'membership', label: __('Membership', 'rankcraft-seo'), icon: ShieldCheck, routes: ['hub'], available: [], locked: false };

/** Tab labels where a page's own name would repeat the section name. */
const TAB_LABEL: Record<string, string> = {
  sitemap: __('XML Sitemap', 'rankcraft-seo'), settings: __('General', 'rankcraft-seo'), local: __('Local SEO', 'rankcraft-seo'),
};

function useNav(): NavItem[] {
  const { data } = useApp();
  return useMemo(() => {
    const have = new Set(data.pages.map((p) => p.route));
    const items: NavItem[] = SPECS.map((s) => {
      const available = s.routes.filter((r) => have.has(r));
      return { ...s, available, locked: !!s.pro && available.length === 0 };
    });
    // Pages added by extensions that no section lists yet: shown as tabs under Settings.
    const known = new Set(SPECS.flatMap((s) => s.routes).concat('wizard', 'hub'));
    const extra = data.pages.filter((p) => !known.has(p.route)).map((p) => p.route);
    if (extra.length) items[items.length - 1].available.push(...extra);
    return items;
  }, [data.pages]);
}

/** The section the current screen belongs to. */
function activeItem(items: NavItem[], route: string, params: URLSearchParams): NavItem | undefined {
  if (route === 'redirections') return items.find((i) => i.id === (params.get('tab') === '404' ? '404' : 'redirects'));
  return items.find((i) => i.tab === undefined && i.available.includes(route));
}

/** In-app views for sections without a page on this site (a locked Pro feature, or Local SEO switched off). */
type Virtual = { item: NavItem } | null;
const VirtualContext = React.createContext<{ virtual: Virtual; setVirtual: (v: Virtual) => void }>({ virtual: null, setVirtual: () => undefined });

/* ------------------------------------------------------------------ Logo */
export function RankCraftMark({ className, inverted }: { className?: string; inverted?: boolean }) {
  return (
    <svg viewBox="0 0 32 32" className={cn('size-7 shrink-0', className)} aria-hidden="true">
      <rect width="32" height="32" rx="7" fill={inverted ? '#FFFFFF' : '#18181B'} />
      <path fill={inverted ? '#18181B' : '#FFFFFF'} fillRule="evenodd" d="M9.5 8H17a5 5 0 0 1 2.5 9.33L23 24h-4l-3-6h-3v6H9.5zM13 11v4h3.8a2 2 0 0 0 0-4z" />
    </svg>
  );
}

/* ------------------------------------------------------------------ Tooltips (PixelCraft) */
function SideTip({ show, text, children }: { show: boolean; text: string; children: React.ReactElement }) {
  if (!show) return children;
  return (
    <TooltipPrimitive.Root>
      <TooltipPrimitive.Trigger asChild>{children}</TooltipPrimitive.Trigger>
      <TooltipPrimitive.Portal container={portalContainer()}>
        <TooltipPrimitive.Content side="right" sideOffset={6} className="z-[100003] max-w-64 rounded-md bg-primary px-2.5 py-1.5 text-xs text-primary-foreground shadow-lg">{text}</TooltipPrimitive.Content>
      </TooltipPrimitive.Portal>
    </TooltipPrimitive.Root>
  );
}
function HeaderTip({ text, children }: { text: string; children: React.ReactElement }) {
  return (
    <TooltipPrimitive.Root>
      <TooltipPrimitive.Trigger asChild>{children}</TooltipPrimitive.Trigger>
      <TooltipPrimitive.Portal container={portalContainer()}>
        <TooltipPrimitive.Content side="bottom" sideOffset={6} className="z-[100003] max-w-64 rounded-md bg-primary px-2.5 py-1.5 text-xs text-primary-foreground shadow-lg">{text}</TooltipPrimitive.Content>
      </TooltipPrimitive.Portal>
    </TooltipPrimitive.Root>
  );
}

/* ------------------------------------------------------------------ Sidebar */
const SIDEBAR_KEY = 'rankcraft-seo-sidebar';
const storedCollapsed = () => { try { return window.localStorage.getItem(SIDEBAR_KEY) === '1'; } catch { return false; } };

function pageUrl(slug: string | undefined, route: string, tab?: string): string {
  const u = new URL(window.location.href);
  u.search = '';
  u.searchParams.set('page', slug ?? (route === 'dashboard' ? 'rankcraft-seo' : `rankcraft-seo-${route}`));
  if (tab) u.searchParams.set('tab', tab);
  return u.pathname + u.search;
}

function Sidebar({ collapsed, mobile, close, toggle }: { collapsed: boolean; mobile: boolean; close: () => void; toggle: () => void }) {
  const { data, route, params, navigate } = useApp();
  const { virtual, setVirtual } = React.useContext(VirtualContext);
  const items = useNav();
  const current = virtual ? virtual.item : activeItem(items, route, params);
  const pro = data.pro;
  const status = pro?.active ? __('Pro active', 'rankcraft-seo') : data.proInstalled ? __('Pro locked', 'rankcraft-seo') : __('Free edition', 'rankcraft-seo');
  const open = (n: NavItem) => {
    close();
    if (n.available.length === 0) { setVirtual({ item: n }); return; }
    setVirtual(null);
    navigate(n.tab ? `${n.available[0]}?tab=${n.tab}` : n.available[0]);
  };
  const membership = () => {
    close();
    if (data.pages.some((p) => p.route === 'hub')) { setVirtual(null); navigate('hub'); }
    else setVirtual({ item: MEMBERSHIP });
  };
  return (
    <aside
      className={cn(
        'nx-sidebar z-[9991] flex h-[calc(100vh-var(--nx-bar))] shrink-0 flex-col bg-sidebar text-sidebar-foreground transition-[width] duration-200',
        'fixed left-0 top-[var(--nx-bar)] lg:sticky',
        collapsed ? 'w-16' : 'w-60',
        mobile ? 'translate-x-0' : 'max-lg:-translate-x-full'
      )}
      data-testid="app-sidebar"
      data-collapsed={collapsed || undefined}
    >
      <div className={cn('flex h-14 shrink-0 items-center gap-2.5 border-b border-solid border-sidebar-border', collapsed ? 'justify-center' : 'px-4')}>
        <RankCraftMark inverted />
        {!collapsed && <span className="text-[15px] font-semibold tracking-tight text-white">RankCraft SEO</span>}
      </div>
      <nav aria-label="RankCraft SEO" className="nx-scroll nx-scroll-dark flex-1 space-y-0.5 overflow-y-auto p-2.5">
        {items.map((n) => {
          const on = current?.id === n.id;
          const first = n.available[0];
          const slug = data.pages.find((p) => p.route === first)?.slug;
          const showPro = n.locked || (n.id === 'ai' && data.features.ai && !data.features.ai.available);
          const link = (
            <a
              key={n.id}
              href={first ? pageUrl(slug, first, n.tab) : '#'}
              onClick={(e) => { if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return; e.preventDefault(); open(n); }}
              aria-current={on ? 'page' : undefined}
              aria-label={collapsed ? n.label : undefined}
              data-route={n.tab ? `${first}?tab=${n.tab}` : first ?? n.id}
              data-nav={n.id}
              className={cn('flex h-9 items-center gap-3 rounded-md text-sm transition-colors', collapsed ? 'justify-center' : 'px-2.5', on ? 'bg-sidebar-accent font-medium text-white' : 'hover:bg-sidebar-accent/60 hover:text-white')}
            >
              <n.icon className="size-4 shrink-0" />
              {!collapsed && <span className="flex-1 truncate">{n.label}</span>}
              {!collapsed && showPro && <Badge variant="pro">PRO</Badge>}
            </a>
          );
          return collapsed ? <SideTip key={n.id} show text={n.label}>{link}</SideTip> : link;
        })}
      </nav>
      <div className="space-y-0.5 border-t border-solid border-sidebar-border p-2.5 text-xs">
        <a
          href={pageUrl(data.pages.find((p) => p.route === 'hub')?.slug, data.pages.some((p) => p.route === 'hub') ? 'hub' : 'dashboard')}
          onClick={(e) => { e.preventDefault(); membership(); }}
          aria-label={__('Membership', 'rankcraft-seo')}
          aria-current={route === 'hub' || virtual?.item.id === 'membership' ? 'page' : undefined}
          data-testid="sidebar-membership"
          className={cn('flex h-9 items-center gap-3 rounded-md hover:bg-sidebar-accent/60 hover:text-white', collapsed ? 'justify-center' : 'px-2.5')}
        >
          <ShieldCheck className={cn('size-4 shrink-0', pro?.active && 'text-white')} />
          {!collapsed && <span className="flex-1 truncate">{pro?.active ? <span className="font-medium text-white">{status}</span> : status}</span>}
          {!collapsed && <span>v{data.version}</span>}
        </a>
        <button type="button" onClick={toggle} aria-label={collapsed ? __('Expand sidebar', 'rankcraft-seo') : __('Collapse sidebar', 'rankcraft-seo')} data-testid="sidebar-toggle" className={cn('hidden h-9 w-full items-center gap-3 rounded-md hover:bg-sidebar-accent/60 hover:text-white lg:flex', collapsed ? 'justify-center' : 'px-2.5')}>
          <PanelLeft className="size-4 shrink-0" />{!collapsed && __('Collapse', 'rankcraft-seo')}
        </button>
      </div>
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
      <HeaderTip text={__('Search (/)', 'rankcraft-seo')}>
        <Button variant="ghost" size="icon" onClick={() => setOpen(true)} aria-label={__('Search', 'rankcraft-seo')} data-testid="header-search"><Search /></Button>
      </HeaderTip>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent hideClose className="top-[18%] max-w-[560px] translate-y-0 gap-0 overflow-hidden p-0">
          <DialogTitle className="sr-only">{__('Search RankCraft SEO', 'rankcraft-seo')}</DialogTitle>
          <div className="flex items-center gap-2 border-b border-border px-3">
            <Search className="size-4 shrink-0 text-muted-foreground" aria-hidden />
            <Input
              autoFocus
              value={q}
              className="h-12 border-0 px-1 shadow-none focus-visible:outline-none"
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
          <ul className="max-h-80 overflow-y-auto p-1" role="listbox">
            {results.length === 0 && <li className="px-3 py-8 text-center text-sm text-muted-foreground">{__('No matches.', 'rankcraft-seo')}</li>}
            {results.map((r, i) => (
              <li key={r.label + r.route} role="option" aria-selected={i === active}>
                <button type="button" onMouseEnter={() => setActive(i)} onClick={() => go(r.route)} className={cn('flex w-full items-center justify-between rounded px-2 py-1.5 text-left text-sm', i === active && 'bg-accent')}>
                  <span>{r.label}</span>
                  <span className="text-xs text-muted-foreground">{r.hint}</span>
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
  React.useEffect(() => {
    if (!data.canManage) return;
    api.get<{ issues: Issue[] }>('dashboard').then((d) => setIssues(d.issues)).catch(() => setIssues([]));
  }, [data.canManage]);
  if (!data.canManage) return null;
  const list = issues ?? [];
  const important = list.filter((i) => i.severity !== 'info');
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" aria-label={sprintf(/* translators: %d: count */ __('Notifications (%d)', 'rankcraft-seo'), important.length)} className="relative" data-testid="header-notifications">
          <Bell />
          {important.length > 0 && <span className="absolute right-2 top-2 size-2 rounded-full bg-red-600 ring-2 ring-background" />}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent className="w-80">
        <DropdownMenuLabel>{__('Notifications', 'rankcraft-seo')}</DropdownMenuLabel>
        {issues === null && <p className="px-2 pb-3 pt-1 text-sm">{__('Loading…', 'rankcraft-seo')}</p>}
        {issues !== null && list.length === 0 && <p className="px-2 pb-3 pt-1 text-sm">{__('Nothing needs your attention.', 'rankcraft-seo')}</p>}
        {list.map((n) => (
          <DropdownMenuItem key={n.title} className="items-start" onSelect={() => { if (n.route) navigate(n.route); else if (n.link) window.location.href = n.link; }}>
            <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', { info: 'bg-zinc-400', warning: 'bg-amber-500', critical: 'bg-red-600' }[n.severity] ?? 'bg-zinc-400')} />
            <span className="text-[13px] leading-snug">{n.title}</span>
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

/** Membership action (PixelCraft): the plan when Pro is active, otherwise how to unlock it. */
function MembershipButton() {
  const { data, navigate } = useApp();
  const { setVirtual } = React.useContext(VirtualContext);
  const pro = data.pro;
  const open = () => { if (data.pages.some((p) => p.route === 'hub')) { setVirtual(null); navigate('hub'); } else setVirtual({ item: MEMBERSHIP }); };
  if (pro?.active) return <Button variant="outline" size="sm" className="ml-2" onClick={open} data-testid="header-membership"><ShieldCheck /><span className="max-sm:sr-only">{pro.plan || __('Pro', 'rankcraft-seo')}</span></Button>;
  return <Button size="sm" className="ml-2" onClick={open} data-testid="header-membership"><Sparkles /><span className="max-sm:sr-only">{data.proInstalled ? __('Unlock Pro', 'rankcraft-seo') : __('Get Pro', 'rankcraft-seo')}</span></Button>;
}

/** Title of the current screen: the section, or "Section / Page" for a section's other pages. */
function useTitle(): { title: string; parent?: { label: string; go: () => void } } {
  const { data, route, params, navigate } = useApp();
  const { virtual } = React.useContext(VirtualContext);
  const items = useNav();
  if (virtual) return { title: virtual.item.label };
  const item = activeItem(items, route, params);
  const page = data.pages.find((p) => p.route === route);
  if (route === 'hub') return { title: MEMBERSHIP.label };
  if (!item) return { title: page?.label ?? 'RankCraft SEO' };
  if (item.available[0] === route || item.tab) return { title: item.label };
  return { title: page?.label ?? item.label, parent: { label: item.label, go: () => navigate(item.available[0]) } };
}

function Header({ openMenu }: { openMenu: () => void }) {
  const { data } = useApp();
  const { title, parent } = useTitle();
  React.useEffect(() => { document.title = document.title.replace(/^[^‹]*‹/, `${title} ‹`); }, [title]);
  return (
    <header className="sticky top-[var(--nx-bar)] z-30 flex h-14 items-center justify-between gap-3 border-b border-solid border-border bg-background px-4 max-[600px]:top-0 sm:px-6" data-testid="app-header">
      <div className="flex min-w-0 items-center gap-2">
        <Button variant="ghost" size="icon-sm" className="-ml-2 lg:hidden" aria-label={__('Open menu', 'rankcraft-seo')} onClick={openMenu}><MenuIcon /></Button>
        {parent && <><button type="button" onClick={parent.go} className="shrink-0 text-sm text-muted-foreground hover:text-foreground">{parent.label}</button><span className="text-muted-foreground">/</span></>}
        <h1 className="truncate text-base font-semibold tracking-tight" data-testid="page-title">{title}</h1>
      </div>
      <div className="flex items-center gap-1">
        <GlobalSearch />
        <Notifications />
        <HeaderTip text={__('Documentation', 'rankcraft-seo')}><Button variant="ghost" size="icon" asChild><a href={data.helpUrl} target="_blank" rel="noreferrer" aria-label={__('Documentation', 'rankcraft-seo')}><BookOpen /></a></Button></HeaderTip>
        <MembershipButton />
      </div>
    </header>
  );
}

/** A section's pages as tabs (PixelCraft tab style), e.g. XML Sitemap: Sitemap, News, Video, Podcast. */
function useSectionLinks(): { before: SectionLink[]; after: SectionLink[] } {
  const { data, route, params, navigate } = useApp();
  const items = useNav();
  return useMemo(() => {
    const item = activeItem(items, route, params);
    if (!item || item.tab || item.available.length < 2) return { before: [], after: [] };
    const i = item.available.indexOf(route);
    const link = (r: string): SectionLink => {
      const page = data.pages.find((p) => p.route === r);
      return { route: r, label: TAB_LABEL[r] ?? page?.label ?? r, href: pageUrl(page?.slug, r), go: () => navigate(r) };
    };
    return { before: item.available.slice(0, i).map(link), after: item.available.slice(i + 1).map(link) };
  }, [items, route, params, data.pages, navigate]);
}

function SectionTabs({ hidden }: { hidden: boolean }) {
  const { data, route, params, navigate } = useApp();
  const { virtual } = React.useContext(VirtualContext);
  const items = useNav();
  const item = virtual ? null : activeItem(items, route, params);
  if (hidden || !item || item.tab || item.available.length < 2) return null;
  return (
    <nav aria-label={item.label} className="nx-tabs -mx-4 mb-6 flex gap-5 overflow-x-auto border-b border-solid border-border px-4 sm:mx-0 sm:px-0" data-testid="section-tabs">
      {item.available.map((r) => {
        const page = data.pages.find((p) => p.route === r);
        const on = r === route;
        return (
          <a
            key={r}
            href={pageUrl(page?.slug, r)}
            onClick={(e) => { if (e.metaKey || e.ctrlKey || e.shiftKey) return; e.preventDefault(); navigate(r); }}
            aria-current={on ? 'page' : undefined}
            className={cn('-mb-px inline-flex items-center gap-1.5 whitespace-nowrap border-0 border-b-2 border-solid py-2.5 text-sm font-medium transition-colors', on ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground')}
          >
            {TAB_LABEL[r] ?? page?.label ?? r}
          </a>
        );
      })}
    </nav>
  );
}

/** Screens for sections with no page on this site. */
function VirtualView({ item }: { item: NavItem }) {
  const { navigate, data } = useApp();
  const { setVirtual } = React.useContext(VirtualContext);
  if (item.id === 'membership') return <MembershipFree />;
  if (item.id === 'local') {
    return (
      <div className="max-w-3xl space-y-6">
        <Card>
          <NpEmptyState
            icon={<MapPin />}
            title={__('Local SEO is switched off', 'rankcraft-seo')}
            description={__('Turn on the Local SEO module to add your business details, opening hours and LocalBusiness schema.', 'rankcraft-seo')}
            action={data.canManage ? <Button size="sm" onClick={() => { setVirtual(null); navigate('modules'); }}>{__('Open SEO Plugins', 'rankcraft-seo')}<ArrowRight /></Button> : undefined}
          />
        </Card>
      </div>
    );
  }
  return <ProLock feature={item.id} title={item.label} description={item.description ?? ''} benefits={[]} icon={<item.icon />} />;
}

/** Application frame shared by every RankCraft SEO and RankCraft SEO Pro screen (PixelCraft AppLayout). */
export function AppLayout({ children }: { children: React.ReactNode }) {
  const [collapsed, setCollapsed] = useState(storedCollapsed);
  const [mobile, setMobile] = useState(false);
  const [virtual, setVirtual] = useState<Virtual>(null);
  // The route whose page merged the section's pages into its own tab row (so the layout hides its row there).
  const [claimed, setClaimed] = useState<string | null>(null);
  const { params, route } = useApp();
  React.useLayoutEffect(() => { setVirtual(null); setMobile(false); }, [params]);
  const links = useSectionLinks();
  const section = useMemo(() => ({ ...links, claim: () => setClaimed(route) }), [links, route]);
  const merged = claimed === route;
  const toggle = () => {
    setCollapsed(!collapsed);
    try { window.localStorage.setItem(SIDEBAR_KEY, collapsed ? '0' : '1'); } catch { /* private mode */ }
  };
  const ctx = useMemo(() => ({ virtual, setVirtual }), [virtual]);
  return (
    <TooltipPrimitive.Provider delayDuration={200}>
      <VirtualContext.Provider value={ctx}>
        <div className="nx-shell flex bg-canvas" data-testid="app-layout">
          {mobile && <div className="fixed inset-0 z-[9990] bg-black/50 lg:hidden" onClick={() => setMobile(false)} aria-hidden />}
          <Sidebar collapsed={collapsed && !mobile} mobile={mobile} close={() => setMobile(false)} toggle={toggle} />
          <div className="min-w-0 flex-1">
            <Header openMenu={() => setMobile(true)} />
            <main className="mx-auto max-w-[1240px] p-4 sm:p-6">
              {/* WordPress moves admin notices right after this marker. */}
              <hr className="wp-header-end nx-notices-anchor" />
              <SectionTabs hidden={merged} />
              <SectionTabsContext.Provider value={section}>{virtual ? <VirtualView item={virtual.item} /> : children}</SectionTabsContext.Provider>
            </main>
          </div>
        </div>
      </VirtualContext.Provider>
    </TooltipPrimitive.Provider>
  );
}

/* ------------------------------------------------------------------ Save bar (PixelCraft) */
export function SaveBar({ dirty, saving, onSave, onReset }: { dirty: boolean; saving: boolean; onSave: () => void; onReset: () => void }) {
  if (!dirty && !saving) return null;
  return (
    <div className="nx-savebar sticky bottom-4 z-20 mt-4 flex items-center justify-between gap-4 rounded-lg border border-solid border-border bg-background py-2.5 pl-5 pr-2.5 shadow-lg" role="region" aria-label={__('Unsaved changes', 'rankcraft-seo')}>
      <p className="text-sm">{__('You have unsaved changes', 'rankcraft-seo')}</p>
      <div className="flex gap-2">
        <Button variant="ghost" size="sm" onClick={onReset}>{__('Discard', 'rankcraft-seo')}</Button>
        <Button size="sm" onClick={onSave} loading={saving}>{__('Save changes', 'rankcraft-seo')}</Button>
      </div>
    </div>
  );
}

export { PRO_ROUTES };
