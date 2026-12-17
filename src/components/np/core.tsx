/**
 * RankCraft design system — core components (shadcn/ui, monochrome).
 *
 * These keep the component names and props RankCraft SEO's screens and
 * RankCraft SEO Pro (through window.RankCraftSEO.ui) have always used, and
 * render the shadcn/ui primitives in src/components/ui.
 */
import React, { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button, buttonVariants } from '../ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '../ui/card';
import { Badge } from '../ui/badge';
import { Input, Label, Textarea } from '../ui/input';
import { Checkbox, RadioGroup, RadioGroupItem, Switch } from '../ui/controls';
import { Kbd, Progress, Skeleton, Table } from '../ui/data';
import { Select } from '../ui/select';
import { Tooltip } from '../ui/overlay';

/* ================================================================ Button */
export type NpButtonVariant = 'default' | 'primary' | 'secondary' | 'outline' | 'ghost' | 'destructive' | 'link';
export type NpButtonSize = 'default' | 'sm' | 'lg' | 'icon';
export interface NpButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: NpButtonVariant | null;
  size?: NpButtonSize | null;
  loading?: boolean;
  asChild?: boolean;
}
const v = (variant?: NpButtonVariant | null) => (variant === 'primary' ? 'default' : variant ?? 'default');
export const NpButton = React.forwardRef<HTMLButtonElement, NpButtonProps>(function NpButton({ variant, size, ...props }, ref) {
  return <Button ref={ref} variant={v(variant)} size={size ?? 'default'} {...props} />;
});
export function NpLinkButton({ className, variant, size, ...props }: React.AnchorHTMLAttributes<HTMLAnchorElement> & { variant?: NpButtonVariant | null; size?: NpButtonSize | null }) {
  return <a className={cn(buttonVariants({ variant: v(variant), size: size ?? 'default' }), className)} {...props} />;
}
/** Icon-only button. Children are the icon; `label` is required for screen readers. */
export const NpIconButton = React.forwardRef<HTMLButtonElement, React.ButtonHTMLAttributes<HTMLButtonElement> & { label?: string; variant?: 'default' | 'outlined' }>(function NpIconButton({ className, label, variant, ...props }, ref) {
  return <Button ref={ref} variant={variant === 'outlined' ? 'outline' : 'ghost'} size="icon" className={className} aria-label={label ?? props['aria-label']} {...props} />;
});

/* ================================================================ Card */
export const NpCard = Card;
export const NpCardHeader = CardHeader;
export const NpCardTitle = CardTitle;
export const NpCardDescription = CardDescription;
export const NpCardContent = CardContent;
export const NpCardFooter = CardFooter;

/* ================================================================ Badge */
export type NpBadgeVariant = 'default' | 'pro' | 'success' | 'warning' | 'danger' | 'info' | 'brand';
export function NpBadge({ className, variant, ...props }: React.HTMLAttributes<HTMLSpanElement> & { variant?: NpBadgeVariant | null }) {
  return <Badge variant={variant ?? 'default'} className={className} {...props} />;
}
export function NpProBadge({ className }: { className?: string }) {
  return <Badge variant="pro" className={className}>PRO</Badge>;
}

/* ================================================================ Form controls */
export const NpInput = Input;
export const NpTextarea = Textarea;
export const NpSelect = Select;
export const NpLabel = Label;

/** Form field: label (+ optional aside), control, error, help text. */
export function NpField({ label, htmlFor, help, children, className, aside, error }: { label: React.ReactNode; htmlFor?: string; help?: React.ReactNode; children: React.ReactNode; className?: string; aside?: React.ReactNode; error?: React.ReactNode }) {
  return (
    <div className={cn('nx-field flex min-w-0 flex-col gap-1.5', className)}>
      <div className="flex min-h-5 items-center justify-between gap-2">
        <Label htmlFor={htmlFor}>{label}</Label>
        {aside}
      </div>
      {children}
      {error && <p className="text-[13px] font-medium leading-5 text-red-700" role="alert">{error}</p>}
      {help && <p className="text-[13px] text-muted-foreground">{help}</p>}
    </div>
  );
}

/** Checkbox with optional inline label. */
export function NpCheckbox({ checked, onCheckedChange, className, id, disabled, label, name, ...rest }: { checked?: boolean | 'indeterminate'; onCheckedChange?: (v: boolean) => void; className?: string; id?: string; disabled?: boolean; label?: React.ReactNode; 'aria-label'?: string; name?: string }) {
  const box = <Checkbox id={id} name={name} checked={checked ?? false} disabled={disabled} onCheckedChange={(c) => onCheckedChange?.(c === true)} aria-label={rest['aria-label']} />;
  if (!label) return <span className={cn('inline-flex', className)}>{box}</span>;
  return (
    <label className={cn('inline-flex cursor-pointer items-center gap-2 text-sm text-neutral-900', disabled && 'cursor-not-allowed opacity-60', className)}>
      {box}
      <span>{label}</span>
    </label>
  );
}

