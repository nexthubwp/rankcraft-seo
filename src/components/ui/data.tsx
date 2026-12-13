import * as React from 'react';
import { cn } from '@/lib/utils';

/** shadcn/ui Table. Wrapped in a horizontal scroll container so wide tables never widen the page. */
export const Table = React.forwardRef<HTMLTableElement, React.TableHTMLAttributes<HTMLTableElement>>(({ className, ...props }, ref) => (
  <div className="nx-scroll relative w-full max-w-full overflow-x-auto">
    <table ref={ref} className={cn('nx-table w-full caption-bottom text-[13px]', className)} {...props} />
  </div>
));
Table.displayName = 'Table';

export const Skeleton = ({ className }: { className?: string }) => <div className={cn('animate-pulse rounded-md bg-neutral-100', className)} aria-hidden="true" />;
export const Separator = ({ className, vertical }: { className?: string; vertical?: boolean }) => <div role="separator" className={cn(vertical ? 'h-full w-px' : 'h-px w-full', 'shrink-0 bg-neutral-200', className)} />;
export const Kbd = ({ children, className }: { children: React.ReactNode; className?: string }) => (
  <kbd className={cn('inline-flex h-5 min-w-5 items-center justify-center rounded border border-neutral-200 bg-neutral-50 px-1 font-mono text-[10px] font-medium text-neutral-500', className)}>{children}</kbd>
);

/** Progress bar. Tone changes the fill weight (monochrome). */
export function Progress({ value, className, tone = 'brand', label }: { value: number; className?: string; tone?: 'brand' | 'good' | 'ok' | 'poor'; label?: boolean }) {
  const v = Math.round(Math.max(0, Math.min(100, value)));
  const fill = { brand: 'bg-black', good: 'bg-black', ok: 'bg-neutral-500', poor: 'bg-neutral-300' }[tone];
  return (
    <div className={cn('flex items-center gap-3', className)}>
      <div className="relative h-1.5 w-full overflow-hidden rounded-full bg-neutral-100" role="progressbar" aria-valuenow={v} aria-valuemin={0} aria-valuemax={100}>
        <div className={cn('h-full rounded-full transition-[width] duration-500', fill)} style={{ width: `${v}%` }} />
      </div>
      {label && <span className="w-9 shrink-0 text-right text-xs tabular-nums text-neutral-500">{v}%</span>}
    </div>
  );
}
