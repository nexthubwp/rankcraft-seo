import React, { useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, BarChart3, Download, Eye, Link2, MousePointerClick, RefreshCw, Search, TrendingUp, Unplug, Users } from 'lucide-react';
import { CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { __, sprintf } from '@wordpress/i18n';
import { api, downloadText, errMsg, fmtDate, hooks, toast, ui, useSectionSettings } from './_kit';
import { registry } from '@/lib/registry';
import { LockedItem } from '@/components/pro';

interface GStatus {
  mode: 'central' | 'direct' | 'hub'; via: '' | 'central' | 'direct' | 'hub'; configured: boolean; config_problem: string; service_problem: string; connected: boolean; state: 'connected' | 'revoked' | 'disconnected';
  account: { email: string; connected_by: string; connected_at: number } | null; error: { code: string; message: string; at: number } | null; client_changed: boolean;
  property: string; connected_at: number; connected_by: string; last_sync: number; sync_error: string; scopes: string[]; granted: string[]; missing: string[];
  sitemap_submit: { enabled: boolean; granted: boolean };
  ga4: { last_sync: number; sync_error: string; granted: boolean; property: string; stream: string; property_name: string; account_name: string; stream_name: string; measurement_id: string };
  broker: { configured: boolean; source: string; problem: string; sites: number; connected: number } | null;
  hub?: { state: string; linked: boolean; can_connect: boolean; stale: boolean; api: number; url: string };
}

/** Results the NextPress Hub sends back (?npc_google=…) mapped to the same messages. */
const HUB_RETURN: Record<string, string> = { connected: 'connected', cancelled: 'denied', denied: 'scope', error: 'token', invalid: 'state' };
interface Row { keys: string[]; clicks: number; impressions: number; ctr: number; position: number }
interface Report { property: string; range: { start: string; end: string; days: number }; country?: string; countries?: Row[]; device?: string; devices?: Row[]; totals: Row; previous: Row; daily: { date: string; clicks: number; impressions: number; ctr: number; position: number }[]; queries: Row[]; pages: Row[]; tracked?: { keyword: string; current: Row | null; previous: Row | null }[] }

function Delta({ cur, prev, invert = false, pct = false }: { cur: number; prev: number; invert?: boolean; pct?: boolean }) {
  if (!prev) return null;
  const d = pct ? (cur - prev) * 100 : ((cur - prev) / prev) * 100;
  const good = invert ? d < 0 : d > 0;
  if (Math.abs(d) < 0.05) return <span className="text-xs text-gray-400">±0</span>;
  return <span className={`inline-flex items-center text-xs font-medium ${good ? 'text-neutral-900' : 'text-neutral-900'}`}>{d > 0 ? <ArrowUp className="size-3" /> : <ArrowDown className="size-3" />}{Math.abs(d).toFixed(1)}{pct ? 'pt' : '%'}</span>;
}

function RowsTable({ title, rows, label }: { title: string; rows: Row[]; label: string }) {
  const { Card, CardContent, CardHeader, CardTitle, EmptyState, Table } = ui;
  return (
    <Card>
      <CardHeader><CardTitle>{title}</CardTitle></CardHeader>
      <CardContent className="overflow-x-auto">
        {rows.length === 0 ? <EmptyState title={__('No data for this period', 'rankcraft-seo')} /> : (
          <Table>
            <thead><tr><th className="py-2">{label}</th><th className="py-2 text-right">{__('Clicks', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Impr.', 'rankcraft-seo')}</th><th className="py-2 text-right">CTR</th><th className="py-2 text-right">{__('Pos.', 'rankcraft-seo')}</th></tr></thead>
            <tbody>{rows.slice(0, 25).map((r) => <tr key={r.keys[0]} className=""><td className="max-w-[280px] truncate py-2" title={r.keys[0]}>{r.keys[0]}</td><td className="py-2 text-right">{r.clicks}</td><td className="py-2 text-right">{r.impressions}</td><td className="py-2 text-right">{(r.ctr * 100).toFixed(1)}%</td><td className="py-2 text-right">{r.position.toFixed(1)}</td></tr>)}</tbody>
          </Table>
        )}
      </CardContent>
    </Card>
  );
}

/** Search Console uses ISO 3166-1 alpha-3 codes; show a readable name where the browser knows the region. */
const A3: Record<string, string> = { usa: 'US', ind: 'IN', gbr: 'GB', deu: 'DE', fra: 'FR', can: 'CA', aus: 'AU', bra: 'BR', esp: 'ES', ita: 'IT', nld: 'NL', jpn: 'JP', mex: 'MX', idn: 'ID', phl: 'PH', pak: 'PK', bgd: 'BD', nga: 'NG', zaf: 'ZA', tur: 'TR', pol: 'PL', swe: 'SE', che: 'CH', bel: 'BE', aut: 'AT', irl: 'IE', nzl: 'NZ', sgp: 'SG', mys: 'MY', are: 'AE', sau: 'SA', egy: 'EG', arg: 'AR', col: 'CO', chl: 'CL', per: 'PE', rus: 'RU', ukr: 'UA', kor: 'KR', chn: 'CN', twn: 'TW', hkg: 'HK', tha: 'TH', vnm: 'VN', prt: 'PT', grc: 'GR', dnk: 'DK', nor: 'NO', fin: 'FI', isr: 'IL', ken: 'KE', npl: 'NP', lka: 'LK' };
function countryName(a3: string): string {
  try { return A3[a3] ? new Intl.DisplayNames(undefined, { type: 'region' }).of(A3[a3]) ?? a3.toUpperCase() : a3.toUpperCase(); } catch { return a3.toUpperCase(); }
}

function Performance({ g }: { g: GStatus }) {
  const { Button, Card, CardContent, CardHeader, CardTitle, ErrorState, Notice, Select, Skeleton, StatCard } = ui;
  const [days, setDays] = useState(28);
  const [country, setCountry] = useState('');
  const [device, setDevice] = useState('');
  const [countries, setCountries] = useState<string[]>([]);
  const rep = hooks.useFetch<Report>(g.connected && g.property ? 'analytics/report' : null, { days, country, device });
  useEffect(() => { if (rep.data?.countries?.length) setCountries(rep.data.countries.map((c) => c.keys[0])); }, [rep.data]);
  if (!g.connected || !g.property) return <Notice tone="info">{__('Connect your Google account and select a Search Console property in the Google Integrations tab to see real search data.', 'rankcraft-seo')}</Notice>;
  if (rep.error) return <ErrorState error={rep.error} onRetry={rep.reload} />;
  if (!rep.data) return <Skeleton className="h-96" />;
  const r = rep.data;
  const exportCsv = () => {
    const lines = [['date', 'clicks', 'impressions', 'ctr', 'position'], ...r.daily.map((d) => [d.date, d.clicks, d.impressions, d.ctr.toFixed(4), d.position.toFixed(2)])];
    downloadText(`search-console-${r.range.start}-${r.range.end}.csv`, lines.map((l) => l.join(',')).join('\n'));
  };
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-gray-600">{r.property} · {r.range.start} → {r.range.end} <span className="text-gray-400">({__('Search Console data is ~3 days behind', 'rankcraft-seo')})</span></p>
        <div className="flex flex-wrap gap-2">
          <Select className="w-auto" value={days} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setDays(Number(e.target.value))} aria-label={__('Date range', 'rankcraft-seo')}>
            {(registry.page('analytics.tracking') ? [7, 28, 90, 180, 365, 480] : [7, 28, 90]).map((d) => <option key={d} value={d}>{sprintf(/* translators: %d: days */ __('Last %d days', 'rankcraft-seo'), d)}</option>)}
          </Select>
          <Select className="w-auto" value={country} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setCountry(e.target.value)} aria-label={__('Country', 'rankcraft-seo')}>
            <option value="">{__('All countries', 'rankcraft-seo')}</option>
            {countries.map((c) => <option key={c} value={c}>{countryName(c)}</option>)}
          </Select>
          <Select className="w-auto" value={device} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setDevice(e.target.value)} aria-label={__('Device', 'rankcraft-seo')}>
            <option value="">{__('All devices', 'rankcraft-seo')}</option>
            <option value="desktop">{__('Desktop', 'rankcraft-seo')}</option>
            <option value="mobile">{__('Mobile', 'rankcraft-seo')}</option>
            <option value="tablet">{__('Tablet', 'rankcraft-seo')}</option>
          </Select>
          <Button variant="outline" onClick={exportCsv}><Download />{__('CSV', 'rankcraft-seo')}</Button>
        </div>
      </div>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label={__('Impressions', 'rankcraft-seo')} value={r.totals.impressions.toLocaleString()} icon={<Search />} hint={<Delta cur={r.totals.impressions} prev={r.previous.impressions} />} />
        <StatCard label={__('Clicks', 'rankcraft-seo')} value={r.totals.clicks.toLocaleString()} icon={<MousePointerClick />} tone="green" hint={<Delta cur={r.totals.clicks} prev={r.previous.clicks} />} />
        <StatCard label="CTR" value={`${(r.totals.ctr * 100).toFixed(2)}%`} icon={<TrendingUp />} tone="sky" hint={<Delta cur={r.totals.ctr} prev={r.previous.ctr} pct />} />
        <StatCard label={__('Average position', 'rankcraft-seo')} value={r.totals.position.toFixed(1)} icon={<BarChart3 />} tone="amber" hint={<Delta cur={r.totals.position} prev={r.previous.position} invert />} />
      </div>
      <Card>
        <CardHeader><CardTitle>{__('Search performance', 'rankcraft-seo')}</CardTitle></CardHeader>
        <CardContent className="h-72">
          <ResponsiveContainer width="100%" height="100%">
            <LineChart data={r.daily} margin={{ left: -10, right: 10 }}>
              <CartesianGrid stroke="#F5F5F5" vertical={false} />
              <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} minTickGap={24} />
              <YAxis yAxisId="c" tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} />
              <YAxis yAxisId="i" orientation="right" tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} />
              <Tooltip contentStyle={{ borderRadius: 8, fontSize: 12 }} />
              <Legend wrapperStyle={{ fontSize: 12 }} />
              <Line yAxisId="c" type="monotone" dataKey="clicks" name={__('Clicks', 'rankcraft-seo')} stroke="#111111" strokeWidth={2} dot={false} />
              <Line yAxisId="i" type="monotone" dataKey="impressions" name={__('Impressions', 'rankcraft-seo')} stroke="#A3A3A3" strokeWidth={2} dot={false} />
            </LineChart>
          </ResponsiveContainer>
        </CardContent>
      </Card>
      <div className="grid gap-4 lg:grid-cols-2">
        <RowsTable title={__('Top queries', 'rankcraft-seo')} rows={r.queries} label={__('Query', 'rankcraft-seo')} />
        <RowsTable title={__('Top pages', 'rankcraft-seo')} rows={r.pages} label={__('Page', 'rankcraft-seo')} />
        {!!r.devices?.length && <RowsTable title={__('Devices', 'rankcraft-seo')} rows={r.devices.map((d) => ({ ...d, keys: [d.keys[0].charAt(0) + d.keys[0].slice(1).toLowerCase()] }))} label={__('Device', 'rankcraft-seo')} />}
        {!!r.countries?.length && <RowsTable title={__('Countries', 'rankcraft-seo')} rows={r.countries.slice(0, 10).map((c) => ({ ...c, keys: [countryName(c.keys[0])] }))} label={__('Country', 'rankcraft-seo')} />}
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Google connection (shared by Search Console and Google Analytics)   */
/* ------------------------------------------------------------------ */

