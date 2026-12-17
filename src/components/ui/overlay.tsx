import * as React from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import * as DropdownPrimitive from '@radix-ui/react-dropdown-menu';
import * as PopoverPrimitive from '@radix-ui/react-popover';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { ChevronDown, X } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { cn } from '@/lib/utils';

/**
 * Portal host for dialogs, menus, tooltips and toasts rendered at the end of <body>.
 * It carries the app scope class so Tailwind utilities apply there too.
 */
export function portalContainer(): HTMLElement {
  let el = document.getElementById('nxseo-portal');
  if (!el) {
    const host = document.createElement('div');
    host.className = 'nxseo-portal-host';
    el = document.createElement('div');
    el.id = 'nxseo-portal';
    el.className = 'nxseo-app';
    host.appendChild(el);
    document.body.appendChild(host);
  }
  return el;
}

/* ---------------------------------------------------------------- Dialog */
export const Dialog = DialogPrimitive.Root;
export const DialogTrigger = DialogPrimitive.Trigger;
export const DialogClose = DialogPrimitive.Close;
export const DialogOverlay = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Overlay>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>>(({ className, ...props }, ref) => (
  <DialogPrimitive.Overlay ref={ref} className={cn('fixed inset-0 z-[100000] bg-black/50 data-[state=open]:animate-nx-fade', className)} {...props} />
));
DialogOverlay.displayName = 'DialogOverlay';

export const DialogContent = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Content>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content> & { size?: 'md' | 'lg'; hideClose?: boolean }>(
  ({ className, children, size = 'md', hideClose, ...props }, ref) => (
    <DialogPrimitive.Portal container={portalContainer()}>
      <DialogOverlay />
      <DialogPrimitive.Content
        ref={ref}
        className={cn(
          'fixed left-1/2 top-1/2 z-[100001] grid max-h-[85vh] w-[calc(100vw-2rem)] -translate-x-1/2 -translate-y-1/2 gap-3 overflow-y-auto rounded-lg border border-solid border-border bg-background p-5 shadow-xl focus:outline-none',
          size === 'lg' ? 'max-w-3xl' : 'max-w-md',
          className
        )}
        {...props}
      >
        {children}
        {!hideClose && (
          <DialogPrimitive.Close className="absolute right-3 top-4 inline-flex size-8 items-center justify-center rounded-md transition-colors hover:bg-accent" aria-label={__('Close', 'rankcraft-seo')}>
            <X className="size-4" aria-hidden />
          </DialogPrimitive.Close>
        )}
      </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
  )
);
DialogContent.displayName = 'DialogContent';
export const DialogHeader = ({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) => <div className={cn('flex flex-col pr-8', className)} {...props} />;
export const DialogFooter = ({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) => <div className={cn('-mx-5 -mb-5 mt-2 flex flex-wrap justify-end gap-2 border-t border-border p-4', className)} {...props} />;
export const DialogTitle = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Title>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>>(({ className, ...props }, ref) => (
  <DialogPrimitive.Title ref={ref} className={cn('pr-8 text-base font-semibold tracking-tight', className)} {...props} />
));
DialogTitle.displayName = 'DialogTitle';
export const DialogDescription = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Description>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description ref={ref} className={cn('mt-1 text-[13px] text-muted-foreground', className)} {...props} />
));
DialogDescription.displayName = 'DialogDescription';

/* ---------------------------------------------------------------- Sheet (side drawer, used for mobile navigation) */
export const Sheet = DialogPrimitive.Root;
export const SheetTrigger = DialogPrimitive.Trigger;
export const SheetContent = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Content>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content>>(({ className, children, ...props }, ref) => (
  <DialogPrimitive.Portal container={portalContainer()}>
    <DialogOverlay />
    <DialogPrimitive.Content ref={ref} className={cn('fixed inset-y-0 left-0 z-[100001] flex w-[280px] max-w-[85vw] flex-col border-r border-neutral-200 bg-white shadow-[0_16px_48px_rgba(0,0,0,.12)] focus:outline-none data-[state=open]:animate-nx-slide-left', className)} {...props}>
      {children}
      <DialogPrimitive.Close className="absolute right-3 top-3 inline-flex size-8 items-center justify-center rounded-md text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900" aria-label={__('Close', 'rankcraft-seo')}>
        <X className="size-4" aria-hidden />
      </DialogPrimitive.Close>
    </DialogPrimitive.Content>
  </DialogPrimitive.Portal>
));
SheetContent.displayName = 'SheetContent';
export const SheetTitle = DialogPrimitive.Title;

