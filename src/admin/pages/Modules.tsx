import React, { useState } from 'react';
import { Blocks } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { api, errMsg, hooks, toast, ui } from './_kit';

interface Mod { id: string; label: string; description: string; enabled: boolean; available: boolean; requires: string }

export default function Modules() {
  const { Badge, Card, CardContent, ErrorState, PageHeader, Skeleton, Switch } = ui;
  const list = hooks.useFetch<Mod[]>('modules');
  const [busy, setBusy] = useState('');
  if (list.error) return <ErrorState error={list.error} onRetry={list.reload} />;
  if (!list.data) return <Skeleton className="h-96" />;
  const toggle = async (m: Mod, on: boolean) => {
    setBusy(m.id);
    try {
      list.setData(await api.post<Mod[]>('modules', { modules: { [m.id]: on } }));
      toast.success(on ? sprintf(/* translators: %s: module */ __('%s turned on. Reloading…', 'rankcraft-seo'), m.label) : sprintf(/* translators: %s: module */ __('%s turned off. Its data is kept. Reloading…', 'rankcraft-seo'), m.label));
      window.setTimeout(() => window.location.reload(), 800);
    } catch (e) {
      toast.error(errMsg(e));
    } finally {
      setBusy('');
    }
  };
  return (
    <div>
      <PageHeader icon={<Blocks />} title={__('Modules', 'rankcraft-seo')} description={__('Turn features on or off. A switched-off module loads no code and adds nothing to your pages; its settings and data are kept.', 'rankcraft-seo')} />
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {list.data.map((m) => (
          <Card key={m.id}>
            <CardContent className="flex items-start justify-between gap-4 pt-5">
              <div className="min-w-0">
                <label htmlFor={`mod-${m.id}`} className="flex flex-wrap items-center gap-2 text-[15px] font-semibold text-gray-900">
                  {m.label}
                  {m.enabled && m.available && <Badge variant="success">{__('On', 'rankcraft-seo')}</Badge>}
                  {!m.available && <Badge>{sprintf(/* translators: %s: plugin */ __('Needs %s', 'rankcraft-seo'), m.requires)}</Badge>}
                </label>
                <p className="mt-1 text-sm text-gray-500">{m.description}</p>
              </div>
              <Switch id={`mod-${m.id}`} checked={m.enabled && m.available} disabled={!m.available || busy === m.id} onCheckedChange={(v: boolean) => toggle(m, v)} />
            </CardContent>
          </Card>
        ))}
      </div>
    </div>
  );
}