const NOT_CONFIGURED = __('Google OAuth is not configured on the RankCraft server yet. Please try again later or contact RankCraft support.', 'rankcraft-seo');

const FLASH: Record<string, { tone: 'success' | 'error' | 'warning'; text: string }> = {
  connected: { tone: 'success', text: __('Your Google account is connected.', 'rankcraft-seo') },
  denied: { tone: 'error', text: __('Google access was not granted. Click “Connect Google account” to try again.', 'rankcraft-seo') },
  scope: { tone: 'error', text: __('No Search Console or Google Analytics permission was granted. Connect again and allow at least one of them.', 'rankcraft-seo') },
  state: { tone: 'error', text: __('The Google sign-in expired, was opened in another browser or was started by another user. Try again.', 'rankcraft-seo') },
  config: { tone: 'error', text: NOT_CONFIGURED },
  unavailable: { tone: 'warning', text: __('The Google connection service or Google is temporarily unavailable. Try again in a few minutes.', 'rankcraft-seo') },
  client: { tone: 'error', text: __('Google rejected the OAuth client in this server’s configuration. Check the Client ID and Client Secret.', 'rankcraft-seo') },
  redirect: { tone: 'error', text: __('Google did not accept the redirect URI of this server’s own OAuth client.', 'rankcraft-seo') },
  token: { tone: 'error', text: __('The Google sign-in could not be completed. Try again.', 'rankcraft-seo') },
  code: { tone: 'error', text: __('Google’s authorization code had expired or was already used. Click “Connect Google account” again.', 'rankcraft-seo') },
  service: { tone: 'error', text: __('The RankCraft Google connection is temporarily misconfigured, so Google refused the sign-in. RankCraft has to fix this; please try again later or contact RankCraft support.', 'rankcraft-seo') },
};