/* ---------------------------------------------------------------- Dropdown menu */
export const DropdownMenu = DropdownPrimitive.Root;
export const DropdownMenuTrigger = DropdownPrimitive.Trigger;
export const DropdownMenuContent = React.forwardRef<React.ElementRef<typeof DropdownPrimitive.Content>, React.ComponentPropsWithoutRef<typeof DropdownPrimitive.Content>>(({ className, align = 'end', sideOffset = 6, ...props }, ref) => (
  <DropdownPrimitive.Portal container={portalContainer()}>
    <DropdownPrimitive.Content ref={ref} align={align} sideOffset={sideOffset} className={cn('z-[100002] min-w-44 overflow-hidden rounded-md border border-solid border-border bg-background p-1 text-foreground shadow-lg', className)} {...props} />
  </DropdownPrimitive.Portal>
));
DropdownMenuContent.displayName = 'DropdownMenuContent';
export const DropdownMenuItem = React.forwardRef<React.ElementRef<typeof DropdownPrimitive.Item>, React.ComponentPropsWithoutRef<typeof DropdownPrimitive.Item>>(({ className, ...props }, ref) => (
  <DropdownPrimitive.Item ref={ref} className={cn('relative flex cursor-pointer select-none items-center gap-2 rounded px-2 py-1.5 text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[disabled]:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0', className)} {...props} />
));
DropdownMenuItem.displayName = 'DropdownMenuItem';
export const DropdownMenuSeparator = () => <DropdownPrimitive.Separator className="my-1 h-px bg-border" />;
export const DropdownMenuLabel = React.forwardRef<React.ElementRef<typeof DropdownPrimitive.Label>, React.ComponentPropsWithoutRef<typeof DropdownPrimitive.Label>>(({ className, ...props }, ref) => (
  <DropdownPrimitive.Label ref={ref} className={cn('px-2 py-1.5 text-xs text-muted-foreground', className)} {...props} />
));
DropdownMenuLabel.displayName = 'DropdownMenuLabel';

/* ---------------------------------------------------------------- Popover */
export const Popover = PopoverPrimitive.Root;
export const PopoverTrigger = PopoverPrimitive.Trigger;
export const PopoverContent = React.forwardRef<React.ElementRef<typeof PopoverPrimitive.Content>, React.ComponentPropsWithoutRef<typeof PopoverPrimitive.Content>>(({ className, align = 'end', sideOffset = 6, ...props }, ref) => (
  <PopoverPrimitive.Portal container={portalContainer()}>
    <PopoverPrimitive.Content ref={ref} align={align} sideOffset={sideOffset} className={cn('z-[100002] w-80 max-w-[calc(100vw-24px)] rounded-md border border-solid border-border bg-background text-foreground shadow-lg outline-none', className)} {...props} />
  </PopoverPrimitive.Portal>
));
PopoverContent.displayName = 'PopoverContent';

/* ---------------------------------------------------------------- Tooltip */
export const TooltipProvider = TooltipPrimitive.Provider;
export function Tooltip({ content, children, side = 'top', className }: { content: React.ReactNode; children: React.ReactNode; side?: 'top' | 'bottom' | 'left' | 'right'; className?: string }) {
  return (
    <TooltipPrimitive.Provider delayDuration={200}>
      <TooltipPrimitive.Root>
        <TooltipPrimitive.Trigger asChild>
          <span className={cn('inline-flex', className)} tabIndex={0}>{children}</span>
        </TooltipPrimitive.Trigger>
        <TooltipPrimitive.Portal container={portalContainer()}>
          <TooltipPrimitive.Content side={side} sideOffset={6} className="z-[100003] max-w-64 rounded-md bg-primary px-2.5 py-1.5 text-xs text-primary-foreground shadow-lg">
            {content}
          </TooltipPrimitive.Content>
        </TooltipPrimitive.Portal>
      </TooltipPrimitive.Root>
    </TooltipPrimitive.Provider>
  );
}

