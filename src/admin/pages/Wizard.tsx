import React, { useEffect, useState } from 'react';
import { Check, ChevronLeft, ChevronRight, Wand2 } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api, errMsg, hooks, toast, ui } from './_kit';

/* eslint-disable @typescript-eslint/no-explicit-any */
interface SetupStatus { completed: boolean; skipped: boolean; mode: 'easy' | 'advanced'; conflicts: Record<string, string>; site_name: string; permalinks: boolean; woocommerce: boolean; buddypress: boolean; importers: Record<string, string> }
interface Mod { id: string; label: string; description: string; enabled: boolean; available: boolean; requires: string }

const SITE_TYPES = [
  { v: 'blog', l: __('Personal blog', 'rankcraft-seo') },
  { v: 'news', l: __('News / magazine', 'rankcraft-seo') },
  { v: 'business', l: __('Local business', 'rankcraft-seo') },
  { v: 'shop', l: __('Online shop', 'rankcraft-seo') },
  { v: 'company', l: __('Company / organization', 'rankcraft-seo') },
  { v: 'portfolio', l: __('Portfolio / personal brand', 'rankcraft-seo') },
];

export default function Wizard() {
  const { Button, Card, CardContent, Checkbox, ErrorState, Field, Input, MediaInput, Notice, PageHeader, RadioGroup, Skeleton, SwitchRow } = ui;
  const { navigate } = hooks.useApp();
  const st = hooks.useFetch<SetupStatus>('setup');
  const mods = hooks.useFetch<Mod[]>('modules');
  const { settings } = hooks.useSettings();
  const [step, setStep] = useState(0);
  const [mode, setMode] = useState<'easy' | 'advanced'>('easy');
  const [siteType, setSiteType] = useState('blog');
  const [d, setD] = useState<any>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (settings && mods.data && !d) {
      setD({
        general: { knowledge_type: settings.general.knowledge_type, org_name: settings.general.org_name || st.data?.site_name || '', person_name: settings.general.person_name, org_logo: settings.general.org_logo, default_og_image: settings.general.default_og_image },
        sitemap: { enabled: settings.sitemap.enabled, include_images: settings.sitemap.include_images },
        archives: { noindex_empty_terms: settings.archives.noindex_empty_terms, date_noindex: settings.archives.date_noindex },
        advanced: { nofollow_external: settings.advanced.nofollow_external, open_external_blank: settings.advanced.open_external_blank, strip_category_base: settings.advanced.strip_category_base, redirect_attachments: settings.advanced.redirect_attachments },
        analytics: { ga4_id: settings.analytics?.ga4_id ?? '' },
        modules: Object.fromEntries(mods.data.map((m) => [m.id, m.enabled])),
      });
    }
  }, [settings, mods.data, st.data, d]);
  useEffect(() => { if (st.data) setMode(st.data.mode); }, [st.data]);

  if (st.error) return <ErrorState error={st.error} onRetry={st.reload} />;
  if (!st.data || !d || !mods.data) return <Skeleton className="h-96" />;
  const set = (section: string, patch: object) => setD((x: any) => ({ ...x, [section]: { ...x[section], ...patch } }));
  const chooseType = (t: string) => {
    setSiteType(t);
    set('general', { knowledge_type: t === 'portfolio' || t === 'blog' ? 'person' : 'organization' });
    set('modules', { local_seo: t === 'business', woocommerce: t === 'shop' ? true : d.modules.woocommerce });
    if (t === 'news') set('archives', { date_noindex: false });
  };
  const steps = [__('Start', 'rankcraft-seo'), __('Your site', 'rankcraft-seo'), __('Search engines', 'rankcraft-seo'), __('Modules', 'rankcraft-seo'), __('Done', 'rankcraft-seo')];
  const finish = async () => {
    setSaving(true);
    try {
      await api.post('setup', { mode, settings: d, complete: true });
      toast.success(__('Setup saved.', 'rankcraft-seo'));
      setStep(4);
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setSaving(false);
    }
  };
  const skip = async () => {
    await api.post('setup', { skip: true }).catch(() => undefined);
    navigate('dashboard');
  };
  const visibleMods = mode === 'advanced' ? mods.data : mods.data.filter((m) => ['redirections', 'monitor_404', 'local_seo', 'woocommerce', 'analytics', 'link_counter'].includes(m.id));

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader icon={<Wand2 />} title={__('Setup Wizard', 'rankcraft-seo')} description={__('A few questions to configure RankCraft SEO for your site. You can change everything later.', 'rankcraft-seo')} actions={step < 4 ? <Button variant="ghost" onClick={skip}>{__('Skip setup', 'rankcraft-seo')}</Button> : undefined} />
      <ol className="mb-4 flex flex-wrap gap-2" aria-label={__('Steps', 'rankcraft-seo')}>
        {steps.map((s, i) => (
          <li key={s} className={`flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium ${i === step ? 'bg-gray-900 text-white' : i < step ? 'bg-gray-200 text-gray-800' : 'bg-gray-100 text-gray-500'}`} aria-current={i === step ? 'step' : undefined}>
            {i < step ? <Check className="size-3" /> : <span>{i + 1}</span>}{s}
          </li>
        ))}
      </ol>
      <Card>
        <CardContent className="space-y-5 pt-6">
          {step === 0 && (
            <>
              <p className="text-gray-700">{sprintf(/* translators: %s: site name */ __('Let’s set up SEO for %s.', 'rankcraft-seo'), st.data.site_name)}</p>
              <RadioGroup name="nx-mode" value={mode} onChange={(v: string) => setMode(v as 'easy' | 'advanced')} stacked options={[{ value: 'easy', label: __('Easy — recommended settings, fewer questions', 'rankcraft-seo') }, { value: 'advanced', label: __('Advanced — review every option', 'rankcraft-seo') }]} />
              {!st.data.permalinks && <Notice tone="warning">{__('Your permalinks are set to "Plain". Choose a readable structure in Settings → Permalinks for better URLs and working sitemaps.', 'rankcraft-seo')}</Notice>}
              {Object.keys(st.data.conflicts).length > 0 && <Notice tone="warning">{__('These SEO plugins are active and would output duplicate tags:', 'rankcraft-seo')} {Object.values(st.data.conflicts).join(', ')}. {__('Import their data, then deactivate them.', 'rankcraft-seo')}</Notice>}
              {Object.keys(st.data.importers).length > 0 && <Notice tone="info">{__('Data found from:', 'rankcraft-seo')} {Object.values(st.data.importers).join(', ')}. <button type="button" className="cursor-pointer border-0 bg-transparent p-0 font-medium underline" onClick={() => navigate('import')}>{__('Import it (with preview and rollback)', 'rankcraft-seo')}</button></Notice>}
            </>
          )}
          {step === 1 && (
            <>
              <Field label={__('What kind of site is this?', 'rankcraft-seo')}><RadioGroup name="nx-site" value={siteType} onChange={chooseType} options={SITE_TYPES.map((t) => ({ value: t.v, label: t.l }))} /></Field>
              <Field label={__('This website represents', 'rankcraft-seo')}><RadioGroup name="nx-kg" value={d.general.knowledge_type} onChange={(v: string) => set('general', { knowledge_type: v })} options={[{ value: 'organization', label: __('An organization', 'rankcraft-seo') }, { value: 'person', label: __('A person', 'rankcraft-seo') }]} /></Field>
              {d.general.knowledge_type === 'organization'
                ? <Field label={__('Organization name', 'rankcraft-seo')} htmlFor="wz-org"><Input id="wz-org" value={d.general.org_name} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set('general', { org_name: e.target.value })} /></Field>
                : <Field label={__('Your name', 'rankcraft-seo')} htmlFor="wz-person"><Input id="wz-person" value={d.general.person_name} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set('general', { person_name: e.target.value })} /></Field>}
              <Field label={__('Logo', 'rankcraft-seo')} htmlFor="wz-logo" help={__('Square, at least 112×112 px.', 'rankcraft-seo')}><MediaInput id="wz-logo" value={d.general.org_logo} onChange={(v: string) => set('general', { org_logo: v })} /></Field>
              <Field label={__('Default social sharing image', 'rankcraft-seo')} htmlFor="wz-og" help={__('Used when a page has no featured image. 1200×630 px works best.', 'rankcraft-seo')}><MediaInput id="wz-og" value={d.general.default_og_image} onChange={(v: string) => set('general', { default_og_image: v })} /></Field>
            </>
          )}
          {step === 2 && (
            <div className="divide-y divide-gray-100">
              <SwitchRow id="wz-sm" label={__('XML sitemap', 'rankcraft-seo')} help={__('Submit /sitemap_index.xml in Google Search Console.', 'rankcraft-seo')} checked={d.sitemap.enabled} onChange={(v: boolean) => set('sitemap', { enabled: v })} />
              <SwitchRow id="wz-img" label={__('Include images in the sitemap', 'rankcraft-seo')} checked={d.sitemap.include_images} onChange={(v: boolean) => set('sitemap', { include_images: v })} />
              <SwitchRow id="wz-empty" label={__('Noindex empty category and tag archives', 'rankcraft-seo')} checked={d.archives.noindex_empty_terms} onChange={(v: boolean) => set('archives', { noindex_empty_terms: v })} />
              <SwitchRow id="wz-att" label={__('Redirect attachment pages to their parent', 'rankcraft-seo')} checked={d.advanced.redirect_attachments} onChange={(v: boolean) => set('advanced', { redirect_attachments: v })} />
              {mode === 'advanced' && <SwitchRow id="wz-date" label={__('Noindex date archives', 'rankcraft-seo')} checked={d.archives.date_noindex} onChange={(v: boolean) => set('archives', { date_noindex: v })} />}
              {mode === 'advanced' && <SwitchRow id="wz-nf" label={__('Add nofollow to external links', 'rankcraft-seo')} checked={d.advanced.nofollow_external} onChange={(v: boolean) => set('advanced', { nofollow_external: v })} />}
              {mode === 'advanced' && <SwitchRow id="wz-blank" label={__('Open external links in a new tab', 'rankcraft-seo')} checked={d.advanced.open_external_blank} onChange={(v: boolean) => set('advanced', { open_external_blank: v })} />}
              {mode === 'advanced' && <SwitchRow id="wz-catbase" label={__('Strip the category base (/category/) from URLs', 'rankcraft-seo')} help={__('Old URLs are redirected with a 301.', 'rankcraft-seo')} checked={d.advanced.strip_category_base} onChange={(v: boolean) => set('advanced', { strip_category_base: v })} />}
              <div className="py-3"><Field label={__('Google Analytics 4 Measurement ID (optional)', 'rankcraft-seo')} htmlFor="wz-ga4" help={__('Adds the GA4 tag. Connect Search Console later under Analytics.', 'rankcraft-seo')}><Input id="wz-ga4" className="max-w-xs" placeholder="G-XXXXXXXXXX" value={d.analytics.ga4_id} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set('analytics', { ga4_id: e.target.value })} /></Field></div>
            </div>
          )}
          {step === 3 && (
            <ul className="space-y-3">
              {visibleMods.map((m) => (
                <li key={m.id} className="flex items-start gap-3">
                  <Checkbox id={`wz-m-${m.id}`} checked={!!d.modules[m.id] && m.available} disabled={!m.available} onCheckedChange={(v: boolean) => set('modules', { [m.id]: v })} />
                  <label htmlFor={`wz-m-${m.id}`} className="min-w-0"><span className="font-medium text-gray-900">{m.label}</span>{!m.available && <span className="ml-1 text-xs text-gray-500">({sprintf(/* translators: %s: plugin */ __('needs %s', 'rankcraft-seo'), m.requires)})</span>}<span className="block text-sm text-gray-500">{m.description}</span></label>
                </li>
              ))}
            </ul>
          )}
          {step === 4 && (
            <div className="space-y-3 text-center">
              <div className="mx-auto flex size-12 items-center justify-center rounded-full bg-gray-900 text-white"><Check /></div>
              <p className="text-lg font-semibold text-gray-900">{__('RankCraft SEO is set up.', 'rankcraft-seo')}</p>
              <p className="text-sm text-gray-600">{__('Next: add a focus keyword to your most important pages, connect Search Console under Analytics, and submit your sitemap.', 'rankcraft-seo')}</p>
              <div className="flex flex-wrap justify-center gap-2"><Button onClick={() => { window.location.href = window.location.pathname + '?page=rankcraft-seo'; }}>{__('Go to the dashboard', 'rankcraft-seo')}</Button><Button variant="outline" onClick={() => navigate('analytics')}>{__('Connect Search Console', 'rankcraft-seo')}</Button></div>
            </div>
          )}
        </CardContent>
      </Card>
      {step < 4 && (
        <div className="mt-4 flex justify-between">
          <Button variant="outline" disabled={step === 0} onClick={() => setStep(step - 1)}><ChevronLeft />{__('Back', 'rankcraft-seo')}</Button>
          {step < 3 ? <Button onClick={() => setStep(step + 1)}>{__('Continue', 'rankcraft-seo')}<ChevronRight /></Button> : <Button loading={saving} onClick={finish}><Check />{__('Save and finish', 'rankcraft-seo')}</Button>}
        </div>
      )}
    </div>
  );
}