const OWN_CONFIG: Record<string, string> = {
  missing: __('both a Client ID and a Client Secret are needed', 'rankcraft-seo'),
  invalid_client_id: __('the Client ID does not have the expected format', 'rankcraft-seo'),
  invalid_client_secret: __('the Client Secret does not have the expected format', 'rankcraft-seo'),
  invalid_redirect_uri: __('the redirect URI is not valid for this site', 'rankcraft-seo'),
  unreadable_file: __('the configuration file could not be read', 'rankcraft-seo'),
};

function useConnect(tab: 'console' | 'ga') {
  const [busy, setBusy] = useState(false);
  const connect = async () => {
    setBusy(true);
    try {
      const r = await api.post<{ url: string }>('google/connect', { tab });
      window.location.href = r.url;
    } catch (e) {
      toast.error(errMsg(e));
      setBusy(false);
    }
  };
  return { connect, busy };
}

function Row({ label, children }: { label: React.ReactNode; children: React.ReactNode }) {
  return <div className="flex items-center justify-between gap-3 text-[13px]"><span className="text-neutral-500">{label}</span><span className="min-w-0 truncate text-right font-medium text-neutral-900">{children}</span></div>;
}

/** Messages after a sign-in, configuration problems and connection errors, each with its recovery action. */
function ConnectionNotices({ g, tab }: { g: GStatus; tab: 'console' | 'ga' }) {
  const { Notice } = ui;
  const { params } = hooks.useApp();
  const { connect } = useConnect(tab);
  const flash = FLASH[params.get('gsc') ?? HUB_RETURN[params.get('npc_google') ?? ''] ?? ''];
  const again = <button type="button" className="font-medium underline underline-offset-2" onClick={connect}>{__('Reconnect', 'rankcraft-seo')}</button>;
  return (
    <>
      {flash && !(flash === FLASH.connected && !g.connected) && <Notice tone={flash.tone}>{flash.text}</Notice>}
      {g.mode === 'hub' && g.hub && !g.hub.linked && <Notice tone="info">{__('This website is paired with a NextPress Hub but not linked to a NextPress customer account yet. Add it to your account in the NextPress Hub to connect Google.', 'rankcraft-seo')}</Notice>}
      {g.mode === 'hub' && g.hub?.stale && <Notice tone="warning">{__('The NextPress Hub could not be reached; showing the last known connection.', 'rankcraft-seo')} {g.service_problem}</Notice>}
      {g.mode !== 'hub' && (!g.configured || (!g.connected && g.service_problem)) && (
        <Notice tone="error">
          <p className="font-medium">{NOT_CONFIGURED}</p>
          {g.service_problem && <p className="mt-0.5 text-neutral-600">{g.service_problem}</p>}
          {!g.configured && <p className="mt-0.5 text-neutral-600">{__('The address of the RankCraft Google connection service on this site is not valid (it must use https).', 'rankcraft-seo')}</p>}
        </Notice>
      )}
      {g.config_problem && <Notice tone="info">{sprintf(/* translators: %s: reason */ __('This server has its own Google OAuth configuration, but it is ignored because %s. The RankCraft connection is used instead.', 'rankcraft-seo'), OWN_CONFIG[g.config_problem] ?? g.config_problem)}</Notice>}
      {g.state === 'revoked' && <Notice tone="warning">{__('Google access for this website was revoked or has expired (for example after removing access in the Google account or a password change).', 'rankcraft-seo')} {again}</Notice>}
      {g.connected && g.error?.code === 'unavailable' && <Notice tone="warning">{__('Google could not be reached on the last attempt. Your connection is kept and will be retried automatically.', 'rankcraft-seo')} <span className="text-neutral-500">({fmtDate(g.error.at)})</span></Notice>}
      {g.connected && g.client_changed && <Notice tone="warning">{__('The Google OAuth client in this server’s configuration changed since the account was connected.', 'rankcraft-seo')} {again}</Notice>}
      {g.connected && g.missing.length > 0 && !g.client_changed && (
        <Notice tone="warning">
          {g.missing.includes('https://www.googleapis.com/auth/analytics.readonly') && g.missing.includes('https://www.googleapis.com/auth/webmasters.readonly')
            ? __('Search Console and Google Analytics access are not granted yet.', 'rankcraft-seo')
            : g.missing.includes('https://www.googleapis.com/auth/analytics.readonly')
              ? __('Google Analytics access is not granted yet.', 'rankcraft-seo')
              : g.missing.includes('https://www.googleapis.com/auth/webmasters')
                ? __('Sitemap submission needs permission to manage Search Console.', 'rankcraft-seo')
                : __('Search Console access is not granted yet.', 'rankcraft-seo')}{' '}
          {again}
        </Notice>
      )}
    </>
  );
}

