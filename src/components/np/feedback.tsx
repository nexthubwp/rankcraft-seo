/**
 * RankCraft design system — page structure, feedback and data components (shadcn/ui, PixelCraft design language).
 */
import React, { useState } from 'react';
import { AlertTriangle, CheckCircle2, ChevronLeft, ChevronRight, Info, Inbox, Search, Sparkles, X, XCircle } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { cn, scoreTone } from '@/lib/utils';
import type { Check } from '@/lib/types';
import { Button, Spinner } from '../ui/button';
import { Card } from '../ui/card';
import { Badge } from '../ui/badge';
import { Input } from '../ui/input';
import { Table } from '../ui/data';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../ui/overlay';

/* ================================================================ Notice (shadcn Alert) */
type NoticeTone = 'info' | 'warning' | 'success' | 'error' | 'upsell';
const noticeStyle: Record<NoticeTone, string> = {
  info: 'border-border bg-card text-foreground',
  success: 'border-emerald-100 bg-emerald-50 text-emerald-800',
  warning: 'border-amber-100 bg-amber-50 text-amber-800',
  error: 'border-red-100 bg-red-50 text-red-800',
  upsell: 'border-primary bg-primary text-primary-foreground',
};
const noticeIcon: Record<NoticeTone, React.ComponentType<{ className?: string }>> = { info: Info, success: CheckCircle2, warning: AlertTriangle, error: XCircle, upsell: Sparkles };
export function NpNotice({ tone = 'info', children, className, dismissible, onDismiss }: { tone?: NoticeTone; children: React.ReactNode; className?: string; dismissible?: boolean; onDismiss?: () => void }) {
  const Icon = noticeIcon[tone];
  return (
    <div className={cn('relative flex items-start gap-3 rounded-lg border border-solid px-5 py-4 text-[13px] shadow-card', noticeStyle[tone], className)} role={tone === 'error' ? 'alert' : undefined}>
      <Icon className={cn('mt-0.5 size-4 shrink-0', { upsell: 'text-white', info: 'text-muted-foreground', success: 'text-emerald-700', warning: 'text-amber-600', error: 'text-red-600' }[tone])} aria-hidden />
      <div className="min-w-0 flex-1 [&_a]:underline [&_a]:underline-offset-2">{children}</div>
      {dismissible && (
        <button type="button" onClick={onDismiss} className={cn('-mr-1 -mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-md', tone === 'upsell' ? 'text-neutral-300 hover:bg-white/10' : 'text-current opacity-60 hover:bg-black/5 hover:opacity-100')} aria-label={__('Dismiss', 'rankcraft-seo')}>
          <X className="size-3.5" aria-hidden />
        </button>
      )}
    </div>
  );
}

/* ================================================================ Page layout */
/** Consistent page width and vertical rhythm. */
export function NpPageContainer({ children, className }: { children: React.ReactNode; className?: string }) {
  return <div className={cn('mx-auto w-full max-w-[1240px]', className)}>{children}</div>;
}

/**
 * Page title and actions. As in PixelCraft, the page title is shown once, in the app header
 * (AppHeader), so this renders only the page's actions, right-aligned above the content.
 * `title`, `description` and `icon` are accepted for compatibility.
 */
export function NpPageHeader({ actions }: { title?: React.ReactNode; description?: React.ReactNode; actions?: React.ReactNode; icon?: React.ReactNode }) {
  if (!actions) return null;
  return <div className="nx-page-header mb-6 flex flex-wrap items-center justify-end gap-2">{actions}</div>;
}

