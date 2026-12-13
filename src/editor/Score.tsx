/**
 * Score visuals for the block editor: the coloured score ring, the toolbar indicator next to Publish,
 * and the sidebar's pinned icon.
 */
import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import { __, sprintf } from '@wordpress/i18n';
import { portalContainer } from '@/components/ui/overlay';
import { cn } from '@/lib/utils';
import { seoStore, uiStore, useSeo, useUi } from './store';
import { openSidebar } from './gutenberg';
import { TONE_HEX, statusLabel, toneOf } from './status';

/** Circular score with the status colour. */
export function StatusRing({ score, rating, size = 28, stroke = 3, busy, className }: { score: number | null; rating?: string; size?: number; stroke?: number; busy?: boolean; className?: string }) {
  const tone = toneOf(score, rating);
  const r = (size - stroke) / 2;
  const c = 2 * Math.PI * r;
  const pct = score === null ? 0 : Math.max(0, Math.min(100, score)) / 100;
  return (
    <span className={cn('relative inline-flex shrink-0 items-center justify-center', busy && 'opacity-70', className)} style={{ width: size, height: size }} data-tone={tone}>
      <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden className="absolute inset-0 -rotate-90">
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#E5E5E5" strokeWidth={stroke} />
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke={TONE_HEX[tone]} strokeWidth={stroke} strokeLinecap="round" strokeDasharray={`${c * pct} ${c}`} style={{ transition: 'stroke-dasharray .35s ease' }} />
      </svg>
      <span className="relative font-semibold tabular-nums text-neutral-900" style={{ fontSize: Math.max(10, Math.round(size * 0.36)), lineHeight: 1 }}>
        {score === null ? '–' : score}
      </span>
    </span>
  );
}

/** "RankCraft SEO Score: 92 (Excellent)". */
export function scoreTooltip(score: number | null, rating?: string, loading?: boolean, error?: string): string {
  if (score === null) {
    if (error) return __('RankCraft SEO: the score could not be calculated. Click to open the SEO panel.', 'rankcraft-seo');
    return loading ? __('RankCraft SEO: analyzing…', 'rankcraft-seo') : __('RankCraft SEO Score: not analyzed yet', 'rankcraft-seo');
  }
  return sprintf(/* translators: 1: score 0-100, 2: status such as Excellent */ __('RankCraft SEO Score: %1$d (%2$s)', 'rankcraft-seo'), score, statusLabel(score, rating));
}

const HEADER = '.editor-header__settings, .edit-post-header__settings';
const PUBLISH = '.editor-post-publish-button__button, .editor-post-publish-panel__toggle, .editor-post-publish-button';

/**
 * A container placed in the editor header, immediately before the Publish / Update button, kept there when the
 * header re-renders (publish ↔ update, distraction-free mode, viewport changes).
 */
function useHeaderSlot(): HTMLElement | null {
  const [slot, setSlot] = useState<HTMLElement | null>(null);
  useEffect(() => {
    const node = document.createElement('div');
    node.className = 'nxseo-app rankcraft-seo-toolbar';
    let raf = 0;
    const place = () => {
      raf = 0;
      const header = document.querySelector<HTMLElement>(HEADER);
      const publish = header?.querySelector<HTMLElement>(PUBLISH) ?? null;
      if (!header) {
        if (node.isConnected) node.remove();
        uiStore.set({ toolbar: false });
        return;
      }
      // The publish control may be wrapped; anchor on the header's direct child that contains it.
      let anchor: Element | null = publish;
      while (anchor && anchor.parentElement !== header) anchor = anchor.parentElement;
      if (!anchor) anchor = header.lastElementChild;
      if (node.parentElement !== header || node.nextElementSibling !== anchor) {
        if (anchor && anchor !== node) header.insertBefore(node, anchor);
        else header.appendChild(node);
      }
      setSlot(node);
      if (!uiStore.get().toolbar) uiStore.set({ toolbar: true });
    };
    const obs = new MutationObserver(() => {
      if (!raf) raf = window.requestAnimationFrame(place);
    });
    obs.observe(document.body, { childList: true, subtree: true });
    place();
    return () => {
      obs.disconnect();
      if (raf) window.cancelAnimationFrame(raf);
      node.remove();
      uiStore.set({ toolbar: false });
    };
  }, []);
  return slot;
}

/** Compact score indicator beside the Publish button. Click: open / focus the RankCraft SEO sidebar. */
export function ToolbarScore() {
  const slot = useHeaderSlot();
  const { result, loading, error } = useSeo();
  if (!slot) return null;
  const score = result ? result.score : null;
  const label = scoreTooltip(score, result?.rating, loading, error);
  return createPortal(
    <TooltipPrimitive.Provider delayDuration={150}>
      <TooltipPrimitive.Root>
        <TooltipPrimitive.Trigger asChild>
          <button
            type="button"
            onClick={openSidebar}
            aria-label={`${label}. ${__('Open the RankCraft SEO panel', 'rankcraft-seo')}`}
            aria-busy={loading || undefined}
            data-testid="rankcraft-seo-toolbar-score"
            data-score={score ?? ''}
            className="inline-flex size-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent p-0 transition-colors hover:bg-neutral-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900"
          >
            <StatusRing score={score} rating={result?.rating} size={26} stroke={3} busy={loading && score === null} />
          </button>
        </TooltipPrimitive.Trigger>
        <TooltipPrimitive.Portal container={portalContainer()}>
          <TooltipPrimitive.Content side="bottom" sideOffset={6} className="z-[100003] rounded-md bg-neutral-900 px-2.5 py-1.5 text-xs leading-5 text-white" data-testid="rankcraft-seo-toolbar-tooltip">
            {label}
          </TooltipPrimitive.Content>
        </TooltipPrimitive.Portal>
      </TooltipPrimitive.Root>
    </TooltipPrimitive.Provider>,
    slot
  );
}

/** Icon of the pinned sidebar button: the RankCraft mark, or the score when the header slot is unavailable. */
export function PinnedIcon() {
  const { toolbar } = useUi();
  const { result } = useSeo();
  if (!toolbar && result) return <StatusRing score={result.score} rating={result.rating} size={24} stroke={3} />;
  return (
    <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden focusable="false">
      <path fill="currentColor" fillRule="evenodd" d="M3 2h7.5a5 5 0 0 1 2.5 9.33L17 18h-4.4l-3-6H7v6H3zM7 4.8v4.4h3.3a2.2 2.2 0 0 0 0-4.4z" />
    </svg>
  );
}

export { seoStore };