/** Google account card: status, connect, connected account, switch account, disconnect. */
function GoogleAccount({ g, setG, tab }: { g: GStatus; setG: (s: GStatus) => void; tab: 'console' | 'ga' }) {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, NpConfirmationDialog, StatusBadge } = ui;
  const { connect, busy } = useConnect(tab);
  const [ask, setAsk] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const refresh = async () => {
    setRefreshing(true);
    try { setG(await api.post<GStatus>('google/refresh')); toast.success(__('Google connection refreshed.', 'rankcraft-seo')); } catch (e) { toast.error(errMsg(e)); try { setG(await api.get<GStatus>('google/status')); } catch { /* keep */ } } finally { setRefreshing(false); }
  };
  const badge = g.connected ? (g.client_changed || g.missing.length ? ['warning', __('Needs attention', 'rankcraft-seo')] : ['connected', __('Connected', 'rankcraft-seo')]) : g.state === 'revoked' ? ['error', __('Reconnect needed', 'rankcraft-seo')] : ['none', __('Not connected', 'rankcraft-seo')];
  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle>{__('Google account', 'rankcraft-seo')}</CardTitle>
          <StatusBadge status={badge[0]}>{badge[1]}</StatusBadge>
        </div>
        <CardDescription>
          {g.mode === 'hub'
            ? __('Shared NextPress connection: your NextPress Hub, the Connector and RankCraft SEO use the same Google account, so you sign in once. Sign-in happens on your NextPress Hub.', 'rankcraft-seo')
            : g.mode === 'direct'
            ? __('Uses the Google OAuth client from this server’s configuration.', 'rankcraft-seo')
            : g.connected
              ? __('One connection for Search Console and Google Analytics on this website.', 'rankcraft-seo')
              : __('Sign in with the Google account that can see this website in Search Console and Google Analytics. No Google Cloud setup is needed.', 'rankcraft-seo')}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {g.account && g.state !== 'disconnected' && (
          <div className="space-y-2">
            <Row label={__('Account', 'rankcraft-seo')}>{g.account.email || __('Google account', 'rankcraft-seo')}</Row>
            <Row label={__('Connected', 'rankcraft-seo')}>{g.account.connected_by ? sprintf(/* translators: 1: user, 2: date */ __('%1$s · %2$s', 'rankcraft-seo'), g.account.connected_by, fmtDate(g.account.connected_at)) : g.account.connected_at ? fmtDate(g.account.connected_at) : '—'}</Row>
            {g.connected && <Row label={__('Access', 'rankcraft-seo')}>{[g.granted.some((x) => x.includes('/webmasters')) && __('Search Console', 'rankcraft-seo'), g.ga4.granted && __('Google Analytics', 'rankcraft-seo')].filter(Boolean).join(' · ') || '—'}</Row>}
          </div>
        )}
        {!g.connected ? (
          <>
            {g.state !== 'revoked' && <p className="text-[13px] leading-5 text-neutral-600">{__('You will be sent to Google to sign in and choose what RankCraft SEO may read. Access is read-only; tokens are encrypted on the server and never shown in the browser.', 'rankcraft-seo')}</p>}
            {g.mode === 'hub' && !g.configured && <p className="text-[13px] text-neutral-600">{__('Google sign-in has not been set up on your NextPress Hub yet. Ask the Hub administrator to add the Google OAuth client.', 'rankcraft-seo')}</p>}
            <Button disabled={!g.configured || (g.mode === 'hub' && !!g.hub && !g.hub.can_connect)} loading={busy} onClick={connect}><Link2 />{g.state === 'revoked' ? __('Reconnect Google account', 'rankcraft-seo') : __('Connect Google account', 'rankcraft-seo')}</Button>
            {g.state === 'revoked' && g.mode !== 'hub' && <button type="button" className="block text-xs text-neutral-500 underline underline-offset-2" onClick={() => api.post<GStatus>('google/disconnect').then(setG).catch((e) => toast.error(errMsg(e)))}>{__('Forget this account', 'rankcraft-seo')}</button>}
          </>
        ) : (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" loading={refreshing} onClick={refresh}><RefreshCw />{__('Refresh connection', 'rankcraft-seo')}</Button>
            <Button variant="outline" disabled={!g.configured} loading={busy} onClick={connect}><Link2 />{__('Switch account', 'rankcraft-seo')}</Button>
            <Button variant="destructive" onClick={() => setAsk(true)}><Unplug />{g.mode === 'hub' ? __('Disconnect this website', 'rankcraft-seo') : __('Disconnect Google account', 'rankcraft-seo')}</Button>
          </div>
        )}
        {g.mode === 'hub' && g.hub?.url && <a className="block text-xs text-neutral-500 underline underline-offset-2" href={g.hub.url} target="_blank" rel="noreferrer">{__('Manage the Google connection in your NextPress Hub', 'rankcraft-seo')}</a>}
      </CardContent>
      <NpConfirmationDialog
        open={ask}
        onOpenChange={setAsk}
        destructive
        title={g.mode === 'hub' ? __('Disconnect this website?', 'rankcraft-seo') : __('Disconnect Google account?', 'rankcraft-seo')}
        description={g.mode === 'hub'
          ? __('This website’s Search Console and Google Analytics properties are removed in your NextPress Hub; the Hub, the Connector and RankCraft SEO all show it as disconnected. Your other websites keep their connection. If this was your last website, the Google connection itself ends.', 'rankcraft-seo')
          : __('RankCraft SEO stops reading Search Console and Google Analytics data for this website and forgets the selected properties. Other websites are not affected.', 'rankcraft-seo')}
        confirmLabel={__('Disconnect', 'rankcraft-seo')}
        onConfirm={async () => { try { setG(await api.post<GStatus>('google/disconnect')); toast.success(__('Google account disconnected.', 'rankcraft-seo')); } catch (e) { toast.error(errMsg(e)); } setAsk(false); }}
      />
    </Card>
  );
}

/** Only on the RankCraft server itself. */
function BrokerPanel({ b }: { b: NonNullable<GStatus['broker']> }) {
  const { Card, CardContent, CardDescription, CardHeader, CardTitle, StatusBadge } = ui;
  const src = ({ environment: __('Environment variables', 'rankcraft-seo'), constant: __('wp-config.php constants', 'rankcraft-seo'), file: __('Configuration file', 'rankcraft-seo'), hub: __('NextPress Hub Google client', 'rankcraft-seo'), legacy: __('Database (earlier version)', 'rankcraft-seo'), none: '—' } as Record<string, string>)[b.source] ?? b.source;
  return (
    <Card className="lg:col-span-2">
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2"><CardTitle>{__('RankCraft Google OAuth service', 'rankcraft-seo')}</CardTitle><StatusBadge status={b.configured ? 'active' : 'error'}>{b.configured ? __('Running', 'rankcraft-seo') : __('Not configured', 'rankcraft-seo')}</StatusBadge></div>
        <CardDescription>{__('This server signs customer websites in to Google with the platform’s single OAuth client. Credentials are read from the server configuration and never shown here.', 'rankcraft-seo')}</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-x-10 gap-y-2 sm:grid-cols-3">
        <Row label={__('OAuth client', 'rankcraft-seo')}>{src}</Row>
        <Row label={__('Registered websites', 'rankcraft-seo')}>{b.sites}</Row>
        <Row label={__('Connected websites', 'rankcraft-seo')}>{b.connected}</Row>
      </CardContent>
    </Card>
  );
}

