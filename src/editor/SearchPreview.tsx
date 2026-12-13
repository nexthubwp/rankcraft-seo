/**
 * Google search result preview with pixel-based truncation (Google cuts by rendered width, not by characters).
 */
import React from 'react';
import { Globe } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { cn } from '@/lib/utils';

const TITLE_FONT = '20px Arial, sans-serif';
const DESC_FONT = '14px Arial, sans-serif';
/** Approximate widths Google allows before adding "…". */
export const LIMITS = {
  desktop: { title: 600, description: 920 },
  mobile: { title: 680, description: 680 },
};

let ctx: CanvasRenderingContext2D | null = null;
export function textWidth(text: string, font: string): number {
  if (!ctx) ctx = document.createElement('canvas').getContext('2d');
  if (!ctx) return text.length * (font.startsWith('20') ? 10 : 7);
  ctx.font = font;
  return ctx.measureText(text).width;
}

/** Cut text to a pixel width at a word boundary, the way search results do. */
export function truncatePx(text: string, max: number, font: string): { text: string; cut: boolean } {
  const clean = text.replace(/\s+/g, ' ').trim();
  if (textWidth(clean, font) <= max) return { text: clean, cut: false };
  let lo = 0;
  let hi = clean.length;
  const ell = textWidth(' …', font);
  while (lo < hi) {
    const mid = Math.ceil((lo + hi) / 2);
    if (textWidth(clean.slice(0, mid), font) + ell <= max) lo = mid;
    else hi = mid - 1;
  }
  let cut = clean.slice(0, lo);
  const space = cut.lastIndexOf(' ');
  if (space > lo - 18 && space > 0) cut = cut.slice(0, space);
  return { text: cut.replace(/[\s,.;:–—-]+$/u, '') + ' …', cut: true };
}

export function titleWidth(t: string): number {
  return Math.round(textWidth(t.replace(/\s+/g, ' ').trim(), TITLE_FONT));
}
export function descWidth(t: string): number {
  return Math.round(textWidth(t.replace(/\s+/g, ' ').trim(), DESC_FONT));
}

function displayUrl(url: string): { host: string; path: string } {
  try {
    const u = new URL(url);
    const segs = u.pathname.split('/').filter(Boolean).map((s) => {
      try {
        return decodeURIComponent(s);
      } catch {
        return s;
      }
    });
    if (u.search) segs.push(u.search);
    return { host: u.host, path: segs.join(' › ') };
  } catch {
    return { host: url, path: '' };
  }
}

export function SearchPreview({ title, description, url, siteName, mobile }: { title: string; description: string; url: string; siteName: string; mobile: boolean }) {
  const lim = mobile ? LIMITS.mobile : LIMITS.desktop;
  const t = truncatePx(title, lim.title, TITLE_FONT);
  const d = truncatePx(description, lim.description, DESC_FONT);
  const { host, path } = displayUrl(url);
  return (
    <div className={cn('rounded-lg border border-neutral-200 bg-white p-4', mobile ? 'max-w-[400px]' : 'max-w-full')} style={{ fontFamily: 'Arial, sans-serif' }} data-testid="rankcraft-serp">
      <div className="flex items-center gap-2.5">
        <div className="flex size-7 shrink-0 items-center justify-center rounded-full border border-neutral-200 bg-neutral-50 text-neutral-500"><Globe className="size-3.5" aria-hidden /></div>
        <div className="min-w-0 leading-tight">
          <p className="truncate text-[14px] text-neutral-900">{siteName}</p>
          <p className="truncate text-[12px] text-neutral-500" data-testid="rankcraft-serp-url">{host}{path ? ` › ${path}` : ''}</p>
        </div>
      </div>
      <p className={cn('mt-2 text-[20px] leading-[1.3] text-neutral-950', mobile ? '' : 'whitespace-nowrap')} data-testid="rankcraft-serp-title">{t.text || __('(no title)', 'rankcraft-seo')}</p>
      <p className="mt-1 text-[14px] leading-[1.58] text-neutral-600" data-testid="rankcraft-serp-desc">{d.text || __('No meta description. Search engines will pick a snippet from the page.', 'rankcraft-seo')}</p>
    </div>
  );
}
