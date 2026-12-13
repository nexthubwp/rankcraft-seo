import React, { useState } from 'react';
import { Link2, Plus, Trash2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '@/lib/api';
import { Button, Field, Input, Select, Textarea } from '@/components/ui/primitives';
import { SwitchRow } from '@/components/ui/radix';

/* eslint-disable @typescript-eslint/no-explicit-any */
export interface SchemaField { key: string; label: string; type: string; required?: boolean; placeholder?: string; options?: string[]; sub?: SchemaField[] }
export type SchemaDefs = Record<string, { label: string; fields: SchemaField[] }>;

function parse(raw: string): { type: string; data: Record<string, any> } {
  try {
    const d = JSON.parse(raw || '{}');
    return d && typeof d.type === 'string' ? { type: d.type, data: d.data ?? {} } : { type: '', data: {} };
  } catch {
    return { type: '', data: {} };
  }
}

function FieldInput({ f, value, onChange, id }: { f: SchemaField; value: any; onChange: (v: any) => void; id: string }) {
  switch (f.type) {
    case 'textarea':
    case 'code':
      return <Textarea id={id} rows={f.type === 'code' ? 6 : 3} className={f.type === 'code' ? 'font-mono text-xs' : undefined} placeholder={f.placeholder} value={value ?? ''} onChange={(e) => onChange(e.target.value)} />;
    case 'select':
      return <Select id={id} value={value ?? ''} onChange={(e) => onChange(e.target.value)}><option value="">—</option>{(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}</Select>;
    case 'list':
      return <Textarea id={id} rows={3} placeholder={__('One per line', 'rankcraft-seo')} value={Array.isArray(value) ? value.join('\n') : ''} onChange={(e) => onChange(e.target.value.split('\n'))} />;
    default: {
      const t = f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : f.type === 'datetime' ? 'datetime-local' : 'text';
      return <Input id={id} type={t} placeholder={f.placeholder ?? (f.type === 'duration' ? 'PT30M' : undefined)} value={value ?? ''} onChange={(e) => onChange(e.target.value)} />;
    }
  }
}

function Pairs({ f, value, onChange, id }: { f: SchemaField; value: any; onChange: (v: any) => void; id: string }) {
  const rows: Record<string, string>[] = Array.isArray(value) && value.length ? value : [{}];
  const setRow = (i: number, k: string, v: string) => onChange(rows.map((r, j) => (j === i ? { ...r, [k]: v } : r)));
  return (
    <div className="space-y-2">
      {rows.map((r, i) => (
        <div key={i} className="space-y-1.5 rounded-lg border border-gray-200 p-2">
          {(f.sub ?? []).map((sf) => (
            <FieldInput key={sf.key} id={`${id}-${i}-${sf.key}`} f={{ ...sf, placeholder: sf.label }} value={r[sf.key]} onChange={(v) => setRow(i, sf.key, v)} />
          ))}
          {rows.length > 1 && <Button variant="ghost" size="sm" onClick={() => onChange(rows.filter((_, j) => j !== i))}><Trash2 />{__('Remove', 'rankcraft-seo')}</Button>}
        </div>
      ))}
      <Button variant="outline" size="sm" onClick={() => onChange([...rows, {}])}><Plus />{__('Add', 'rankcraft-seo')}</Button>
    </div>
  );
}

/** Per-post rich result (Recipe, Event, Product …) stored as JSON in _nxseo_schema. */
export function RichSchema({ defs, value, onChange }: { defs: SchemaDefs; value: string; onChange: (json: string) => void }) {
  const cur = parse(value);
  const def = cur.type ? defs[cur.type] : undefined;
  const write = (type: string, data: Record<string, any>) => onChange(type ? JSON.stringify({ type, data }) : '');
  return (
    <div className="space-y-3">
      <Field label={__('Rich result', 'rankcraft-seo')} htmlFor="nx-rich" help={__('Adds a structured-data node for this content. Values may use variables such as %%title%%, %%excerpt%% and %%featured_image%%.', 'rankcraft-seo')}>
        <Select id="nx-rich" value={cur.type} onChange={(e) => write(e.target.value, {})}>
          <option value="">{__('None', 'rankcraft-seo')}</option>
          {Object.entries(defs).map(([k, d]) => <option key={k} value={k}>{d.label}</option>)}
        </Select>
      </Field>
      {def && def.fields.map((f) => {
        const id = `nx-rich-${f.key}`;
        const set = (v: any) => write(cur.type, { ...cur.data, [f.key]: v });
        if (f.type === 'bool') return <SwitchRow key={f.key} id={id} label={f.label} checked={!!cur.data[f.key]} onChange={set} />;
        return (
          <Field key={f.key} label={f.required ? `${f.label} *` : f.label} htmlFor={id}>
            {f.type === 'pairs' ? <Pairs f={f} id={id} value={cur.data[f.key]} onChange={set} /> : <FieldInput f={f} id={id} value={cur.data[f.key]} onChange={set} />}
          </Field>
        );
      })}
      {def && def.fields.some((f) => f.required && (cur.data[f.key] === undefined || cur.data[f.key] === '' || (Array.isArray(cur.data[f.key]) && !cur.data[f.key].length))) && (
        <p className="text-xs text-neutral-600">{__('Fill in the fields marked * or search engines will ignore this rich result.', 'rankcraft-seo')}</p>
      )}
    </div>
  );
}

interface Suggestion { id: number; title: string; url: string; keyword: string; reason: string }

/** Internal link suggestions for the current content. */
export function LinkSuggestions({ postId, content, keyword }: { postId: number; content: string; keyword: string }) {
  const [items, setItems] = useState<Suggestion[] | null>(null);
  const [busy, setBusy] = useState(false);
  const [copied, setCopied] = useState(0);
  const load = async () => {
    setBusy(true);
    try {
      setItems(await api.post<Suggestion[]>('links/suggest', { post_id: postId, content, keyword }));
    } catch {
      setItems([]);
    } finally {
      setBusy(false);
    }
  };
  const copy = (s: Suggestion) => {
    void navigator.clipboard?.writeText(s.url);
    setCopied(s.id);
  };
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2">
        <p className="flex items-center gap-1.5 text-[13px] font-semibold text-gray-900"><Link2 className="size-4" />{__('Internal link suggestions', 'rankcraft-seo')}</p>
        <Button size="sm" variant="outline" loading={busy} onClick={load}>{items ? __('Refresh', 'rankcraft-seo') : __('Suggest', 'rankcraft-seo')}</Button>
      </div>
      {items && items.length === 0 && <p className="text-xs text-gray-500">{__('No related published content found yet.', 'rankcraft-seo')}</p>}
      {items && items.length > 0 && (
        <ul className="divide-y divide-gray-100 text-[13px]">
          {items.map((s) => (
            <li key={s.id} className="flex items-start justify-between gap-2 py-1.5">
              <div className="min-w-0"><a href={s.url} target="_blank" rel="noopener noreferrer" className="block truncate font-medium text-gray-900 hover:underline">{s.title}</a><span className="text-[11px] text-gray-500">{s.keyword ? sprintf(/* translators: %s: keyword */ __('Anchor idea: “%s”', 'rankcraft-seo'), s.keyword) : s.reason}</span></div>
              <Button size="sm" variant="ghost" onClick={() => copy(s)}>{copied === s.id ? __('Copied', 'rankcraft-seo') : __('Copy URL', 'rankcraft-seo')}</Button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
