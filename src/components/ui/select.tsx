import * as React from 'react';
import * as Se from '@radix-ui/react-select';
import { Check, ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import { portalContainer } from './overlay';
import { inputClass } from './input';

/**
 * Select: the PixelCraft select (Radix trigger, popper menu, check indicator).
 *
 * Drop-in for the native element used across RankCraft SEO and Pro: it reads its
 * <option> / <optgroup> children and calls onChange with a change-event-like object
 * ({ target: { value } }), so existing screens keep working unchanged. Radix does
 * not allow an empty item value, so "" is mapped internally.
 */
const EMPTY = '__nxseo_empty__';
const enc = (v: unknown) => (v === '' || v === undefined || v === null ? EMPTY : String(v));
const dec = (v: string) => (v === EMPTY ? '' : v);

interface Opt { value: string; label: React.ReactNode; text: string; disabled?: boolean }
interface Group { label?: string; options: Opt[] }

function text(n: React.ReactNode): string {
  if (n === null || n === undefined || typeof n === 'boolean') return '';
  if (typeof n === 'string' || typeof n === 'number') return String(n);
  if (Array.isArray(n)) return n.map(text).join('');
  if (React.isValidElement(n)) return text((n.props as { children?: React.ReactNode }).children);
  return '';
}

function collect(children: React.ReactNode): Group[] {
  const groups: Group[] = [{ options: [] }];
  const add = (el: React.ReactElement<{ value?: unknown; children?: React.ReactNode; disabled?: boolean }>, into: Group) => {
    const p = el.props;
    const label = p.children;
    into.options.push({ value: enc(p.value ?? text(label)), label, text: text(label), disabled: p.disabled });
  };
  React.Children.forEach(children, (c) => {
    if (!React.isValidElement(c)) return;
    if (c.type === React.Fragment) {
      collect((c.props as { children?: React.ReactNode }).children).forEach((g) => (g.label ? groups.push(g) : groups[0].options.push(...g.options)));
      return;
    }
    if (c.type === 'optgroup') {
      const g: Group = { label: (c.props as { label?: string }).label, options: [] };
      React.Children.forEach((c.props as { children?: React.ReactNode }).children, (o) => React.isValidElement(o) && add(o as React.ReactElement<{ value?: unknown; children?: React.ReactNode }>, g));
      groups.push(g);
      return;
    }
    if (c.type === 'option') add(c as React.ReactElement<{ value?: unknown; children?: React.ReactNode }>, groups[0]);
  });
  return groups.filter((g) => g.options.length);
}

export type SelectChange = { target: { value: string; name?: string; id?: string }; currentTarget: { value: string } };

export interface SelectProps extends Omit<React.HTMLAttributes<HTMLButtonElement>, 'onChange' | 'defaultValue'> {
  value?: string | number;
  defaultValue?: string | number;
  onChange?: (e: React.ChangeEvent<HTMLSelectElement>) => void;
  onValueChange?: (value: string) => void;
  disabled?: boolean;
  name?: string;
  required?: boolean;
  children?: React.ReactNode;
  placeholder?: string;
}

export const Select = React.forwardRef<HTMLButtonElement, SelectProps>(({ value, defaultValue, onChange, onValueChange, disabled, name, required, children, className, placeholder, id, ...rest }, ref) => {
  const groups = React.useMemo(() => collect(children), [children]);
  const all = groups.flatMap((g) => g.options);
  const [inner, setInner] = React.useState(() => enc(defaultValue ?? all[0]?.value ?? ''));
  const current = value !== undefined ? enc(value) : inner;
  const known = all.some((o) => o.value === current);
  const change = (v: string) => {
    if (value === undefined) setInner(v);
    const out = dec(v);
    onValueChange?.(out);
    onChange?.({ target: { value: out, name, id }, currentTarget: { value: out } } as unknown as React.ChangeEvent<HTMLSelectElement>);
  };
  return (
    <Se.Root value={known ? current : undefined} onValueChange={change} disabled={disabled} name={name} required={required}>
      <Se.Trigger ref={ref} id={id} className={cn(inputClass, 'nx-select-trigger items-center justify-between gap-2 text-left', className)} data-value={dec(current)} {...rest}>
        <span className="min-w-0 truncate"><Se.Value placeholder={placeholder ?? (known ? undefined : all[0]?.text)} /></span>
        <Se.Icon asChild><ChevronDown className="size-4 shrink-0 text-muted-foreground" /></Se.Icon>
      </Se.Trigger>
      <Se.Portal container={portalContainer()}>
        <Se.Content position="popper" sideOffset={4} className="z-[100002] max-h-72 min-w-[var(--radix-select-trigger-width)] max-w-[min(32rem,calc(100vw-2rem))] overflow-hidden rounded-md border border-solid border-border bg-background p-1 shadow-lg">
          <Se.Viewport>
            {groups.map((g, gi) => (
              <Se.Group key={gi}>
                {g.label && <Se.Label className="px-2 py-1.5 text-xs text-muted-foreground">{g.label}</Se.Label>}
                {g.options.map((o) => (
                  <Se.Item key={o.value} value={o.value} disabled={o.disabled} className="flex cursor-pointer items-center justify-between gap-4 rounded px-2 py-1.5 text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[disabled]:opacity-50">
                    <Se.ItemText>{o.label}</Se.ItemText>
                    <Se.ItemIndicator><Check className="size-4" /></Se.ItemIndicator>
                  </Se.Item>
                ))}
              </Se.Group>
            ))}
          </Se.Viewport>
        </Se.Content>
      </Se.Portal>
    </Se.Root>
  );
});
Select.displayName = 'Select';
