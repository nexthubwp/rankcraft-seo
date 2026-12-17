import React, { useState } from 'react';
import { Check, ExternalLink, Lock, Minus, Sparkles, X } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { cn, storageGet, storageSet } from '@/lib/utils';
import { useApp } from '@/admin/context';
import { Button, Card, LinkButton, ProBadge, Table } from './ui/primitives';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from './ui/radix';

/** PixelCraft ProNote: dashed card, title + PRO badge, one line of text, and the membership action. */
export function ProNote({ title, text, className, testId = 'pro-gate' }: { title: string; text: React.ReactNode; className?: string; testId?: string }) {
  const { data, navigate } = useApp();
  return (
    <Card className={cn('flex flex-wrap items-center justify-between gap-4 border-dashed bg-transparent px-5 py-4 shadow-none', className)} data-testid={testId}>
      <div className="min-w-0">
        <p className="flex items-center gap-2 text-sm font-medium">{title}<ProBadge className="text-muted-foreground" /></p>
        <p className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{text}</p>
      </div>
      {data.proInstalled ? (
        <Button variant="outline" size="sm" onClick={() => navigate('hub')}><Lock />{__('Check membership', 'rankcraft-seo')}</Button>
      ) : data.upgradeUrl ? (
        <LinkButton variant="outline" size="sm" href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">{__('Compare plans', 'rankcraft-seo')}</LinkButton>
      ) : null}
    </Card>
  );
}

/**
 * A Pro-only page on a site without Pro access (PixelCraft's CDN page): what the feature does, then a ProNote.
 * It never renders a working-looking (fake) version of the feature.
 */
export function ProLock({ feature, title, description, benefits, icon, children }: { feature: string; title: string; description: string; benefits: string[]; icon?: React.ReactNode; children?: React.ReactNode }) {
  const { data } = useApp();
  const note = data.proInstalled
    ? data.pro?.message || __('RankCraft SEO Pro is installed, but this site is not verified for Pro access.', 'rankcraft-seo')
    : __('Included with RankCraft SEO Pro through an eligible NextPress Hub membership. There is no separate licence key.', 'rankcraft-seo');
  return (
    <div className="max-w-3xl space-y-6" data-testid="pro-lock" data-feature={feature}>
      <Card>
        <div className="flex flex-col items-center px-6 py-12 text-center">
          <span className="text-muted-foreground [&_svg]:size-6 [&_svg]:stroke-[1.5]" aria-hidden>{icon ?? <Lock />}</span>
          <p className="mt-3 text-sm font-medium">{title}</p>
          <p className="mt-1 max-w-sm text-[13px] text-muted-foreground">{description}</p>
          {benefits.length > 0 && (
            <ul className="mt-4 grid max-w-xl gap-1.5 text-left sm:grid-cols-2">
              {benefits.map((b) => <li key={b} className="flex items-start gap-2 text-[13px] text-muted-foreground"><Check className="mt-0.5 size-4 shrink-0 text-foreground" aria-hidden />{b}</li>)}
            </ul>
          )}
        </div>
      </Card>
      <ProNote title={title} text={note} testId="pro-lock-note" />
      {children}
    </div>
  );
}

/** Wraps a Pro-only area: renders it when Pro is active, otherwise PixelCraft's ProNote. Locked controls are never rendered as functional. */
export function ProFeatureGate({ title, description, children }: { title: string; description?: string; children?: React.ReactNode }) {
  const { data } = useApp();
  if (data.pro?.active) return <>{children}</>;
  return <ProNote title={title} text={description ?? (data.proInstalled ? data.pro?.message || __('RankCraft SEO Pro is installed, but this site is not verified for Pro access.', 'rankcraft-seo') : __('Available with RankCraft SEO Pro through an eligible NextPress Hub membership.', 'rankcraft-seo'))} />;
}

