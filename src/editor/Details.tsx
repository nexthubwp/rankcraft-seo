/**
 * "View details": the full live analysis (every check, content statistics) for the post being edited.
 */
import React from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { CheckCircle2, AlertTriangle, XCircle, RefreshCw, X, ExternalLink } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { cn } from '@/lib/utils';
import { portalContainer } from '@/components/ui/overlay';
import { Button } from '@/components/ui/primitives';
import type { Check } from '@/lib/types';
import type { EditorConfig } from './Panel';
import { seoStore, uiStore, useSeo, useUi } from './store';
import { StatusRing } from './Score';
import { statusLabel } from './status';

export function StatusIcon({ status }: { status: Check['status'] }) {
  if (status === 'pass') return <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-status-good" aria-label={__('Passed', 'rankcraft-seo')} />;
  if (status === 'warning') return <AlertTriangle className="mt-0.5 size-4 shrink-0 text-status-ok" aria-label={__('Warning', 'rankcraft-seo')} />;
  return <XCircle className="mt-0.5 size-4 shrink-0 text-status-poor" aria-label={__('Critical', 'rankcraft-seo')} />;
}

export function StatusChecks({ checks, compact }: { checks: Check[]; compact?: boolean }) {
  if (!checks.length) return <p className="py-3 text-center text-[13px] text-neutral-500">{__('Nothing here.', 'rankcraft-seo')}</p>;
  return (
    <ul className="divide-y divide-neutral-100">
      {checks.map((c) => (
        <li key={c.id} className={cn('flex items-start gap-2.5', compact ? 'py-2' : 'py-2.5')}>
          <StatusIcon status={c.status} />
          <div className="min-w-0">
            <p className="text-[13px] font-medium leading-5 text-neutral-900">{c.label}</p>
            <p className="text-xs leading-5 text-neutral-500">{c.message}</p>
          </div>
        </li>
      ))}
    </ul>
  );
}

export function DetailsDialog({ cfg }: { cfg: EditorConfig }) {
  const { dialog } = useUi();
  const { result, loading, at } = useSeo();
  const open = dialog === 'details';
  if (!open) return null;
  const groups = result
    ? ([
        ['fail', __('Critical', 'rankcraft-seo'), result.checks.filter((c) => c.status === 'fail')],
        ['warning', __('Warnings', 'rankcraft-seo'), result.checks.filter((c) => c.status === 'warning')],
        ['pass', __('Passed', 'rankcraft-seo'), result.checks.filter((c) => c.status === 'pass')],
      ] as const)
    : [];
  const stats = result?.stats;
  const statRows: [string, string][] = stats
    ? [
        [__('Words', 'rankcraft-seo'), String(stats.words)],
        [__('Reading time', 'rankcraft-seo'), sprintf(/* translators: %d: minutes */ __('%d min', 'rankcraft-seo'), stats.reading_time)],
        [__('Headings', 'rankcraft-seo'), String(stats.headings)],
        [__('Internal links', 'rankcraft-seo'), String(stats.internal_links)],
        [__('External links', 'rankcraft-seo'), String(stats.external_links)],
        [__('Images', 'rankcraft-seo'), String(stats.images)],
        [__('Readability (Flesch)', 'rankcraft-seo'), String(Math.round(stats.flesch))],
      ]
    : [];
  return (
    <DialogPrimitive.Root open onOpenChange={(o) => !o && uiStore.open(null)}>
      <DialogPrimitive.Portal container={portalContainer()}>
        <DialogPrimitive.Overlay className="fixed inset-0 z-[100000] bg-black/40 data-[state=open]:animate-nx-fade" />
        <DialogPrimitive.Content data-testid="rankcraft-seo-details-dialog" className="fixed left-1/2 top-1/2 z-[100001] flex max-h-[min(92vh,900px)] w-[calc(100vw-24px)] max-w-[720px] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-[0_16px_48px_rgba(0,0,0,.14)] focus:outline-none data-[state=open]:animate-nx-zoom">
          <div className="flex items-start justify-between gap-4 border-b border-neutral-200 px-6 py-5">
            <div className="min-w-0">
              <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-neutral-500">RankCraft SEO</p>
              <DialogPrimitive.Title className="mt-1 text-lg font-semibold leading-7 text-neutral-950">{__('SEO analysis details', 'rankcraft-seo')}</DialogPrimitive.Title>
              <DialogPrimitive.Description className="mt-0.5 text-[13px] leading-5 text-neutral-500">{__('Every check for this post, including unsaved changes in the editor.', 'rankcraft-seo')}</DialogPrimitive.Description>
            </div>
            <DialogPrimitive.Close className="-mr-2 inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900" aria-label={__('Close', 'rankcraft-seo')}>
              <X className="size-4" aria-hidden />
            </DialogPrimitive.Close>
          </div>
          <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">
            {!result ? (
              <p className="text-[13px] text-neutral-500">{loading ? __('Analyzing…', 'rankcraft-seo') : __('No analysis yet. Start writing to see your score.', 'rankcraft-seo')}</p>
            ) : (
              <>
                <div className="flex items-center gap-4">
                  <StatusRing score={result.score} rating={result.rating} size={64} stroke={6} />
                  <div>
                    <p className="text-[15px] font-semibold text-neutral-950">{sprintf(/* translators: 1: score, 2: status */ __('%1$d / 100 · %2$s', 'rankcraft-seo'), result.score, statusLabel(result.score, result.rating))}</p>
                    <p className="text-[13px] text-neutral-500">
                      {sprintf(/* translators: 1: passed, 2: warnings, 3: failed */ __('%1$d passed · %2$d warnings · %3$d critical', 'rankcraft-seo'), result.summary.passed, result.summary.warnings, result.summary.failed)}
                      {at ? ` · ${sprintf(/* translators: %s: time */ __('analyzed at %s', 'rankcraft-seo'), new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }))}` : ''}
                    </p>
                  </div>
                </div>
                <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-neutral-200 bg-neutral-200 sm:grid-cols-4">
                  {statRows.map(([k, v]) => (
                    <div key={k} className="bg-white px-3 py-2.5">
                      <dt className="text-[11px] text-neutral-500">{k}</dt>
                      <dd className="m-0 text-[15px] font-semibold tabular-nums text-neutral-950">{v}</dd>
                    </div>
                  ))}
                </dl>
                {groups.map(([id, label, list]) => (
                  <section key={id}>
                    <h3 className="mb-1 text-[13px] font-semibold text-neutral-900">{label} <span className="font-normal text-neutral-500">({list.length})</span></h3>
                    <StatusChecks checks={[...list]} />
                  </section>
                ))}
              </>
            )}
          </div>
          <div className="flex flex-col-reverse gap-2 border-t border-neutral-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            {cfg.analyzerUrl ? (
              <a href={cfg.analyzerUrl} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1.5 text-[13px] text-neutral-600 underline-offset-2 hover:text-neutral-900 hover:underline">
                {__('Open the saved version in SEO Analyzer', 'rankcraft-seo')} <ExternalLink className="size-3.5" aria-hidden />
              </a>
            ) : <span />}
            <div className="flex gap-2">
              <Button variant="outline" onClick={() => void seoStore.refresh()} loading={loading} className="flex-1 sm:flex-none"><RefreshCw className="size-4" aria-hidden />{__('Analyze again', 'rankcraft-seo')}</Button>
              {cfg.mode === 'block' && <Button onClick={() => uiStore.open('edit')} className="flex-1 sm:flex-none">{__('Edit SEO Details', 'rankcraft-seo')}</Button>}
            </div>
          </div>
        </DialogPrimitive.Content>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  );
}
