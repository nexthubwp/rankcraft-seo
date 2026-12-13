import React, { useEffect, useState } from 'react';
import { Download, ExternalLink, FileSearch, Link as LinkIcon, Pencil, Printer, Search } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import { useApp } from '../context';
import { useDebounced, useFetch } from '../hooks';
import { api } from '@/lib/api';
import type { Analysis } from '@/lib/types';
import { download, relativeTime } from '@/lib/utils';
import { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Field, Input, LinkButton } from '@/components/ui/primitives';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/radix';
import { CheckList, EmptyState, ErrorState, PageHeader, ScorePill, ScoreRing } from '@/components/common';
import { LockedItem, UpgradeTip } from '@/components/pro';
import { registry } from '@/lib/registry';

interface SearchHit { id: number; title: string; url: string; subtype: string }

function ContentPicker({ onPick }: { onPick: (hit: SearchHit) => void }) {
  const { data } = useApp();
  const [q, setQ] = useState('');
  const dq = useDebounced(q, 300);
  const [hits, setHits] = useState<SearchHit[]>([]);
  useEffect(() => {
    if (dq.trim().length < 2) {
      setHits([]);
      return;
    }
    const ctrl = new AbortController();
    api.get<SearchHit[]>(data.wpRestUrl + 'wp/v2/search', { search: dq, type: 'post', per_page: 8 }, ctrl.signal).then(setHits).catch(() => setHits([]));
    return () => ctrl.abort();
  }, [dq, data.wpRestUrl]);
  return (
    <div className="relative">
      <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
      <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={__('Search posts, pages, products…', 'rankcraft-seo')} className="pl-9" aria-label={__('Find content', 'rankcraft-seo')} />
      {hits.length > 0 && (
        <ul className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg">
          {hits.map((h) => (
            <li key={h.id}>
              <button type="button" className="flex w-full cursor-pointer items-center justify-between gap-2 border-0 bg-white px-3 py-2 text-left text-sm hover:bg-neutral-100" onClick={() => { onPick(h); setQ(''); setHits([]); }}>
                <span className="truncate" dangerouslySetInnerHTML={{ __html: h.title }} />
                <span className="text-xs text-gray-400">{h.subtype}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function exportReport(result: Analysis): void {
  const lines = [
    ['Check', 'Status', 'Details'],
    ...result.checks.map((c) => [c.label, c.status, c.message]),
  ];
  const csv = [`"RankCraft SEO report","${(result.target?.url ?? '').replace(/"/g, '""')}","Score ${result.score}/100"`, ...lines.map((l) => l.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(','))].join('\n');
  download(`seo-report-${Date.now()}.csv`, csv, 'text/csv');
}

export default function Analyzer() {
  const { data, params } = useApp();
  const [url, setUrl] = useState('');
  const [keyword, setKeyword] = useState('');
  const [postId, setPostId] = useState<number>(Number(params.get('post_id') || 0));
  const [result, setResult] = useState<Analysis | null>(null);
  const [running, setRunning] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const recent = useFetch<{ title: string; url: string; id: number; score: number; date: number }[]>('analyze/recent');
  const Advanced = registry.page('analyzer.advanced');

  const run = async (override?: { post_id?: number; url?: string }) => {
    setRunning(true);
    setError(null);
    try {
      const body = override ?? (postId ? { post_id: postId } : { url });
      const res = await api.post<Analysis>('analyze/url', { ...body, keyword });
      setResult(res);
      recent.reload();
    } catch (e) {
      setError(e);
    } finally {
      setRunning(false);
    }
  };

  useEffect(() => {
    if (postId && !result) void run({ post_id: postId });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const groups = result
    ? {
        fail: result.checks.filter((c) => c.status === 'fail'),
        warning: result.checks.filter((c) => c.status === 'warning'),
        pass: result.checks.filter((c) => c.status === 'pass'),
      }
    : null;

  return (
    <div>
      <PageHeader icon={<FileSearch />} title={__('SEO Analyzer', 'rankcraft-seo')} description={__('Score any page on this site out of 100 and get a prioritized list of fixes.', 'rankcraft-seo')} />

      <Card>
        <CardContent className="grid gap-4 pt-5 lg:grid-cols-[1fr_1fr_220px_auto] lg:items-end">
          <Field label={__('Page URL', 'rankcraft-seo')} htmlFor="nx-an-url">
            <div className="relative">
              <LinkIcon className="pointer-events-none absolute left-3 top-2.5 size-4 text-gray-400" />
              <Input id="nx-an-url" type="url" className="pl-9" placeholder={data.homeUrl} value={url} onChange={(e) => { setUrl(e.target.value); setPostId(0); }} onKeyDown={(e) => e.key === 'Enter' && run()} />
            </div>
          </Field>
          <Field label={__('…or pick content', 'rankcraft-seo')}>
            <ContentPicker onPick={(h) => { setUrl(h.url); setPostId(h.id); }} />
          </Field>
          <Field label={__('Focus keyword (optional)', 'rankcraft-seo')} htmlFor="nx-an-kw">
            <Input id="nx-an-kw" value={keyword} placeholder={__('Uses saved keyword', 'rankcraft-seo')} onChange={(e) => setKeyword(e.target.value)} />
          </Field>
          <Button onClick={() => run()} loading={running} disabled={!url && !postId}>
            <FileSearch />
            {__('Run analysis', 'rankcraft-seo')}
          </Button>
        </CardContent>
      </Card>

      {error ? <div className="mt-4"><ErrorState error={error} onRetry={() => run()} /></div> : null}

      {result && groups && (
        <div className="mt-4 grid gap-4 lg:grid-cols-[300px_1fr]">
          <Card>
            <CardContent className="flex flex-col items-center gap-3 pt-6 text-center">
              <ScoreRing score={result.score} size={140} />
              <div>
                <p className="line-clamp-2 font-medium text-gray-900">{result.target?.title}</p>
                <a href={result.target?.url} target="_blank" rel="noopener noreferrer" className="break-all text-xs text-neutral-900 hover:underline">{result.target?.url}</a>
              </div>
              <div className="grid w-full grid-cols-3 gap-2">
                <div className="rounded-lg bg-neutral-50 py-2"><p className="text-lg font-semibold text-neutral-900">{result.summary.passed}</p><p className="text-[11px] text-neutral-900">{__('Passed', 'rankcraft-seo')}</p></div>
                <div className="rounded-lg bg-neutral-50 py-2"><p className="text-lg font-semibold text-neutral-600">{result.summary.warnings}</p><p className="text-[11px] text-neutral-600">{__('Warnings', 'rankcraft-seo')}</p></div>
                <div className="rounded-lg bg-neutral-50 py-2"><p className="text-lg font-semibold text-neutral-900">{result.summary.failed}</p><p className="text-[11px] text-neutral-900">{__('Critical', 'rankcraft-seo')}</p></div>
              </div>
              <dl className="grid w-full grid-cols-2 gap-x-3 gap-y-1 text-left text-xs">
                <dt className="text-gray-500">{__('Words', 'rankcraft-seo')}</dt><dd className="text-right font-medium">{result.stats.words}</dd>
                <dt className="text-gray-500">{__('Reading time', 'rankcraft-seo')}</dt><dd className="text-right font-medium">{sprintf(/* translators: %d: minutes */ __('%d min', 'rankcraft-seo'), result.stats.reading_time)}</dd>
                <dt className="text-gray-500">{__('Flesch score', 'rankcraft-seo')}</dt><dd className="text-right font-medium">{result.stats.flesch}</dd>
                <dt className="text-gray-500">{__('Links (int/ext)', 'rankcraft-seo')}</dt><dd className="text-right font-medium">{result.stats.internal_links}/{result.stats.external_links}</dd>
                <dt className="text-gray-500">{__('Images', 'rankcraft-seo')}</dt><dd className="text-right font-medium">{result.stats.images}</dd>
                <dt className="text-gray-500">{__('Keyword', 'rankcraft-seo')}</dt><dd className="truncate text-right font-medium">{result.target?.keyword || '—'}</dd>
              </dl>
              <div className="flex w-full flex-wrap justify-center gap-2 pt-1">
                <Button size="sm" variant="outline" onClick={() => exportReport(result)}><Download />{__('Export CSV', 'rankcraft-seo')}</Button>
                <Button size="sm" variant="outline" onClick={() => window.print()}><Printer />{__('Print', 'rankcraft-seo')}</Button>
                {result.target?.edit && <LinkButton size="sm" variant="secondary" href={result.target.edit}><Pencil />{__('Edit', 'rankcraft-seo')}</LinkButton>}
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{__('Recommendations', 'rankcraft-seo')}</CardTitle>
              <CardDescription>{__('Fix critical issues first, then warnings.', 'rankcraft-seo')}</CardDescription>
            </CardHeader>
            <CardContent>
              <Tabs defaultValue={groups.fail.length ? 'fail' : groups.warning.length ? 'warning' : 'pass'}>
                <TabsList>
                  <TabsTrigger value="fail">{__('Critical', 'rankcraft-seo')} ({groups.fail.length})</TabsTrigger>
                  <TabsTrigger value="warning">{__('Warnings', 'rankcraft-seo')} ({groups.warning.length})</TabsTrigger>
                  <TabsTrigger value="pass">{__('Passed', 'rankcraft-seo')} ({groups.pass.length})</TabsTrigger>
                </TabsList>
                <TabsContent value="fail"><CheckList checks={groups.fail} /></TabsContent>
                <TabsContent value="warning"><CheckList checks={groups.warning} /></TabsContent>
                <TabsContent value="pass"><CheckList checks={groups.pass} /></TabsContent>
              </Tabs>
            </CardContent>
          </Card>
        </div>
      )}

      {!result && !running && !error && (
        <Card className="mt-4">
          <EmptyState icon={<FileSearch />} title={__('Run your first analysis', 'rankcraft-seo')} description={__('Enter a URL on this site or search for a post. Analysis runs locally on your server; nothing is sent to external services.', 'rankcraft-seo')} />
        </Card>
      )}

      <div className="mt-4 grid gap-4 lg:grid-cols-[1fr_360px]">
        <Card>
          <CardHeader><CardTitle>{__('Recent analyses', 'rankcraft-seo')}</CardTitle></CardHeader>
          <CardContent>
            {recent.data && recent.data.length ? (
              <ul className="divide-y divide-gray-100">
                {recent.data.map((r) => (
                  <li key={r.date + r.url} className="flex items-center justify-between gap-3 py-2">
                    <button type="button" className="min-w-0 cursor-pointer border-0 bg-transparent p-0 text-left" onClick={() => { setUrl(r.url); setPostId(r.id); void run(r.id ? { post_id: r.id } : { url: r.url }); }}>
                      <p className="truncate text-sm font-medium text-gray-900 hover:text-neutral-900">{r.title}</p>
                      <p className="text-xs text-gray-500">{relativeTime(r.date)}</p>
                    </button>
                    <div className="flex items-center gap-2">
                      <ScorePill score={r.score} />
                      <a href={r.url} target="_blank" rel="noopener noreferrer" className="text-gray-400 hover:text-gray-700" aria-label={__('Open page', 'rankcraft-seo')}><ExternalLink className="size-4" /></a>
                    </div>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="py-4 text-sm text-gray-500">{__('No analyses yet.', 'rankcraft-seo')}</p>
            )}
          </CardContent>
        </Card>
        {Advanced ? (
          <Advanced />
        ) : (
          <Card>
            <CardHeader>
              <CardTitle>{__('Advanced analysis', 'rankcraft-seo')}</CardTitle>
              <CardDescription>{__('Deeper checks and site-wide audits.', 'rankcraft-seo')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-2">
              <LockedItem label={__('Site-wide SEO audit', 'rankcraft-seo')} description={__('Crawl every published URL and get a prioritized audit report.', 'rankcraft-seo')} />
              <LockedItem label={__('Multiple focus keywords', 'rankcraft-seo')} description={__('Optimize one page for up to five keywords with separate checks.', 'rankcraft-seo')} />
              <LockedItem label={__('Advanced readability', 'rankcraft-seo')} description={__('Passive voice, transition words, consecutive sentences and more.', 'rankcraft-seo')} />
              <UpgradeTip id="analyzer-reports">{__('Scheduled SEO reports are available in RankCraft SEO Pro.', 'rankcraft-seo')}</UpgradeTip>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}