/* ---------------------------------------------------------------- Tabs (underline style) */
export const Tabs = TabsPrimitive.Root;
/**
 * A section's other pages, provided by the app layout. A page's main TabsList with `section` shows them in
 * the same row (PixelCraft has one tab row per screen), and the layout then hides its own section row.
 */
export interface SectionLink { route: string; label: string; href: string; go: () => void }
export const SectionTabsContext = React.createContext<{ before: SectionLink[]; after: SectionLink[]; claim: () => void } | null>(null);
const triggerClass = '-mb-px inline-flex shrink-0 cursor-pointer items-center gap-1.5 whitespace-nowrap border-0 border-b-2 border-solid border-transparent bg-transparent py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground disabled:opacity-50 data-[state=active]:border-primary data-[state=active]:text-foreground [&_svg]:size-4';
function SectionLinkItem({ l }: { l: SectionLink }) {
  return <a href={l.href} className={triggerClass} onClick={(e) => { if (e.metaKey || e.ctrlKey || e.shiftKey) return; e.preventDefault(); l.go(); }}>{l.label}</a>;
}
export const TabsList = React.forwardRef<React.ElementRef<typeof TabsPrimitive.List>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.List> & { section?: boolean }>(({ className, section, children, ...props }, ref) => {
  const ctx = React.useContext(SectionTabsContext);
  const merge = section && ctx && ctx.before.length + ctx.after.length > 0;
  React.useLayoutEffect(() => { if (merge) ctx.claim(); }, [merge, ctx]);
  // A long row (Settings) keeps the section's other pages in one "More" menu instead of overflowing.
  const crowded = merge && React.Children.count(children) + ctx.before.length + ctx.after.length > 9;
  return (
    <TabsPrimitive.List ref={ref} className={cn('nx-tabs -mx-4 flex max-w-none items-center gap-5 overflow-x-auto overflow-y-hidden border-b border-solid border-border px-4 sm:mx-0 sm:max-w-full sm:px-0', className)} {...props}>
      {merge && ctx.before.map((l) => <SectionLinkItem key={l.route} l={l} />)}
      {children}
      {merge && !crowded && ctx.after.map((l) => <SectionLinkItem key={l.route} l={l} />)}
      {crowded && ctx.after.length > 0 && (
        <DropdownPrimitive.Root>
          <DropdownPrimitive.Trigger className={cn(triggerClass, 'data-[state=open]:text-foreground')} data-testid="section-more">
            {__('More', 'rankcraft-seo')}<ChevronDown className="!size-3.5" aria-hidden />
          </DropdownPrimitive.Trigger>
          <DropdownMenuContent align="end">
            {ctx.after.map((l) => <DropdownMenuItem key={l.route} onSelect={() => l.go()}>{l.label}</DropdownMenuItem>)}
          </DropdownMenuContent>
        </DropdownPrimitive.Root>
      )}
    </TabsPrimitive.List>
  );
});
TabsList.displayName = 'TabsList';
export const TabsTrigger = React.forwardRef<React.ElementRef<typeof TabsPrimitive.Trigger>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.Trigger>>(({ className, ...props }, ref) => (
  <TabsPrimitive.Trigger
    ref={ref}
    className={cn(triggerClass, className)}
    {...props}
  />
));
TabsTrigger.displayName = 'TabsTrigger';
export const TabsContent = React.forwardRef<React.ElementRef<typeof TabsPrimitive.Content>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.Content>>(({ className, ...props }, ref) => (
  <TabsPrimitive.Content ref={ref} className={cn('mt-6 focus-visible:outline-none data-[state=inactive]:hidden', className)} {...props} />
));
TabsContent.displayName = 'TabsContent';