type Prop = { url: string; permission: string; matches: boolean };

function ConsoleProperty({ g, setG }: { g: GStatus; setG: (s: GStatus) => void }) {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Notice, Select } = ui;
  const ok = g.connected && !g.client_changed && g.granted.some((x) => x.includes('/webmasters'));
  const props = hooks.useFetch<Prop[]>(ok ? 'google/properties' : null);
  const [busy, setBusy] = useState('');
  const run = async (k: string, fn: () => Promise<void>) => { setBusy(k); try { await fn(); } catch (e) { toast.error(errMsg(e)); } finally { setBusy(''); } };
  return (
    <Card>
      <CardHeader><CardTitle>{__('Search Console property', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Choose the property of this website. Data is read-only and cached.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        {!g.connected ? <p className="text-[13px] text-neutral-500">{__('Connect a Google account first.', 'rankcraft-seo')}</p> : !ok ? <p className="text-[13px] text-neutral-500">{__('Search Console access is not granted. Reconnect and allow Search Console.', 'rankcraft-seo')}</p> : (
          <>
            {props.error ? <Notice tone="error">{errMsg(props.error)}</Notice> : null}
            {props.data && props.data.length === 0 && (
              <Notice tone="info">{__('The connected Google account has no verified Search Console property. Add and verify this website in Google Search Console, then reload this page — or switch to the account that owns it.', 'rankcraft-seo')}</Notice>
            )}
            <Field label={__('Property', 'rankcraft-seo')} htmlFor="g-prop">
              <Select id="g-prop" value={g.property} disabled={!props.data || busy === 'prop'} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => run('prop', async () => { setG(await api.post<GStatus>('google/property', { property: e.target.value })); toast.success(__('Property saved.', 'rankcraft-seo')); })}>
                <option value="">{props.data ? __('Select a property…', 'rankcraft-seo') : props.error ? __('Unavailable', 'rankcraft-seo') : __('Loading…', 'rankcraft-seo')}</option>
                {g.property && !props.data?.some((p) => p.url === g.property) && <option value={g.property}>{g.property}</option>}
                {props.data?.map((p) => <option key={p.url} value={p.url}>{p.url}{p.matches ? ` (${__('this site', 'rankcraft-seo')})` : ''}</option>)}
              </Select>
            </Field>
            <Row label={__('Last synchronization', 'rankcraft-seo')}>{g.last_sync > 0 && g.property ? fmtDate(g.last_sync) : __('Not yet', 'rankcraft-seo')}</Row>
            {g.sync_error && <Notice tone="warning">{sprintf(/* translators: %s: error */ __('The last automatic synchronization failed: %s', 'rankcraft-seo'), g.sync_error)}</Notice>}
            <Button variant="outline" disabled={!g.property} loading={busy === 'sync'} onClick={() => run('sync', async () => { await api.post('analytics/refresh'); await api.get('analytics/report', { days: 28 }); setG(await api.get<GStatus>('google/status')); toast.success(__('Search Console data synchronized.', 'rankcraft-seo')); })}><RefreshCw />{__('Synchronize now', 'rankcraft-seo')}</Button>
          </>
        )}
      </CardContent>
    </Card>
  );
}

interface Sitemap { path: string; last_submitted: string; last_downloaded: string; pending: boolean; index: boolean; errors: number; warnings: number; submitted: number; indexed: number }

