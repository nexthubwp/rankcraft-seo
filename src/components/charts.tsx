/**
 * DayChart: one measure per chart (never two scales on one axis), with a table view of the same numbers.
 * Shared by RankCraft SEO and RankCraft SEO Pro (exposed to Pro as ui.DayChart).
 */
import React, { useState } from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { BarChart3, Table2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { cn } from '@/lib/utils';
import { Button } from './ui/button';
import { Card } from './ui/card';
import { Table } from './ui/data';

export interface DayPoint { day: string; value: number | null }

const shortDay = (d: string) => {
  const t = Date.parse(`${d}T00:00:00`);
  return Number.isNaN(t) ? d : new Date(t).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
};

export function DayChart({ title, total, points, format = (n: number) => n.toLocaleString(), empty, height = 176, action, reversed, className, testId }: {
  title: React.ReactNode;
  /** Headline number shown under the title (already formatted). */
  total?: React.ReactNode;
  points: DayPoint[];
  format?: (n: number) => string;
  empty?: string;
  height?: number;
  /** Extra header control (e.g. a metric switch). */
  action?: React.ReactNode;
  /** Lower is better (positions): bars grow downwards from the top. */
  reversed?: boolean;
  className?: string;
  testId?: string;
}) {
  const [table, setTable] = useState(false);
  const has = points.some((p) => (p.value ?? 0) > 0);
  const label = typeof title === 'string' ? title : __('Value', 'rankcraft-seo');
  return (
    <Card className={cn('flex flex-col', className)} data-testid={testId}>
      <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-5 pt-4">
        <div className="min-w-0">
          <h3 className="text-[15px] font-semibold tracking-tight">{title}</h3>
          {total !== undefined && <p className="mt-0.5 tabular text-xl font-semibold tracking-tight">{total}</p>}
        </div>
        <div className="flex items-center gap-2">
          {action}
          {has && (
            <Button variant="ghost" size="icon-sm" aria-label={table ? __('Show chart', 'rankcraft-seo') : __('Show as table', 'rankcraft-seo')} aria-pressed={table} onClick={() => setTable(!table)} data-testid="daychart-toggle">
              {table ? <BarChart3 /> : <Table2 />}
            </Button>
          )}
        </div>
      </div>
      <div className="flex-1 px-5 pb-5 pt-3">
        {!has ? (
          <p className="flex items-center justify-center text-center text-[13px] text-muted-foreground" style={{ height }}>{empty ?? __('No data for this period.', 'rankcraft-seo')}</p>
        ) : table ? (
          <div className="-mx-5 overflow-y-auto" style={{ height }}>
            <Table>
              <thead><tr><th className="!pl-5">{__('Day', 'rankcraft-seo')}</th><th className="!pr-5 text-right">{label}</th></tr></thead>
              <tbody>{[...points].reverse().filter((p) => p.value != null).map((p) => <tr key={p.day}><td className="!pl-5">{shortDay(p.day)}</td><td className="!pr-5 text-right tabular-nums">{format(p.value as number)}</td></tr>)}</tbody>
            </Table>
          </div>
        ) : (
          <div style={{ height }} role="img" aria-label={sprintf(/* translators: %s: chart title */ __('Chart: %s', 'rankcraft-seo'), label)} data-testid="daychart-chart">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={points} margin={{ top: 4, right: 0, bottom: 0, left: 0 }} barCategoryGap={2}>
                <CartesianGrid vertical={false} stroke="hsl(var(--border))" />
                <XAxis dataKey="day" tickFormatter={shortDay} tickLine={false} axisLine={false} minTickGap={40} tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }} />
                <YAxis reversed={reversed} tickFormatter={(n: number) => format(n)} tickLine={false} axisLine={false} width={58} tickCount={4} allowDecimals={false} tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }} />
                <Tooltip
                  cursor={{ fill: 'hsl(var(--secondary))' }}
                  isAnimationActive={false}
                  content={({ active, payload }) => (active && payload?.length ? (
                    <div className="rounded-md border border-border bg-background px-3 py-2 text-xs shadow-lg">
                      <p className="text-muted-foreground">{shortDay(String(payload[0].payload.day))}</p>
                      <p className="mt-0.5 font-medium tabular-nums text-neutral-950">{format(Number(payload[0].value))}</p>
                    </div>
                  ) : null)}
                />
                <Bar dataKey="value" fill="hsl(var(--primary))" radius={reversed ? [0, 0, 4, 4] : [4, 4, 0, 0]} maxBarSize={24} isAnimationActive={false} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}
      </div>
    </Card>
  );
}

/** A row of metrics in one card, separated by hairlines (PixelCraft "metric strip"). */
export function MetricStrip({ items, className, testId }: { items: { label: React.ReactNode; value: React.ReactNode; hint?: React.ReactNode; testId?: string }[]; className?: string; testId?: string }) {
  const five = items.length === 5;
  const cols = five ? 'sm:grid-cols-3 lg:grid-cols-5' : items.length === 4 ? 'lg:grid-cols-4' : items.length === 3 ? 'sm:grid-cols-3' : '';
  // PixelCraft Overview metric grid: 2 columns on phones, 3 on tablets, one row on desktop, hairlines between.
  const cell = five
    ? 'border-b border-r border-border px-5 py-4 last:border-r-0 sm:[&:nth-child(3n)]:border-r-0 lg:border-b-0 lg:[&:nth-child(3n)]:border-r lg:[&:nth-child(5)]:border-r-0 max-sm:[&:nth-child(2n)]:border-r-0'
    : 'border-b border-r border-border px-5 py-4 [&:nth-child(2n)]:border-r-0 lg:border-b-0 lg:[&:nth-child(2n)]:border-r lg:last:border-r-0';
  return (
    <Card className={cn('grid grid-cols-2 overflow-hidden', cols, className)} data-testid={testId}>
      {items.map((m, i) => (
        <div key={i} className={cn('min-w-0', cell)} data-testid={m.testId}>
          <p className="truncate text-[13px] text-muted-foreground">{m.label}</p>
          <p className="tabular mt-1 truncate text-2xl font-semibold tracking-tight">{m.value}</p>
          {m.hint && <div className="mt-1 truncate text-xs text-muted-foreground">{m.hint}</div>}
        </div>
      ))}
    </Card>
  );
}