/** Heading between groups of cards (PixelCraft: "Optimization activity" row). */
export function NpSectionHeader({ title, description, actions, className }: { title: React.ReactNode; description?: React.ReactNode; actions?: React.ReactNode; className?: string }) {
  return (
    <div className={cn('mb-3 mt-6 flex flex-wrap items-center justify-between gap-3 first:mt-0', className)}>
      <div className="min-w-0">
        <h2 className="text-[15px] font-semibold tracking-tight">{title}</h2>
        {description && <p className="mt-0.5 text-[13px] text-muted-foreground">{description}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}
export function NpSectionTitle({ children, className }: { children: React.ReactNode; className?: string }) {
  return <h2 className={cn('mb-3 text-[15px] font-semibold tracking-tight', className)}>{children}</h2>;
}

/** PixelCraft Section: card header (title, description, actions), a rule, then the body. */
export function NpSettingsCard({ title, description, actions, footer, children, className, bodyClassName, flush }: { title: React.ReactNode; description?: React.ReactNode; icon?: React.ReactNode; actions?: React.ReactNode; footer?: React.ReactNode; children?: React.ReactNode; className?: string; bodyClassName?: string; flush?: boolean }) {
  return (
    <Card className={cn('flex flex-col', className)}>
      <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-5 pb-4 pt-4">
        <div className="min-w-0 flex-1">
          <h2 className="text-[15px] font-semibold tracking-tight">{title}</h2>
          {description && <p className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{description}</p>}
        </div>
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </div>
      {children !== undefined && <div className={cn('nx-card-content flex-1 border-t border-border', flush ? '' : 'p-5', bodyClassName)}>{children}</div>}
      {footer && <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border p-4">{footer}</div>}
    </Card>
  );
}
export const NpDashboardCard = NpSettingsCard;

/** Metric card (PixelCraft metric: 13 px muted label, 24 px semibold tabular value). `tone` is accepted for compatibility. */
export function NpStatCard({ label, value, icon, hint, footer }: { label: string; value: React.ReactNode; icon?: React.ReactNode; hint?: React.ReactNode; tone?: 'brand' | 'green' | 'amber' | 'red' | 'sky' | 'gray'; footer?: React.ReactNode }) {
  void icon;
  return (
    <Card className="flex h-full flex-col px-5 py-4">
      <p className="truncate text-[13px] text-muted-foreground" title={label}>{label}</p>
      <p className="tabular mt-1 text-2xl font-semibold tracking-tight">{value}</p>
      {hint && <div className="mt-1 text-xs text-muted-foreground">{hint}</div>}
      {footer && <div className="mt-auto pt-3">{footer}</div>}
    </Card>
  );
}

/** Search/filter/action row; children stack on phones. Give the search box className "nxseo-toolbar-grow". */
export function NpToolbar({ children, className }: { children: React.ReactNode; className?: string }) {
  return <div className={cn('flex flex-wrap items-center gap-2 [&>.nxseo-toolbar-grow]:min-w-[200px] [&>.nxseo-toolbar-grow]:flex-1', className)}>{children}</div>;
}

/** Search input with icon. */
export const NpSearchInput = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement> & { wrapperClassName?: string }>(function NpSearchInput({ className, wrapperClassName, ...props }, ref) {
  return (
    <div className={cn('relative min-w-0', wrapperClassName)}>
      <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
      <Input ref={ref} type="search" className={cn('pl-9', className)} {...props} />
    </div>
  );
});

/** Empty state. */
export function NpEmptyState({ icon, title, description, action, className }: { icon?: React.ReactNode; title: string; description?: React.ReactNode; action?: React.ReactNode; className?: string }) {
  return (
    <div className={cn('flex flex-col items-center justify-center px-6 py-12 text-center', className)}>
      <div className="inline-flex text-muted-foreground [&_svg]:size-6 [&_svg]:stroke-[1.5]" aria-hidden>{icon ?? <Inbox />}</div>
      <p className="mt-3 text-sm font-medium">{title}</p>
      {description && <p className="mt-1 max-w-sm text-[13px] text-muted-foreground">{description}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}

export function NpLoadingState({ label, className }: { label?: string; className?: string }) {
  return (
    <div className={cn('flex items-center justify-center gap-2 px-5 py-10 text-[13px] text-muted-foreground', className)} role="status" aria-live="polite">
      <Spinner />
      {label ?? __('Loading…', 'rankcraft-seo')}
    </div>
  );
}

export function NpErrorState({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
  const message = error instanceof Error ? error.message : String(error);
  return (
    <NpNotice tone="error">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="font-semibold">{__('This could not be loaded', 'rankcraft-seo')}</p>
          <p className="opacity-90">{message}</p>
        </div>
        {onRetry && <Button size="sm" variant="outline" onClick={onRetry}>{__('Try again', 'rankcraft-seo')}</Button>}
      </div>
    </NpNotice>
  );
}

/** One appearance per meaning: positive = emerald, attention = amber, problem = red, neutral = grey. */
const STATUS_VARIANT: Record<string, 'success' | 'warning' | 'danger' | 'default' | 'info'> = {
  active: 'success', enabled: 'success', connected: 'success', ok: 'success', pass: 'success', good: 'success', valid: 'success', published: 'success', indexed: 'success',
  warning: 'warning', pending: 'warning', partial: 'warning', draft: 'warning', scheduled: 'warning', expiring: 'warning',
  error: 'danger', fail: 'danger', failed: 'danger', broken: 'danger', expired: 'danger', invalid: 'danger', poor: 'danger', blocked: 'danger',
  inactive: 'default', disabled: 'default', none: 'default', unknown: 'default',
  info: 'info',
};
export function NpStatusBadge({ status, children, className }: { status: string; children?: React.ReactNode; className?: string }) {
  return <Badge variant={STATUS_VARIANT[String(status).toLowerCase()] ?? 'default'} className={className}>{children ?? status}</Badge>;
}

/** Confirmation dialog for destructive or irreversible actions. */
export function NpConfirmationDialog({ open, onOpenChange, title, description, confirmLabel, onConfirm, destructive, loading }: { open: boolean; onOpenChange: (o: boolean) => void; title: React.ReactNode; description?: React.ReactNode; confirmLabel?: string; onConfirm: () => void | Promise<void>; destructive?: boolean; loading?: boolean }) {
  const [busy, setBusy] = useState(false);
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          {description && <DialogDescription>{description}</DialogDescription>}
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>{__('Cancel', 'rankcraft-seo')}</Button>
          <Button variant={destructive ? 'destructive' : 'default'} loading={busy || loading} onClick={async () => { setBusy(true); try { await onConfirm(); } finally { setBusy(false); } }}>{confirmLabel ?? __('Confirm', 'rankcraft-seo')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** Simple data table: columns + rows, with an empty state. Pages with custom rows keep using Table. */
export function NpDataTable<T>({ columns, rows, rowKey, empty, className }: { columns: { key: string; header: React.ReactNode; cell: (row: T) => React.ReactNode; align?: 'left' | 'right'; className?: string }[]; rows: T[]; rowKey: (row: T) => string | number; empty?: React.ReactNode; className?: string }) {
  if (!rows.length) return <>{empty ?? <NpEmptyState title={__('Nothing here yet', 'rankcraft-seo')} />}</>;
  return (
    <Table className={className}>
      <thead><tr>{columns.map((c) => <th key={c.key} className={cn(c.align === 'right' && 'text-right', c.className)}>{c.header}</th>)}</tr></thead>
      <tbody>{rows.map((r) => <tr key={rowKey(r)}>{columns.map((c) => <td key={c.key} className={cn(c.align === 'right' && 'text-right tabular-nums', c.className)}>{c.cell(r)}</td>)}</tr>)}</tbody>
    </Table>
  );
}

/* ================================================================ Pagination */
export function NpPagination({ page, pages, total, onChange }: { page: number; pages: number; total: number; onChange: (p: number) => void }) {
  if (pages <= 1) {
    return <p className="text-xs text-muted-foreground">{sprintf(/* translators: %d: count */ __('%d items', 'rankcraft-seo'), total)}</p>;
  }
  const from = Math.max(1, Math.min(page - 2, pages - 4));
  const nums = Array.from({ length: Math.min(5, pages) }, (_, i) => from + i);
  return (
    <nav className="flex flex-wrap items-center justify-between gap-3" aria-label={__('Pagination', 'rankcraft-seo')}>
      <span className="text-xs text-muted-foreground">{sprintf(/* translators: 1: total items, 2: page, 3: pages */ __('%1$d items · page %2$d of %3$d', 'rankcraft-seo'), total, page, pages)}</span>
      <div className="flex items-center gap-1">
        <Button size="icon-sm" variant="outline" disabled={page <= 1} onClick={() => onChange(page - 1)} aria-label={__('Previous page', 'rankcraft-seo')}><ChevronLeft /></Button>
        {nums.map((n) => (
          <Button key={n} size="icon-sm" variant={n === page ? 'default' : 'ghost'} onClick={() => onChange(n)} aria-current={n === page ? 'page' : undefined} className="tabular-nums">{n}</Button>
        ))}
        <Button size="icon-sm" variant="outline" disabled={page >= pages} onClick={() => onChange(page + 1)} aria-label={__('Next page', 'rankcraft-seo')}><ChevronRight /></Button>
      </div>
    </nav>
  );
}

/* ================================================================ Scores (ring in black, state colours for pills and icons) */
export function NpScoreRing({ score, size = 120, stroke = 10, label }: { score: number; size?: number; stroke?: number; label?: string }) {
  const r = (size - stroke) / 2;
  const c = 2 * Math.PI * r;
  return (
    <div className="relative inline-flex items-center justify-center" style={{ width: size, height: size }}>
      <svg width={size} height={size} style={{ transform: 'rotate(-90deg)' }} aria-hidden>
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#F4F4F5" strokeWidth={stroke} />
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#18181B" strokeWidth={stroke} strokeLinecap="round" strokeDasharray={c} strokeDashoffset={c - (c * Math.max(0, Math.min(100, score))) / 100} style={{ transition: 'stroke-dashoffset .5s' }} />
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center leading-none">
        <span className="font-semibold tracking-[-0.03em] text-neutral-900 tabular-nums" style={{ fontSize: size * 0.28 }}>{score || '–'}</span>
        <small className="mt-1 text-[11px] text-neutral-500">{label ?? __('/ 100', 'rankcraft-seo')}</small>
      </div>
    </div>
  );
}
export function NpScorePill({ score }: { score: number }) {
  const tone = scoreTone(score);
  const variant = ({ good: 'success', ok: 'warning', poor: 'danger', none: 'default' } as const)[tone];
  return <Badge variant={variant} className="min-w-[52px] justify-center tabular-nums">{score ? `${score}/100` : __('N/A', 'rankcraft-seo')}</Badge>;
}
export function NpCheckIcon({ status }: { status: Check['status'] }) {
  if (status === 'pass') return <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-700" aria-label={__('Passed', 'rankcraft-seo')} />;
  if (status === 'warning') return <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" aria-label={__('Warning', 'rankcraft-seo')} />;
  return <XCircle className="mt-0.5 size-4 shrink-0 text-red-600" aria-label={__('Failed', 'rankcraft-seo')} />;
}
export function NpCheckList({ checks, compact }: { checks: Check[]; compact?: boolean }) {
  if (!checks.length) return <p className="py-4 text-center text-sm text-neutral-500">{__('Nothing here.', 'rankcraft-seo')}</p>;
  return (
    <ul className="divide-y divide-border">
      {checks.map((c) => (
        <li key={c.id} className={cn('flex items-start gap-2.5', compact ? 'py-2' : 'py-3')}>
          <NpCheckIcon status={c.status} />
          <div className="min-w-0">
            <p className="text-[13px] font-medium leading-5 text-neutral-900">{c.label}</p>
            <p className="text-xs leading-5 text-neutral-500">{c.message}</p>
          </div>
        </li>
      ))}
    </ul>
  );
}

/* Buttons named in the design brief. */
export const NpPrimaryButton = (props: React.ComponentPropsWithoutRef<typeof Button>) => <Button variant="default" {...props} />;
export const NpSecondaryButton = (props: React.ComponentPropsWithoutRef<typeof Button>) => <Button variant="outline" {...props} />;