function Sitemaps({ g, setG }: { g: GStatus; setG: (s: GStatus) => void }) {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, EmptyState, Notice, SwitchRow, Table } = ui;
  const list = hooks.useFetch<Sitemap[]>(g.connected && g.property ? 'google/sitemaps' : null);
  const [busy, setBusy] = useState('');
  const own = `${window.location.origin}/sitemap_index.xml`;
  const toggle = async (v: boolean) => {
    setBusy('toggle');
    try {
      await api.post('settings', { settings: { analytics: { gsc_sitemap_submit: v } } });
      setG(await api.get<GStatus>('google/status'));
    } catch (e) { toast.error(errMsg(e)); } finally { setBusy(''); }
  };
  const submit = async () => {
    setBusy('submit');
    try { list.setData(await api.post<Sitemap[]>('google/sitemaps', { url: own })); toast.success(__('Sitemap submitted to Google.', 'rankcraft-seo')); } catch (e) { toast.error(errMsg(e)); } finally { setBusy(''); }
  };
  if (!g.connected || !g.property) return null;
  return (
    <Card className="lg:col-span-2">
      <CardHeader><CardTitle>{__('Sitemaps in Search Console', 'rankcraft-seo')}</CardTitle><CardDescription>{__('What Google knows about this property’s sitemaps.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        {list.error ? <Notice tone="error">{errMsg(list.error)}</Notice> : null}
        {list.data && (list.data.length === 0 ? <EmptyState title={__('No sitemap submitted yet', 'rankcraft-seo')} /> : (
          <div className="overflow-x-auto"><Table>
            <thead><tr><th className="py-2">{__('Sitemap', 'rankcraft-seo')}</th><th className="py-2">{__('Status', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('URLs', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Issues', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Last read by Google', 'rankcraft-seo')}</th></tr></thead>
            <tbody>{list.data.map((m) => <tr key={m.path}><td className="max-w-[320px] truncate py-2" title={m.path}>{m.path}</td><td className="py-2">{m.pending ? __('Pending', 'rankcraft-seo') : __('Processed', 'rankcraft-seo')}</td><td className="py-2 text-right">{m.submitted}</td><td className="py-2 text-right">{m.errors + m.warnings}</td><td className="py-2 text-right">{m.last_downloaded ? fmtDate(m.last_downloaded) : '—'}</td></tr>)}</tbody>
          </Table></div>
        ))}
        {g.mode === 'hub' ? <p className="text-[13px] text-neutral-500">{__('The shared NextPress connection is read-only: sitemaps are listed here and submitted in Google Search Console.', 'rankcraft-seo')}</p> : <>
        <div className="divide-y divide-neutral-100 border-t border-neutral-100">
          <SwitchRow id="gsc-sm" label={__('Allow sitemap submission', 'rankcraft-seo')} description={__('Asks Google for permission to manage Search Console (needed to submit sitemaps). Off keeps the connection read-only.', 'rankcraft-seo')} checked={g.sitemap_submit.enabled} disabled={busy === 'toggle'} onChange={toggle} />
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="outline" disabled={!g.sitemap_submit.granted} loading={busy === 'submit'} onClick={submit}>{sprintf(/* translators: %s: sitemap URL */ __('Submit %s', 'rankcraft-seo'), '/sitemap_index.xml')}</Button>
          <Button variant="ghost" onClick={() => api.get<Sitemap[]>('google/sitemaps', { fresh: true }).then(list.setData).catch((e) => toast.error(errMsg(e)))}>{__('Refresh', 'rankcraft-seo')}</Button>
          {g.sitemap_submit.enabled && !g.sitemap_submit.granted && <span className="text-xs text-neutral-500">{__('Reconnect your Google account to grant the permission.', 'rankcraft-seo')}</span>}
        </div>
        </>}
      </CardContent>
    </Card>
  );
}

function Console({ g, setG }: { g: GStatus; setG: (s: GStatus) => void }) {
  return (
    <div className="space-y-4">
      <ConnectionNotices g={g} tab="console" />
      <div className="grid gap-4 lg:grid-cols-2">
        {g.broker && <BrokerPanel b={g.broker} />}
        <GoogleAccount g={g} setG={setG} tab="console" />
        <ConsoleProperty g={g} setG={setG} />
        <GaProperty g={g} setG={setG} />
        <Sitemaps g={g} setG={setG} />
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Google Analytics 4                                                  */
/* ------------------------------------------------------------------ */

interface GaAccount { id: string; name: string; properties: { id: string; name: string }[] }
interface GaStream { id: string; name: string; measurement_id: string; url: string }
type GaMetrics = Record<'activeUsers' | 'newUsers' | 'sessions' | 'screenPageViews' | 'engagedSessions' | 'engagementRate' | 'averageSessionDuration', number>;
interface GaReport { property: string; range: { start: string; end: string; days: number }; totals: GaMetrics; previous: GaMetrics; daily: { date: string; users: number; sessions: number; views: number }[]; dimension: string; rows: (GaMetrics & { key: string })[]; page: number; per_page: number; total: number }

const GA_DIMENSIONS: Record<string, string> = {
  pagePath: __('Page path', 'rankcraft-seo'),
  pageTitle: __('Page title', 'rankcraft-seo'),
  landingPage: __('Landing page', 'rankcraft-seo'),
  sessionDefaultChannelGroup: __('Channel', 'rankcraft-seo'),
  sessionSource: __('Source', 'rankcraft-seo'),
  country: __('Country', 'rankcraft-seo'),
  deviceCategory: __('Device', 'rankcraft-seo'),
};

function GaProperty({ g, setG }: { g: GStatus; setG: (s: GStatus) => void }) {
  const { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Checkbox, Field, Notice, Select } = ui;
  const ok = g.connected && g.ga4.granted && !g.client_changed;
  const accounts = hooks.useFetch<GaAccount[]>(ok ? 'google/ga4/accounts' : null);
  const [acc, setAcc] = useState('');
  const [prop, setProp] = useState(g.ga4.property);
  const [stream, setStream] = useState(g.ga4.stream);
  const [useTag, setUseTag] = useState(false);
  const [streams, setStreams] = useState<GaStream[] | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (accounts.data && !acc) setAcc(accounts.data.find((a) => a.properties.some((p) => p.id === g.ga4.property))?.id ?? accounts.data[0]?.id ?? '');
  }, [accounts.data]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    setStreams(null);
    if (ok && /^properties\/\d+$/.test(prop)) api.get<GaStream[]>('google/ga4/streams', { property: prop }).then(setStreams).catch((e) => { setStreams([]); toast.error(errMsg(e)); });
  }, [prop, ok]);
  const props = accounts.data?.find((a) => a.id === acc)?.properties ?? [];
  const chosen = streams?.find((s) => s.id === stream);
  const save = async () => {
    setBusy(true);
    try { setG(await api.post<GStatus>('google/ga4/property', { property: prop, stream, use_tag: useTag })); toast.success(__('Google Analytics property saved.', 'rankcraft-seo')); } catch (e) { toast.error(errMsg(e)); } finally { setBusy(false); }
  };
  return (
    <Card>
      <CardHeader><CardTitle>{__('Google Analytics 4 property', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Choose the account, property and web data stream of this website.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="space-y-4">
        {!g.connected ? <p className="text-[13px] text-neutral-500">{__('Connect a Google account first.', 'rankcraft-seo')}</p> : !g.ga4.granted ? <p className="text-[13px] text-neutral-500">{__('Google Analytics access is not granted. Reconnect and allow Google Analytics.', 'rankcraft-seo')}</p> : (
          <>
            {accounts.error ? <Notice tone="error">{errMsg(accounts.error)}</Notice> : null}
            {accounts.data && accounts.data.length === 0 && <Notice tone="info">{__('The connected Google account has no Google Analytics 4 property. Create one in Google Analytics, or switch to the account that has access.', 'rankcraft-seo')}</Notice>}
            <Field label={__('Account', 'rankcraft-seo')} htmlFor="ga-acc">
              <Select id="ga-acc" value={acc} disabled={!accounts.data?.length} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => { setAcc(e.target.value); setProp(''); setStream(''); }}>
                {!accounts.data && <option value="">{__('Loading…', 'rankcraft-seo')}</option>}
                {accounts.data?.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
              </Select>
            </Field>
            <Field label={__('Property', 'rankcraft-seo')} htmlFor="ga-prop">
              <Select id="ga-prop" value={prop} disabled={!props.length} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => { setProp(e.target.value); setStream(''); }}>
                <option value="">{__('Select a property…', 'rankcraft-seo')}</option>
                {props.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.id.replace('properties/', '')})</option>)}
              </Select>
            </Field>
            <Field label={__('Web data stream', 'rankcraft-seo')} htmlFor="ga-stream" help={__('Optional. Its Measurement ID can be used for the GA4 tag below.', 'rankcraft-seo')}>
              <Select id="ga-stream" value={stream} disabled={!streams?.length} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setStream(e.target.value)}>
                <option value="">{prop && !streams ? __('Loading…', 'rankcraft-seo') : __('No stream', 'rankcraft-seo')}</option>
                {streams?.map((s) => <option key={s.id} value={s.id}>{s.name} · {s.measurement_id}</option>)}
              </Select>
            </Field>
            {chosen?.measurement_id && <label className="flex items-center gap-2 text-[13px] text-neutral-700"><Checkbox checked={useTag} onCheckedChange={(v: boolean) => setUseTag(v === true)} />{sprintf(/* translators: %s: measurement id */ __('Use %s for the GA4 tag on this site', 'rankcraft-seo'), chosen.measurement_id)}</label>}
            <div className="flex flex-wrap items-center gap-2">
              <Button disabled={!prop || (prop === g.ga4.property && stream === g.ga4.stream && !useTag)} loading={busy} onClick={save}>{__('Save property', 'rankcraft-seo')}</Button>
              {g.ga4.property && g.mode !== 'hub' && <Button variant="ghost" onClick={() => api.post<GStatus>('google/ga4/property', { property: '' }).then((s) => { setG(s); setProp(''); setStream(''); })}>{__('Clear', 'rankcraft-seo')}</Button>}
            </div>
            {g.ga4.property && <Row label={__('Selected', 'rankcraft-seo')}>{g.ga4.property_name || g.ga4.property}{g.ga4.stream_name ? ` · ${g.ga4.stream_name}` : ''}</Row>}
            {g.ga4.property && <Row label={__('Last synchronization', 'rankcraft-seo')}>{g.ga4.last_sync ? fmtDate(g.ga4.last_sync) : __('Not yet', 'rankcraft-seo')}</Row>}
            {g.ga4.sync_error && <Notice tone="warning">{sprintf(/* translators: %s: error */ __('The last automatic Google Analytics synchronization failed: %s', 'rankcraft-seo'), g.ga4.sync_error)}</Notice>}
          </>
        )}
      </CardContent>
    </Card>
  );
}

