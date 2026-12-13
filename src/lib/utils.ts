import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}

export function scoreTone(score: number): 'good' | 'ok' | 'poor' | 'none' {
  if (!score) return 'none';
  if (score >= 80) return 'good';
  if (score >= 50) return 'ok';
  return 'poor';
}

export function formatDate(input: string | number): string {
  const d = typeof input === 'number' ? new Date(input * 1000) : new Date(input);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

export function relativeTime(input: string | number): string {
  const d = typeof input === 'number' ? new Date(input * 1000) : new Date(input);
  const diff = (Date.now() - d.getTime()) / 1000;
  if (Number.isNaN(diff)) return '';
  const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
  if (Math.abs(diff) < 60) return rtf.format(-Math.round(diff), 'second');
  if (Math.abs(diff) < 3600) return rtf.format(-Math.round(diff / 60), 'minute');
  if (Math.abs(diff) < 86400) return rtf.format(-Math.round(diff / 3600), 'hour');
  return rtf.format(-Math.round(diff / 86400), 'day');
}

export function download(filename: string, content: string, type = 'application/json'): void {
  const blob = new Blob([content], { type });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function storageGet(key: string): string | null {
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null;
  }
}

export function storageSet(key: string, value: string): void {
  try {
    window.localStorage.setItem(key, value);
  } catch {
    /* storage unavailable */
  }
}

/**
 * Minimal variant helper (keeps all bundled code MIT/ISC so the plugin stays GPLv2-compatible).
 */
type VariantMap = Record<string, Record<string, string>>;
export type VariantProps<F> = F extends (props?: infer P) => string ? Omit<NonNullable<P>, 'className'> : never;

export function variants<V extends VariantMap>(base: string, config: { variants: V; defaultVariants: { [K in keyof V]?: keyof V[K] } }) {
  return (props?: { [K in keyof V]?: keyof V[K] | null } & { className?: string }): string => {
    const classes = [base];
    (Object.keys(config.variants) as (keyof V)[]).forEach((key) => {
      const chosen = (props?.[key] ?? config.defaultVariants[key]) as string | undefined;
      if (chosen && config.variants[key][chosen]) classes.push(config.variants[key][chosen]);
    });
    return cn(...classes, props?.className);
  };
}
