import React from 'react';
import { MapPin, Plus, ShoppingBag, Trash2 } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { hooks, ui, useSectionSettings } from './_kit';
import { registry } from '@/lib/registry';
import { LockedItem } from '@/components/pro';

export function LocalSEO() {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Checkbox, Field, Input, MediaInput, Notice, PageHeader, SaveBar, Select, Skeleton, SwitchRow, Textarea, Table } = ui;
  // RankCraft SEO Pro: multiple locations, maps and store locator.
  const Locations = registry.page('local.locations');
  const { s, update, save, saving, dirty, reset } = useSectionSettings();
  const status = hooks.useFetch<{ types: string[]; missing: string[]; preview: object; pages: { id: number; title: string }[] }>('local/status');
  if (!s) return <Skeleton className="h-96" />;
  const l = s.local;
  const set = (patch: object) => update({ local: patch });
  const text = (key: string, label: string, props: object = {}) => (
    <Field label={label} htmlFor={`lc-${key}`}><Input id={`lc-${key}`} value={l[key]} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set({ [key]: e.target.value })} {...props} /></Field>
  );
  const food = ['Restaurant', 'FoodEstablishment', 'Bakery', 'CafeOrCoffeeShop', 'BarOrPub'].includes(l.type);
  const onSave = async () => { await save(); status.reload(); };
  return (
    <div>
      <PageHeader icon={<MapPin />} title={__('Local SEO', 'rankcraft-seo')} description={__('Business details for LocalBusiness structured data, printed on the homepage and your contact/about page. Show them anywhere with [rankcraft_local].', 'rankcraft-seo')} />
      <Card className="mb-4"><CardContent className="pt-2"><SwitchRow id="lc-on" label={__('Enable Local SEO', 'rankcraft-seo')} checked={s.modules.local_seo} onChange={(v: boolean) => update({ modules: { local_seo: v } })} /></CardContent></Card>
      {s.modules.local_seo && status.data && status.data.missing.length > 0 && <Notice tone="warning" className="mb-4">{__('Schema is not printed until these are filled in:', 'rankcraft-seo')} {status.data.missing.join(', ')}</Notice>}
      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>{__('Business information', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <Field label={__('Business type', 'rankcraft-seo')} htmlFor="lc-type"><Select id="lc-type" value={l.type} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => set({ type: e.target.value })}>{(status.data?.types ?? [l.type]).map((t) => <option key={t} value={t}>{t.replace(/([a-z])([A-Z])/g, '$1 $2')}</option>)}</Select></Field>
            {text('name', __('Business name', 'rankcraft-seo'))}
            <Field label={__('Description', 'rankcraft-seo')} htmlFor="lc-desc" className="sm:col-span-2"><Textarea id="lc-desc" rows={2} value={l.description} onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => set({ description: e.target.value })} /></Field>
            {text('phone', __('Phone', 'rankcraft-seo'), { type: 'tel' })}
            {text('email', __('Email', 'rankcraft-seo'), { type: 'email' })}
            {text('price_range', __('Price range', 'rankcraft-seo'), { placeholder: '$$' })}
            {text('area_served', __('Area served', 'rankcraft-seo'))}
            {food && text('cuisine', __('Cuisine', 'rankcraft-seo'))}
            {food && text('menu_url', __('Menu URL', 'rankcraft-seo'), { type: 'url' })}
            <Field label={__('Contact page', 'rankcraft-seo')} htmlFor="lc-contact" help={__('Also gets the LocalBusiness schema.', 'rankcraft-seo')}><Select id="lc-contact" value={String(l.contact_page || 0)} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => set({ contact_page: Number(e.target.value) })}><option value="0">{__('Auto (slug contact/location)', 'rankcraft-seo')}</option>{(status.data?.pages ?? []).map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</Select></Field>
            <Field label={__('About page', 'rankcraft-seo')} htmlFor="lc-about"><Select id="lc-about" value={String(l.about_page || 0)} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => set({ about_page: Number(e.target.value) })}><option value="0">{__('None', 'rankcraft-seo')}</option>{(status.data?.pages ?? []).map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</Select></Field>
            <Field label={__('Image', 'rankcraft-seo')} htmlFor="lc-img" className="sm:col-span-2"><MediaInput id="lc-img" value={l.image} onChange={(v: string) => set({ image: v })} /></Field>
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>{__('Location', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2">{text('street', __('Street address', 'rankcraft-seo'))}</div>
            {text('city', __('City', 'rankcraft-seo'))}
            {text('region', __('Region / state', 'rankcraft-seo'))}
            {text('postal', __('Postal code', 'rankcraft-seo'))}
            {text('country', __('Country (ISO code)', 'rankcraft-seo'), { placeholder: 'US' })}
            {text('lat', __('Latitude', 'rankcraft-seo'), { inputMode: 'decimal' })}
            {text('lng', __('Longitude', 'rankcraft-seo'), { inputMode: 'decimal' })}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>{__('Opening hours', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent>
            <Table><tbody>
              {l.hours.map((h: { day: string; closed: boolean; opens: string; closes: string }, i: number) => (
                <tr key={h.day} className="">
                  <td className="py-2 font-medium">{h.day}</td>
                  <td className="py-2"><label className="flex items-center gap-2 text-xs text-gray-600"><Checkbox checked={h.closed} onCheckedChange={(v: boolean) => set({ hours: l.hours.map((x: object, j: number) => (j === i ? { ...x, closed: !!v } : x)) })} />{__('Closed', 'rankcraft-seo')}</label></td>
                  <td className="py-2"><Input type="time" disabled={h.closed} value={h.opens} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set({ hours: l.hours.map((x: object, j: number) => (j === i ? { ...x, opens: e.target.value } : x)) })} aria-label={`${h.day} opens`} /></td>
                  <td className="py-2 pl-2"><Input type="time" disabled={h.closed} value={h.closes} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set({ hours: l.hours.map((x: object, j: number) => (j === i ? { ...x, closes: e.target.value } : x)) })} aria-label={`${h.day} closes`} /></td>
                </tr>
              ))}
            </tbody></Table>
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>{__('Social profiles', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Google Business Profile, Facebook, Yelp, TripAdvisor…', 'rankcraft-seo')}</CardDescription></CardHeader>
          <CardContent className="space-y-2">
            {l.same_as.map((u: string, i: number) => (
              <div key={i} className="flex gap-2"><Input type="url" value={u} onChange={(e: React.ChangeEvent<HTMLInputElement>) => set({ same_as: l.same_as.map((x: string, j: number) => (j === i ? e.target.value : x)) })} aria-label={__('Profile URL', 'rankcraft-seo')} /><Button variant="ghost" size="icon" onClick={() => set({ same_as: l.same_as.filter((_: string, j: number) => j !== i) })} aria-label={__('Remove', 'rankcraft-seo')}><Trash2 /></Button></div>
            ))}
            <Button variant="outline" size="sm" onClick={() => set({ same_as: [...l.same_as, ''] })}><Plus />{__('Add profile', 'rankcraft-seo')}</Button>
          </CardContent>
        </Card>
        {status.data && (
          <Card className="lg:col-span-2">
            <CardHeader><CardTitle>{__('LocalBusiness JSON-LD (saved values)', 'rankcraft-seo')}</CardTitle></CardHeader>
            <CardContent><pre className="max-h-80 overflow-auto rounded-lg bg-gray-900 p-4 text-xs text-gray-100">{JSON.stringify(status.data.preview, null, 2)}</pre></CardContent>
          </Card>
        )}
      </div>
      {Locations && <div className="mt-4"><Locations /></div>}
      <SaveBar dirty={dirty} saving={saving} onSave={onSave} onReset={reset} />
    </div>
  );
}

export function WooCommerceSEO() {
  const { Card, CardContent, CardDescription, CardHeader, CardTitle, Notice, PageHeader, SaveBar, Skeleton, StatCard, SwitchRow } = ui;
  const { s, update, save, saving, dirty, reset } = useSectionSettings();
  const st = hooks.useFetch<{ active: boolean; products: number; currency: string; preview: object | null }>('woo/status');
  if (!s || !st.data) return <Skeleton className="h-96" />;
  if (!st.data.active) return <Notice tone="info">{__('WooCommerce is not active.', 'rankcraft-seo')}</Notice>;
  const w = s.woocommerce;
  const Advanced = registry.page('woocommerce.advanced');
  return (
    <div>
      <PageHeader icon={<ShoppingBag />} title={__('WooCommerce SEO', 'rankcraft-seo')} description={__('Product rich results and store-specific SEO rules. Product titles, descriptions and category SEO use the regular RankCraft SEO fields.', 'rankcraft-seo')} />
      <div className="mb-4 grid gap-4 sm:grid-cols-2"><StatCard label={__('Published products', 'rankcraft-seo')} value={st.data.products} icon={<ShoppingBag />} /><StatCard label={__('Store currency', 'rankcraft-seo')} value={st.data.currency} icon={<ShoppingBag />} tone="green" /></div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>{__('Product schema', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent className="divide-y divide-gray-100">
            <SwitchRow id="wc-on" label={__('Product schema (price, SKU, availability, images, reviews)', 'rankcraft-seo')} checked={w.product_schema} onChange={(v: boolean) => update({ woocommerce: { product_schema: v } })} />
            <SwitchRow id="wc-dup" label={__('Remove WooCommerce’s own product markup', 'rankcraft-seo')} help={__('Prevents two competing Product entities on the same page.', 'rankcraft-seo')} checked={w.remove_wc_schema} onChange={(v: boolean) => update({ woocommerce: { remove_wc_schema: v } })} />
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>{__('Indexing', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Breadcrumbs follow product categories automatically.', 'rankcraft-seo')}</CardDescription></CardHeader>
          <CardContent className="divide-y divide-gray-100">
            <SwitchRow id="wc-cart" label={__('Noindex cart, checkout and account pages', 'rankcraft-seo')} checked={w.noindex_cart} onChange={(v: boolean) => update({ woocommerce: { noindex_cart: v } })} />
            <SwitchRow id="wc-hidden" label={__('Noindex products hidden from the catalog', 'rankcraft-seo')} checked={w.noindex_hidden} onChange={(v: boolean) => update({ woocommerce: { noindex_hidden: v } })} />
          </CardContent>
        </Card>
        {Advanced ? <div className="lg:col-span-2"><Advanced /></div> : (
          <Card className="lg:col-span-2">
            <CardHeader><CardTitle>{__('Advanced WooCommerce SEO', 'rankcraft-seo')}</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              <LockedItem label={__('Brand and GTIN from attributes or custom fields', 'rankcraft-seo')} description={__('Map a product attribute to the schema brand and a custom field to GTIN.', 'rankcraft-seo')} />
              <LockedItem label={__('Variation canonicals', 'rankcraft-seo')} description={__('Point ?attribute_… variation URLs to the main product.', 'rankcraft-seo')} />
            </CardContent>
          </Card>
        )}
        {st.data.preview && <Card className="lg:col-span-2"><CardHeader><CardTitle>{__('Preview: latest product', 'rankcraft-seo')}</CardTitle></CardHeader><CardContent><pre className="max-h-96 overflow-auto rounded-lg bg-gray-900 p-4 text-xs text-gray-100">{JSON.stringify(st.data.preview, null, 2)}</pre></CardContent></Card>}
      </div>
      <SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} />
    </div>
  );
}