function GaReportView({ g }: { g: GStatus }) {
  const { Card, CardContent, CardHeader, CardTitle, ErrorState, NpPagination, Select, Skeleton, StatCard, Table } = ui;
  const [days, setDays] = useState(28);
  const [dim, setDim] = useState('pagePath');
  const [page, setPage] = useState(1);
  const rep = hooks.useFetch<GaReport>(g.connected && g.ga4.granted && g.ga4.property ? 'analytics/ga4/report' : null, { days, dimension: dim, page, per_page: 25 });
  if (!g.connected || !g.ga4.granted || !g.ga4.property) return null;
  const n = (v: number) => Math.round(v).toLocaleString();
  const dur = (s: number) => `${Math.floor(s / 60)}m ${Math.round(s % 60)}s`;
  return (
    <div className="space-y-4 lg:col-span-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-neutral-600">{g.ga4.property_name || g.ga4.property}{rep.data ? ` · ${rep.data.range.start} → ${rep.data.range.end}` : ''}</p>
        <Select className="w-auto" value={days} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => { setDays(Number(e.target.value)); setPage(1); }} aria-label={__('Date range', 'rankcraft-seo')}>
          {[7, 28, 90, 365].map((d) => <option key={d} value={d}>{sprintf(/* translators: %d: days */ __('Last %d days', 'rankcraft-seo'), d)}</option>)}
        </Select>
      </div>
      {rep.error ? <ErrorState error={rep.error} onRetry={rep.reload} /> : !rep.data ? <Skeleton className="h-96" /> : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label={__('Active users', 'rankcraft-seo')} value={n(rep.data.totals.activeUsers)} icon={<Users />} hint={<Delta cur={rep.data.totals.activeUsers} prev={rep.data.previous.activeUsers} />} />
            <StatCard label={__('Sessions', 'rankcraft-seo')} value={n(rep.data.totals.sessions)} icon={<MousePointerClick />} hint={<Delta cur={rep.data.totals.sessions} prev={rep.data.previous.sessions} />} />
            <StatCard label={__('Views', 'rankcraft-seo')} value={n(rep.data.totals.screenPageViews)} icon={<Eye />} hint={<Delta cur={rep.data.totals.screenPageViews} prev={rep.data.previous.screenPageViews} />} />
            <StatCard label={__('Engagement rate', 'rankcraft-seo')} value={`${(rep.data.totals.engagementRate * 100).toFixed(1)}%`} icon={<TrendingUp />} hint={sprintf(/* translators: %s: duration */ __('Avg. session %s', 'rankcraft-seo'), dur(rep.data.totals.averageSessionDuration))} />
          </div>
          <Card>
            <CardHeader><CardTitle>{__('Users, sessions and views', 'rankcraft-seo')}</CardTitle></CardHeader>
            <CardContent className="h-72">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={rep.data.daily} margin={{ left: -10, right: 10 }}>
                  <CartesianGrid stroke="#F5F5F5" vertical={false} />
                  <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} minTickGap={24} />
                  <YAxis tick={{ fontSize: 11, fill: '#737373' }} tickLine={false} axisLine={false} />
                  <Tooltip contentStyle={{ borderRadius: 8, fontSize: 12 }} />
                  <Legend wrapperStyle={{ fontSize: 12 }} />
                  <Line type="monotone" dataKey="views" name={__('Views', 'rankcraft-seo')} stroke="#111111" strokeWidth={2} dot={false} />
                  <Line type="monotone" dataKey="sessions" name={__('Sessions', 'rankcraft-seo')} stroke="#737373" strokeWidth={2} dot={false} />
                  <Line type="monotone" dataKey="users" name={__('Users', 'rankcraft-seo')} stroke="#D4D4D4" strokeWidth={2} dot={false} />
                </LineChart>
              </ResponsiveContainer>
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <div className="flex flex-wrap items-center justify-between gap-2">
                <CardTitle>{__('Breakdown', 'rankcraft-seo')}</CardTitle>
                <Select className="w-auto" value={dim} onChange={(e: React.ChangeEvent<HTMLSelectElement>) => { setDim(e.target.value); setPage(1); }} aria-label={__('Dimension', 'rankcraft-seo')}>
                  {Object.entries(GA_DIMENSIONS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </Select>
              </div>
            </CardHeader>
            <CardContent className="space-y-3 overflow-x-auto">
              <Table>
                <thead><tr><th className="py-2">{GA_DIMENSIONS[rep.data.dimension]}</th><th className="py-2 text-right">{__('Views', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Sessions', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Users', 'rankcraft-seo')}</th><th className="py-2 text-right">{__('Engagement', 'rankcraft-seo')}</th></tr></thead>
                <tbody>{rep.data.rows.map((r) => <tr key={r.key}><td className="max-w-[320px] truncate py-2" title={r.key}>{r.key || '(not set)'}</td><td className="py-2 text-right">{n(r.screenPageViews)}</td><td className="py-2 text-right">{n(r.sessions)}</td><td className="py-2 text-right">{n(r.activeUsers)}</td><td className="py-2 text-right">{(r.engagementRate * 100).toFixed(1)}%</td></tr>)}</tbody>
              </Table>
              <NpPagination page={rep.data.page} pages={Math.max(1, Math.ceil(rep.data.total / rep.data.per_page))} total={rep.data.total} onChange={setPage} />
            </CardContent>
          </Card>
        </>
      )}
    </div>
  );
}

