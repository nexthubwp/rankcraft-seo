import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { CheckCircle2, Info, X, XCircle } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { portalContainer } from './ui/overlay';

type Tone = 'success' | 'error' | 'info';
interface ToastItem { id: number; tone: Tone; message: string }

let items: ToastItem[] = [];
let counter = 0;
const subs = new Set<(i: ToastItem[]) => void>();

function push(tone: Tone, message: string): void {
  const item = { id: ++counter, tone, message };
  items = [...items, item].slice(-4);
  subs.forEach((s) => s(items));
  window.setTimeout(() => dismiss(item.id), tone === 'error' ? 7000 : 4000);
}
function dismiss(id: number): void {
  items = items.filter((i) => i.id !== id);
  subs.forEach((s) => s(items));
}

export const toast = {
  success: (m: string) => push('success', m),
  error: (m: string) => push('error', m),
  info: (m: string) => push('info', m),
};

const icons = { success: CheckCircle2, error: XCircle, info: Info };

/** Toasts (shadcn "sonner" look): bottom-right, monochrome. */
export function Toaster() {
  const [list, setList] = useState<ToastItem[]>(items);
  useEffect(() => {
    subs.add(setList);
    return () => {
      subs.delete(setList);
    };
  }, []);
  return createPortal(
    <div className="pointer-events-none fixed bottom-4 right-4 z-[100004] flex w-[360px] max-w-[calc(100vw-32px)] flex-col gap-2" role="status" aria-live="polite">
      {list.map((t) => {
        const Icon = icons[t.tone];
        return (
          <div key={t.id} className={`pointer-events-auto flex animate-nx-in items-start gap-3 rounded-lg border border-solid px-4 py-3 text-[13px] leading-5 shadow-[0_8px_24px_rgba(0,0,0,.10)] ${t.tone === 'error' ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-200 bg-white text-neutral-900'}`}>
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
            <p className="min-w-0 flex-1">{t.message}</p>
            <button type="button" onClick={() => dismiss(t.id)} className={`-mr-1 inline-flex size-6 shrink-0 items-center justify-center rounded-md ${t.tone === 'error' ? 'hover:bg-white/10' : 'text-neutral-500 hover:bg-neutral-100'}`} aria-label={__('Dismiss', 'rankcraft-seo')}>
              <X className="size-3.5" aria-hidden />
            </button>
          </div>
        );
      })}
    </div>,
    portalContainer()
  );
}
