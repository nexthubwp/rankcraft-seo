import React, { useState } from 'react';
import { Check, Crown, ExternalLink, Lock, Sparkles, X } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { cn, storageGet, storageSet } from '@/lib/utils';
import { useApp } from '@/admin/context';
import { Button, Card, LinkButton, ProBadge } from './ui/primitives';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from './ui/radix';

/**
 * The upgrade experience for Pro-only areas. It describes the feature but
 * never renders a working-looking (fake) version of it.
 */
export function ProLock({ feature, title, description, benefits, icon, children }: { feature: string; title: string; description: string; benefits: string[]; icon?: React.ReactNode; children?: React.ReactNode }) {
  const { data } = useApp();
  const pro = data.pro;
  const installed = data.proInstalled;
  return (
    <Card className="overflow-hidden">
      <div className="grid gap-0 lg:grid-cols-[1.2fr_1fr]">
        <div className="p-8">
          <div className="mb-4 flex items-center gap-2">
            <div className="flex size-11 items-center justify-center rounded-xl bg-neutral-900 text-white [&_svg]:size-5">{icon ?? <Crown />}</div>
            <ProBadge />
          </div>
          <h2 className="text-xl font-semibold text-gray-900">{title}</h2>
          <p className="mt-2 max-w-xl text-sm text-gray-600">{description}</p>
          <ul className="mt-5 grid gap-2.5 sm:grid-cols-2">
            {benefits.map((b) => (
              <li key={b} className="flex items-start gap-2 text-sm text-gray-700">
                <Check className="mt-0.5 size-4 shrink-0 text-neutral-900" />
                {b}
              </li>
            ))}
          </ul>
          <UpgradeActions feature={feature} installed={installed} message={pro?.message} />
        </div>
        <div className="relative hidden border-l border-gray-100 via-white p-8 lg:block">
          <div className="flex h-full flex-col items-center justify-center text-center">
            <div className="mb-3 flex size-14 items-center justify-center rounded-full bg-white text-neutral-900 shadow-sm"><Lock className="size-6" /></div>
            <p className="text-sm font-medium text-gray-900">{__('Included with RankCraft SEO Pro', 'rankcraft-seo')}</p>
            <p className="mt-1 max-w-xs text-xs text-gray-500">{__('RankCraft SEO Pro is available exclusively to NextPress Hub members. Your free features keep working either way.', 'rankcraft-seo')}</p>
            {children}
          </div>
        </div>
      </div>
    </Card>
  );
}

function UpgradeActions({ installed, message }: { feature: string; installed: boolean; message?: string }) {
  const { data, navigate } = useApp();
  if (installed) {
    return (
      <div className="mt-6 rounded-lg border border-neutral-200 bg-neutral-50 p-4 text-sm text-neutral-600">
        <p className="font-medium">{__('RankCraft SEO Pro is installed, but this site is not verified for Pro access.', 'rankcraft-seo')}</p>
        {message && <p className="mt-1">{message}</p>}
        <Button className="mt-3" size="sm" onClick={() => navigate('hub')}>{__('Open NextPress Hub connection', 'rankcraft-seo')}</Button>
      </div>
    );
  }
  return (
    <div className="mt-6 flex flex-wrap items-center gap-3">
      {data.upgradeUrl ? (
        <LinkButton href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">
          <Sparkles />
          {__('Get NextPress Hub membership', 'rankcraft-seo')}
          <ExternalLink className="!size-3.5" />
        </LinkButton>
      ) : (
        <p className="text-sm font-medium text-neutral-950">{__('Available with an eligible NextPress Hub membership.', 'rankcraft-seo')}</p>
      )}
      <p className="text-xs text-gray-500">{__('Already a member? Download RankCraft SEO Pro from your NextPress Hub dashboard.', 'rankcraft-seo')}</p>
    </div>
  );
}

/** Modal version of the upgrade experience (used when clicking locked controls). */
export function UpgradeDialog({ open, onOpenChange, title, description }: { open: boolean; onOpenChange: (o: boolean) => void; title: string; description: string }) {
  const { data } = useApp();
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <div className="mb-3 flex size-11 items-center justify-center rounded-xl bg-neutral-900 text-white"><Crown className="size-5" /></div>
        <DialogTitle>{title}</DialogTitle>
        <DialogDescription>{description}</DialogDescription>
        <p className="mt-3 text-sm text-gray-600">{__('RankCraft SEO Pro is available exclusively through NextPress Hub membership.', 'rankcraft-seo')}</p>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>{__('Not now', 'rankcraft-seo')}</Button>
          {data.upgradeUrl && (
            <LinkButton href={data.upgradeUrl} target="_blank" rel="noopener noreferrer">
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
      <button type="button" onClick={() => setOpen(true)} className={cn('flex w-full cursor-pointer items-center justify-between gap-3 rounded-lg border border-dashed border-gray-300 bg-gray-50 px-3 py-2.5 text-left hover:border-neutral-300 hover:bg-neutral-100', className)}>
        <span className="flex items-center gap-2 text-sm text-gray-600">
          <Lock className="size-3.5 text-gray-400" />
          {label}
        </span>
        <ProBadge />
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
    <div className="flex items-start gap-3 rounded-lg border border-neutral-100 bg-neutral-100/60 px-4 py-3 text-sm text-neutral-950">
      <Sparkles className="mt-0.5 size-4 shrink-0 text-neutral-900" />
      <div className="flex-1">{children}</div>
      <button type="button" className="cursor-pointer rounded border-0 bg-transparent p-0.5 text-neutral-400 hover:text-neutral-900" aria-label={__('Dismiss', 'rankcraft-seo')} onClick={() => { storageSet(key, '1'); setHidden(true); }}>
        <X className="size-4" />
      </button>
    </div>
  );
}