function GoogleAnalytics({ g, setG }: { g: GStatus; setG: (s: GStatus) => void }) {
  return (
    <div className="space-y-4">
      <ConnectionNotices g={g} tab="ga" />
      <div className="grid gap-4 lg:grid-cols-2">
        <GoogleAccount g={g} setG={setG} tab="ga" />
        <GaProperty g={g} setG={setG} />
        <GaReportView g={g} />
        <GA4 />
      </div>
    </div>
  );
}

function GA4() {
  const { Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, SaveBar, Skeleton, SwitchRow } = ui;
  const { s, update, save, saving, dirty, reset } = useSectionSettings();
  if (!s) return <Skeleton className="h-40" />;
  const a = s.analytics;
  return (
    <Card className="lg:col-span-2">
      <CardHeader><CardTitle>{__('Google Analytics 4 tag', 'rankcraft-seo')}</CardTitle><CardDescription>{__('Adds the GA4 tag (gtag.js) to your site. Off until you enter a Measurement ID. Mention Google Analytics in your privacy policy, and use the rankcraft_seo_ga4_print filter if a consent plugin should decide.', 'rankcraft-seo')}</CardDescription></CardHeader>
      <CardContent className="divide-y divide-gray-100">
        <div className="pb-3"><Field label={__('Measurement ID', 'rankcraft-seo')} htmlFor="ga4-id" help={__('Format G-XXXXXXXXXX. Empty = no tag.', 'rankcraft-seo')}><Input id="ga4-id" className="max-w-xs" value={a.ga4_id} placeholder="G-XXXXXXXXXX" onChange={(e: React.ChangeEvent<HTMLInputElement>) => update({ analytics: { ga4_id: e.target.value } })} /></Field></div>
        <SwitchRow id="ga4-admins" label={__('Do not track administrators', 'rankcraft-seo')} checked={a.ga4_exclude_admins} onChange={(v: boolean) => update({ analytics: { ga4_exclude_admins: v } })} />
      </CardContent>
      <SaveBar dirty={dirty} saving={saving} onSave={save} onReset={reset} />
    </Card>
  );
}

function TrackingSlot() {
  const { Card, CardContent, CardHeader, CardTitle } = ui;
  const Tracking = registry.page('analytics.tracking');
  if (Tracking) return <Tracking />;
  return (
    <Card>
      <CardHeader><CardTitle>{__('Keyword tracking', 'rankcraft-seo')}</CardTitle></CardHeader>
      <CardContent className="space-y-2">
        <LockedItem label={__('Track positions of chosen keywords', 'rankcraft-seo')} description={__('Position, clicks and impressions per keyword, compared with the previous period.', 'rankcraft-seo')} />
        <LockedItem label={__('Up to 16 months of history', 'rankcraft-seo')} description={__('Free shows the last 90 days.', 'rankcraft-seo')} />
      </CardContent>
    </Card>
  );
}

export default function Analytics() {
  const { ErrorState, PageHeader, Skeleton, Tabs, TabsContent, TabsList, TabsTrigger } = ui;
  const { params, setParam } = hooks.useApp();
  const st = hooks.useFetch<GStatus>('google/status');
  if (st.error) return <ErrorState error={st.error} onRetry={st.reload} />;
  if (!st.data) return <Skeleton className="h-96" />;
  const g = st.data;
  const tab = params.get('tab') ?? (g.connected && g.property ? 'performance' : 'console');
  // RankCraft SEO Pro replaces the live overview with stored history and adds an index-status tab.
  const ProPerformance = registry.page('analytics.performance');
  const IndexStatus = registry.page('analytics.index');
  return (
    <div>
      <PageHeader icon={<BarChart3 />} title={__('Analytics', 'rankcraft-seo')} description={__('Real data from Google Search Console and Google Analytics. Nothing is estimated.', 'rankcraft-seo')} />
      <Tabs value={tab} onValueChange={(v: string) => setParam('tab', v)}>
        <TabsList>
          <TabsTrigger value="performance">{__('Search performance', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="tracking">{__('Keyword tracking', 'rankcraft-seo')}</TabsTrigger>
          {IndexStatus && <TabsTrigger value="index">{__('Index status', 'rankcraft-seo')}</TabsTrigger>}
          <TabsTrigger value="console">{__('Google Integrations', 'rankcraft-seo')}</TabsTrigger>
          <TabsTrigger value="ga">{__('Google Analytics', 'rankcraft-seo')}</TabsTrigger>
        </TabsList>
        <TabsContent value="performance">{ProPerformance && g.connected && g.property ? <ProPerformance /> : <Performance g={g} />}</TabsContent>
        {IndexStatus && <TabsContent value="index"><IndexStatus /></TabsContent>}
        <TabsContent value="tracking"><TrackingSlot /></TabsContent>
        <TabsContent value="console"><Console g={g} setG={st.setData} /></TabsContent>
        <TabsContent value="ga"><GoogleAnalytics g={g} setG={st.setData} /></TabsContent>
      </Tabs>
    </div>
  );
}
