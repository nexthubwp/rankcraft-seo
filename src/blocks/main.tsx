/**
 * Editor side of the RankCraft SEO FAQ and HowTo blocks. Rendering happens in
 * PHP (includes/Blocks/Blocks.php); the editor only edits attributes.
 * Uses the block editor's own globals (wp.blocks, wp.blockEditor, wp.components).
 */
import React from 'react';
import { __ } from '@wordpress/i18n';

/* eslint-disable @typescript-eslint/no-explicit-any */
const wp = (window as any).wp;
const { registerBlockType } = wp.blocks;
const { useBlockProps, InspectorControls } = wp.blockEditor;
const { Button, PanelBody, SelectControl, TextControl, TextareaControl } = wp.components;

type Row = { id: string; [k: string]: string };
const uid = () => Math.random().toString(36).slice(2, 10);

function Rows({ rows, fields, onChange, addLabel, itemLabel }: { rows: Row[]; fields: { key: string; label: string; multiline?: boolean }[]; onChange: (r: Row[]) => void; addLabel: string; itemLabel: (i: number) => string }) {
  const set = (i: number, key: string, v: string) => onChange(rows.map((r, j) => (j === i ? { ...r, [key]: v } : r)));
  const move = (i: number, d: number) => {
    const next = [...rows];
    const [x] = next.splice(i, 1);
    next.splice(i + d, 0, x);
    onChange(next);
  };
  return (
    <div className="nxseo-block-rows">
      {rows.map((r, i) => (
        <div key={r.id} className="nxseo-block-row" style={{ border: '1px solid #ddd', borderRadius: 4, padding: 12, marginBottom: 12 }}>
          <p style={{ margin: '0 0 8px', fontWeight: 600 }}>{itemLabel(i)}</p>
          {fields.map((f) => (f.multiline
            ? <TextareaControl key={f.key} label={f.label} value={r[f.key] || ''} onChange={(v: string) => set(i, f.key, v)} __nextHasNoMarginBottom />
            : <TextControl key={f.key} label={f.label} value={r[f.key] || ''} onChange={(v: string) => set(i, f.key, v)} __nextHasNoMarginBottom __next40pxDefaultSize />))}
          <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
            <Button variant="secondary" size="small" disabled={i === 0} onClick={() => move(i, -1)}>{__('Move up', 'rankcraft-seo')}</Button>
            <Button variant="secondary" size="small" disabled={i === rows.length - 1} onClick={() => move(i, 1)}>{__('Move down', 'rankcraft-seo')}</Button>
            <Button variant="tertiary" size="small" isDestructive onClick={() => onChange(rows.filter((_, j) => j !== i))}>{__('Remove', 'rankcraft-seo')}</Button>
          </div>
        </div>
      ))}
      <Button variant="primary" onClick={() => onChange([...rows, { id: uid() }])}>{addLabel}</Button>
    </div>
  );
}

registerBlockType('nexpress-seo/faq', {
  apiVersion: 3,
  title: __('FAQ (RankCraft SEO)', 'rankcraft-seo'),
  description: __('Questions and answers with FAQPage structured data.', 'rankcraft-seo'),
  category: 'text',
  icon: 'editor-help',
  keywords: ['faq', 'questions', 'schema'],
  attributes: { questions: { type: 'array', default: [] }, headingLevel: { type: 'number', default: 3 } },
  edit({ attributes, setAttributes }: any) {
    const props = useBlockProps();
    return (
      <div {...props}>
        <InspectorControls>
          <PanelBody title={__('FAQ settings', 'rankcraft-seo')}>
            <SelectControl label={__('Question heading', 'rankcraft-seo')} value={String(attributes.headingLevel)} options={[2, 3, 4, 5, 6].map((n) => ({ label: `H${n}`, value: String(n) }))} onChange={(v: string) => setAttributes({ headingLevel: Number(v) })} __nextHasNoMarginBottom />
          </PanelBody>
        </InspectorControls>
        <p style={{ fontWeight: 600 }}>{__('FAQ (adds FAQPage schema)', 'rankcraft-seo')}</p>
        <Rows
          rows={attributes.questions}
          onChange={(questions) => setAttributes({ questions })}
          fields={[{ key: 'question', label: __('Question', 'rankcraft-seo') }, { key: 'answer', label: __('Answer', 'rankcraft-seo'), multiline: true }]}
          addLabel={__('Add question', 'rankcraft-seo')}
          itemLabel={(i) => `${__('Question', 'rankcraft-seo')} ${i + 1}`}
        />
      </div>
    );
  },
  save: () => null,
});

registerBlockType('nexpress-seo/howto', {
  apiVersion: 3,
  title: __('How-to (RankCraft SEO)', 'rankcraft-seo'),
  description: __('Step-by-step instructions with HowTo structured data.', 'rankcraft-seo'),
  category: 'text',
  icon: 'list-view',
  keywords: ['howto', 'steps', 'schema'],
  attributes: { description: { type: 'string', default: '' }, totalTime: { type: 'string', default: '' }, steps: { type: 'array', default: [] } },
  edit({ attributes, setAttributes }: any) {
    const props = useBlockProps();
    return (
      <div {...props}>
        <InspectorControls>
          <PanelBody title={__('How-to settings', 'rankcraft-seo')}>
            <TextControl label={__('Total time (ISO 8601, e.g. PT30M)', 'rankcraft-seo')} value={attributes.totalTime} onChange={(v: string) => setAttributes({ totalTime: v })} __nextHasNoMarginBottom __next40pxDefaultSize />
          </PanelBody>
        </InspectorControls>
        <p style={{ fontWeight: 600 }}>{__('How-to (adds HowTo schema)', 'rankcraft-seo')}</p>
        <TextareaControl label={__('Description', 'rankcraft-seo')} value={attributes.description} onChange={(v: string) => setAttributes({ description: v })} __nextHasNoMarginBottom />
        <div style={{ height: 12 }} />
        <Rows
          rows={attributes.steps}
          onChange={(steps) => setAttributes({ steps })}
          fields={[{ key: 'name', label: __('Step title', 'rankcraft-seo') }, { key: 'text', label: __('Instructions', 'rankcraft-seo'), multiline: true }]}
          addLabel={__('Add step', 'rankcraft-seo')}
          itemLabel={(i) => `${__('Step', 'rankcraft-seo')} ${i + 1}`}
        />
      </div>
    );
  },
  save: () => null,
});