/** Modal version of the upgrade experience (used when clicking locked controls). */
export function UpgradeDialog({ open, onOpenChange, title, description }: { open: boolean; onOpenChange: (o: boolean) => void; title: string; description: string }) {
  const { data } = useApp();
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogTitle className="flex items-center gap-2">{title}<ProBadge className="text-muted-foreground" /></DialogTitle>
        <DialogDescription>{description}</DialogDescription>
        <p className="text-[13px] text-muted-foreground">{__('RankCraft SEO Pro is available exclusively through NextPress Hub membership. There is no separate licence key.', 'rankcraft-seo')}</p>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>{__('Not now', 'rankcraft-seo')}</Button>
          {data.upgradeUrl && (
            <LinkButton size="sm" href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">
              {__('Learn about membership', 'rankcraft-seo')}
              <ExternalLink className="!size-3.5" />
            </LinkButton>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** A clearly-locked row/button that opens the upgrade dialog. */
export function LockedItem({ label, description, className }: { label: string; description: string; className?: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} className={cn('flex w-full cursor-pointer items-center justify-between gap-3 rounded-lg border border-dashed border-border bg-transparent px-4 py-3 text-left transition-colors hover:bg-accent', className)}>
        <span className="flex items-center gap-2 text-sm">
          <Lock className="size-4 text-muted-foreground" />
          {label}
        </span>
        <ProBadge className="text-muted-foreground" />
      </button>
      <UpgradeDialog open={open} onOpenChange={setOpen} title={label} description={description} />
    </>
  );
}

/** Small dismissible contextual tip. Respects the "show upgrade prompts" setting. */
export function UpgradeTip({ id, children }: { id: string; children: React.ReactNode }) {
  const { data } = useApp();
  const key = `nxseo_tip_${id}`;
  const [hidden, setHidden] = useState(() => storageGet(key) === '1');
  if (hidden || !data.showUpgrade || data.proInstalled) return null;
  return (
    <div className="flex items-start gap-3 rounded-lg border border-dashed border-border px-5 py-4 text-[13px] text-muted-foreground">
      <Sparkles className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
      <div className="flex-1">{children}</div>
      <button type="button" className="cursor-pointer rounded border-0 bg-transparent p-0.5 text-neutral-400 hover:text-neutral-900" aria-label={__('Dismiss', 'rankcraft-seo')} onClick={() => { storageSet(key, '1'); setHidden(true); }}>
        <X className="size-4" />
      </button>
    </div>
  );
}

/**
 * PixelCraft Membership: "Free and Pro compared". Built from RankCraft SEO's own feature registry
 * (Features::registry(), the same list that decides what is locked), so nothing here is invented.
 */
export function MembershipCompare() {
  const { data } = useApp();
  const rows = Object.entries(data.features);
  const Cell = ({ on }: { on: boolean }) => (on ? <Check className="size-4" aria-label={__('Included', 'rankcraft-seo')} /> : <Minus className="size-4 text-muted-foreground" aria-label={__('Not included', 'rankcraft-seo')} />);
  return (
    <Card data-testid="membership-compare">
      <div className="px-5 pb-2 pt-4"><h2 className="text-[15px] font-semibold tracking-tight">{__('Free and Pro compared', 'rankcraft-seo')}</h2></div>
      <Table>
        <thead><tr><th className="w-1/2">{__('Feature', 'rankcraft-seo')}</th><th>{__('Free', 'rankcraft-seo')}</th><th>{__('Pro', 'rankcraft-seo')}</th></tr></thead>
        <tbody>
          {rows.map(([id, f]) => (
            <tr key={id}>
              <td title={f.description}>{f.label}</td>
              <td><Cell on={f.tier === 'free'} /></td>
              <td><Cell on /></td>
            </tr>
          ))}
        </tbody>
      </Table>
    </Card>
  );
}

/** PixelCraft Membership page without RankCraft SEO Pro installed. */
export function MembershipFree() {
  const { data } = useApp();
  return (
    <div className="max-w-4xl space-y-6" data-testid="membership-free">
      <Card className="flex flex-wrap items-center justify-between gap-4 px-5 py-5">
        <div>
          <h2 className="text-base font-semibold tracking-tight">{__('RankCraft SEO Pro is part of NextPress Hub', 'rankcraft-seo')}</h2>
          <p className="mt-1 max-w-prose text-[13px] text-muted-foreground">{__('There is no separate licence key. An eligible NextPress Hub membership unlocks Pro on your connected websites, and you install it from the Hub.', 'rankcraft-seo')}</p>
        </div>
        {data.upgradeUrl && <LinkButton href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">{__('Open NextPress Hub', 'rankcraft-seo')}</LinkButton>}
      </Card>
      <MembershipCompare />
    </div>
  );
}
