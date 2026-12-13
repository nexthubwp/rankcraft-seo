/**
 * SEO score status: colour and label. The thresholds are the analyzer's (Analyzer::rating(): 80+ good, 50+ ok).
 */
import { __ } from '@wordpress/i18n';

export type Tone = 'good' | 'ok' | 'poor' | 'none';

export function toneOf(score: number | null | undefined, rating?: string): Tone {
  if (score === null || score === undefined) return 'none';
  if (rating === 'good' || rating === 'ok' || rating === 'poor') return rating;
  return score >= 80 ? 'good' : score >= 50 ? 'ok' : 'poor';
}

/** Word shown next to the number, e.g. "92 (Excellent)". */
export function statusLabel(score: number | null | undefined, rating?: string): string {
  const tone = toneOf(score, rating);
  if (tone === 'none') return __('Not analyzed yet', 'rankcraft-seo');
  if (tone === 'good') return (score ?? 0) >= 90 ? __('Excellent', 'rankcraft-seo') : __('Good', 'rankcraft-seo');
  if (tone === 'ok') return __('Needs improvement', 'rankcraft-seo');
  return __('Poor', 'rankcraft-seo');
}

/** Stroke / fill colours (tailwind.preset.js `status` palette). */
export const TONE_HEX: Record<Tone, string> = { good: '#16A34A', ok: '#EAB308', poor: '#DC2626', none: '#D4D4D4' };

export const TONE_CLASS: Record<Tone, { dot: string; soft: string; text: string }> = {
  good: { dot: 'bg-status-good', soft: 'bg-status-good-soft', text: 'text-status-good' },
  ok: { dot: 'bg-status-ok', soft: 'bg-status-ok-soft', text: 'text-neutral-900' },
  poor: { dot: 'bg-status-poor', soft: 'bg-status-poor-soft', text: 'text-status-poor' },
  none: { dot: 'bg-neutral-300', soft: 'bg-neutral-100', text: 'text-neutral-500' },
};

/* Recommended lengths: the analyzer's maximum, with the ideal band at its top (50–60 / 140–160 by default). */
export function ranges(cfg: { analyzer: { title_min: number; title_max: number; description_min: number; description_max: number } }) {
  const a = cfg.analyzer;
  return {
    title: { min: a.title_min, ideal: Math.max(a.title_min, a.title_max - 10), max: a.title_max },
    description: { min: a.description_min, ideal: Math.max(a.description_min, a.description_max - 20), max: a.description_max },
  };
}
