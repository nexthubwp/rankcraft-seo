import React, { useRef } from 'react';
import { Braces, Globe, ImagePlus, Trash2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { cn } from '@/lib/utils';
import { Button, Input, Textarea } from './ui/primitives';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from './ui/radix';

declare global {
  interface Window {
    wp?: {
      media?: (opts: Record<string, unknown>) => {
        on: (ev: string, cb: () => void) => void;
        open: () => void;
        state: () => { get: (k: string) => { first: () => { toJSON: () => { url: string; id: number; alt?: string } } } };
      };
      [key: string]: unknown;
    };
  }
}

export const DEFAULT_VARIABLES: Record<string, string> = {
  '%%title%%': __('Title', 'rankcraft-seo'),
  '%%sitename%%': __('Site title', 'rankcraft-seo'),
  '%%sep%%': __('Separator', 'rankcraft-seo'),
  '%%excerpt%%': __('Excerpt', 'rankcraft-seo'),
  '%%category%%': __('Category', 'rankcraft-seo'),
  '%%author%%': __('Author', 'rankcraft-seo'),
  '%%date%%': __('Date', 'rankcraft-seo'),
  '%%modified%%': __('Modified date', 'rankcraft-seo'),
  '%%focus_keyword%%': __('Focus keyword', 'rankcraft-seo'),
  '%%page%%': __('Page number', 'rankcraft-seo'),
  '%%term%%': __('Term name', 'rankcraft-seo'),
  '%%term_description%%': __('Term description', 'rankcraft-seo'),
  '%%currentyear%%': __('Current year', 'rankcraft-seo'),
  '%%custom_field:name%%': __('Custom field', 'rankcraft-seo'),
};

/** Text input/textarea with a variable inserter and optional length meter. */
export function VariableInput({
  id, value, onChange, placeholder, multiline, variables = DEFAULT_VARIABLES, min, max, rows = 3,
}: {
  id: string; value: string; onChange: (v: string) => void; placeholder?: string; multiline?: boolean;
  variables?: Record<string, string>; min?: number; max?: number; rows?: number;
}) {
  const ref = useRef<HTMLInputElement & HTMLTextAreaElement>(null);
  const insert = (token: string) => {
    const el = ref.current;
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    const before = value.slice(0, start);
    const sep = before && !before.endsWith(' ') ? ' ' : '';
    const next = before + sep + token + value.slice(end);
    onChange(next);
    window.setTimeout(() => {
      el?.focus();
      const pos = (before + sep + token).length;
      el?.setSelectionRange(pos, pos);
    }, 0);
  };
  const common = { id, ref, value, placeholder, onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => onChange(e.target.value) };
  return (
    <div className="flex flex-col gap-1.5">
      <div className="relative">
        {multiline ? <Textarea {...common} rows={rows} className="pr-10" /> : <Input {...common} className="pr-10" />}
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button type="button" className="absolute right-1.5 top-1.5 flex size-6 cursor-pointer items-center justify-center rounded border-0 bg-gray-100 text-gray-600 hover:bg-neutral-100 hover:text-neutral-900" aria-label={__('Insert variable', 'rankcraft-seo')}>
              <Braces className="size-3.5" />
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent className="max-h-72 overflow-y-auto">
            <DropdownMenuLabel>{__('Insert variable', 'rankcraft-seo')}</DropdownMenuLabel>
            {Object.entries(variables).map(([token, label]) => (
              <DropdownMenuItem key={token} onSelect={() => insert(token)}>
                <span className="flex-1">{label}</span>
                <code className="text-[10px]">{token}</code>
              </DropdownMenuItem>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
      {max !== undefined && <LengthMeter length={value.length} min={min ?? 0} max={max} />}
    </div>
  );
}

export function LengthMeter({ length, min, max }: { length: number; min: number; max: number }) {
  const tone = length === 0 ? 'none' : length < min ? 'ok' : length <= max ? 'good' : 'poor';
  const color = { none: 'bg-neutral-200', ok: 'bg-amber-500', good: 'bg-emerald-600', poor: 'bg-red-600' }[tone];
  return (
    <div className="flex items-center gap-2">
      <div className="h-1 flex-1 overflow-hidden rounded-full bg-gray-100">
        <div className={cn('h-full transition-all', color)} style={{ width: `${Math.min(100, (length / max) * 100)}%` }} />
      </div>
      <span className={cn('text-[11px] tabular-nums', tone === 'poor' ? 'font-medium text-red-700' : 'text-muted-foreground')}>
        {sprintf(/* translators: 1: length, 2: max */ __('%1$d / %2$d', 'rankcraft-seo'), length, max)}
      </span>
    </div>
  );
}

/** Google-style result preview. Values must already be resolved (no template tokens). */
export function SerpPreview({ title, description, url, siteName, mobile }: { title: string; description: string; url: string; siteName: string; mobile?: boolean }) {
  let host = url;
  let crumbs = '';
  try {
    const u = new URL(url);
    host = u.host;
    crumbs = u.pathname.split('/').filter(Boolean).join(' › ');
  } catch {
    /* keep raw */
  }
  const maxTitle = mobile ? 78 : 60;
  const t = title.length > maxTitle ? title.slice(0, maxTitle - 1).trimEnd() + '…' : title;
  const d = description.length > 160 ? description.slice(0, 157).trimEnd() + '…' : description;
  return (
    <div className={cn('rounded-lg border border-gray-200 bg-white p-4 font-[arial,sans-serif]', mobile ? 'max-w-[380px]' : 'max-w-[600px]')}>
      <div className="flex items-center gap-2.5">
        <div className="flex size-7 items-center justify-center rounded-full border border-gray-200 bg-gray-50 text-gray-500"><Globe className="size-3.5" /></div>
        <div className="min-w-0 leading-tight">
          <p className="truncate text-[14px] text-neutral-900">{siteName}</p>
          <p className="truncate text-[12px] text-neutral-500">{host}{crumbs ? ` › ${crumbs}` : ''}</p>
        </div>
      </div>
      <p className="mt-2 text-[20px] leading-[1.3] text-neutral-950 underline-offset-2 hover:underline">{t || __('(no title)', 'rankcraft-seo')}</p>
      <p className="mt-1 text-[14px] leading-[1.58] text-neutral-500">{d || __('No meta description. Search engines will choose a snippet from the page.', 'rankcraft-seo')}</p>
    </div>
  );
}

/** Facebook / X card preview. */
export function SocialPreview({ network, title, description, image, url, large = true }: { network: 'facebook' | 'twitter'; title: string; description: string; image?: string; url: string; large?: boolean }) {
  let host = url;
  try {
    host = new URL(url).host;
  } catch {
    /* raw */
  }
  if (network === 'twitter' && !large) {
    return (
      <div className="flex max-w-[500px] overflow-hidden rounded-2xl border border-gray-200 bg-white">
        <div className="flex size-[120px] shrink-0 items-center justify-center bg-gray-100">{image ? <img src={image} alt="" className="size-full object-cover" /> : <ImagePlus className="size-6 text-gray-300" />}</div>
        <div className="min-w-0 p-3">
          <p className="text-[13px] text-gray-500">{host}</p>
          <p className="truncate text-[15px] text-gray-900">{title}</p>
          <p className="line-clamp-2 text-[13px] text-gray-500">{description}</p>
        </div>
      </div>
    );
  }
  return (
    <div className={cn('max-w-[500px] overflow-hidden border border-gray-200 bg-white', network === 'twitter' ? 'rounded-2xl' : 'rounded-none')}>
      <div className="flex aspect-[1.91/1] items-center justify-center bg-gray-100">
        {image ? <img src={image} alt="" className="size-full object-cover" /> : <div className="flex flex-col items-center gap-1 text-gray-400"><ImagePlus className="size-8" /><span className="text-xs">{__('No image — add a featured or social image', 'rankcraft-seo')}</span></div>}
      </div>
      <div className={cn('px-3 py-2.5', network === 'facebook' ? 'bg-neutral-100' : 'bg-white')}>
        <p className="text-[12px] uppercase text-gray-500">{host}</p>
        <p className="mt-0.5 line-clamp-2 text-[16px] font-semibold leading-tight text-neutral-900">{title}</p>
        <p className="mt-0.5 line-clamp-1 text-[14px] text-neutral-500">{description}</p>
      </div>
    </div>
  );
}

/** Image URL field with WordPress media library picker. */
export function MediaInput({ id, value, onChange, placeholder }: { id: string; value: string; onChange: (url: string) => void; placeholder?: string }) {
  const open = () => {
    const media = window.wp?.media;
    if (!media) return;
    const frame = media({ title: __('Select image', 'rankcraft-seo'), library: { type: 'image' }, multiple: false, button: { text: __('Use this image', 'rankcraft-seo') } });
    frame.on('select', () => {
      const att = frame.state().get('selection').first().toJSON();
      onChange(att.url);
    });
    frame.open();
  };
  return (
    <div className="flex items-start gap-2">
      {value ? <img src={value} alt="" className="size-9 shrink-0 rounded-md border border-gray-200 object-cover" /> : null}
      <Input id={id} type="url" value={value} placeholder={placeholder ?? 'https://'} onChange={(e) => onChange(e.target.value)} />
      {window.wp?.media && (
        <Button variant="outline" onClick={open} aria-label={__('Choose from media library', 'rankcraft-seo')}>
          <ImagePlus />
          {__('Choose', 'rankcraft-seo')}
        </Button>
      )}
      {value && (
        <Button variant="ghost" size="icon" onClick={() => onChange('')} aria-label={__('Remove image', 'rankcraft-seo')}>
          <Trash2 />
        </Button>
      )}
    </div>
  );
}

/** Client-side template preview (approximation used only for previews in settings). */
export function previewTemplate(tpl: string, vars: Record<string, string>, sep: string): string {
  let out = tpl.replace(/%%([a-z_]+)(?::[A-Za-z0-9_-]+)?%%/g, (_m, name: string) => (name === 'sep' ? sep : vars[name] ?? ''));
  out = out.replace(/\s+/g, ' ');
  const s = sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  out = out.replace(new RegExp(`(\\s*${s}\\s*){2,}`, 'g'), ` ${sep} `).replace(new RegExp(`^\\s*${s}\\s*|\\s*${s}\\s*$`, 'g'), '');
  return out.trim();
}