export function NpRadioGroup({ name, value, options, onChange, className, stacked }: { name: string; value: string; options: { value: string; label: React.ReactNode; disabled?: boolean }[]; onChange: (v: string) => void; className?: string; stacked?: boolean }) {
  return (
    <RadioGroup name={name} value={value} onValueChange={onChange} className={cn(stacked ? 'flex flex-col gap-2.5' : 'flex flex-wrap gap-x-5 gap-y-2', className)}>
      {options.map((o) => (
        <label key={o.value} htmlFor={`${name}-${o.value}`} className={cn('inline-flex cursor-pointer items-center gap-2 text-sm text-neutral-900', o.disabled && 'cursor-not-allowed opacity-60')}>
          <RadioGroupItem id={`${name}-${o.value}`} value={o.value} disabled={o.disabled} />
          <span>{o.label}</span>
        </label>
      ))}
    </RadioGroup>
  );
}

export function NpToggle({ checked, onCheckedChange, id, disabled, className, ...rest }: { checked: boolean; onCheckedChange?: (v: boolean) => void; id?: string; disabled?: boolean; className?: string; 'aria-label'?: string; 'aria-describedby'?: string }) {
  return <Switch id={id} checked={!!checked} disabled={disabled} onCheckedChange={(c) => onCheckedChange?.(c)} className={className} aria-label={rest['aria-label']} aria-describedby={rest['aria-describedby']} />;
}

/** PixelCraft SwitchRow: label and help on the left, switch on the right, a rule below (edge to edge inside a card). */
export function NpToggleRow({ id, label, help, checked, onChange, disabled, badge }: { id: string; label: React.ReactNode; help?: React.ReactNode; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean; badge?: React.ReactNode }) {
  return (
    <div className="nx-toggle-row flex items-center justify-between gap-8 border-b border-border py-4 last:border-b-0">
      <div className="min-w-0">
        <label htmlFor={id} id={`${id}--label`} className="flex cursor-pointer items-center gap-2 text-sm font-medium">
          {label}
          {badge}
        </label>
        {help && <div className="mt-0.5 max-w-prose text-[13px] text-muted-foreground" id={`${id}--description`}>{help}</div>}
      </div>
      <NpToggle id={id} checked={checked} onCheckedChange={onChange} disabled={disabled} aria-label={typeof label === 'string' ? label : undefined} aria-describedby={help ? `${id}--description` : undefined} />
    </div>
  );
}

/* ================================================================ Misc */
export const NpProgress = Progress;
export const NpSkeleton = Skeleton;
export const NpKbd = Kbd;
export function NpTooltip({ content, children, position = 'top', className }: { content: string; children: React.ReactNode; position?: 'top' | 'bottom' | 'left' | 'right'; className?: string }) {
  return <Tooltip content={content} side={position} className={className}>{children}</Tooltip>;
}
export const NpTable = Table;

/* ================================================================ Accordion */
export function NpAccordion({ items, className, defaultOpen }: { items: { id: string; title: React.ReactNode; aside?: React.ReactNode; content: React.ReactNode }[]; className?: string; defaultOpen?: string[] }) {
  const [open, setOpen] = useState<string[]>(defaultOpen ?? []);
  return (
    <div className={cn('divide-y divide-neutral-200', className)}>
      {items.map((it) => {
        const isOpen = open.includes(it.id);
        return (
          <div key={it.id}>
            <button
              type="button"
              className="flex w-full items-center gap-3 py-3.5 text-left text-sm font-medium text-neutral-900 hover:underline hover:underline-offset-4"
              aria-expanded={isOpen}
              aria-controls={`acc-${it.id}`}
              onClick={() => setOpen((o) => (o.includes(it.id) ? o.filter((x) => x !== it.id) : [...o, it.id]))}
            >
              <span className="min-w-0 flex-1">{it.title}</span>
              {it.aside && <span className="shrink-0">{it.aside}</span>}
              <ChevronDown className={cn('size-4 shrink-0 text-neutral-500 transition-transform', isOpen && 'rotate-180')} aria-hidden />
            </button>
            {isOpen && <div className="pb-4" id={`acc-${it.id}`}>{it.content}</div>}
          </div>
        );
      })}
    </div>
  );
}
