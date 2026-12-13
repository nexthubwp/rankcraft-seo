import * as React from 'react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import * as DropdownPrimitive from '@radix-ui/react-dropdown-menu';
import * as PopoverPrimitive from '@radix-ui/react-popover';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { X } from 'lucide-react';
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
  <DialogPrimitive.Overlay ref={ref} className={cn('fixed inset-0 z-[100000] bg-black/40 data-[state=open]:animate-nx-fade', className)} {...props} />
));
DialogOverlay.displayName = 'DialogOverlay';

export const DialogContent = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Content>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content> & { size?: 'md' | 'lg'; hideClose?: boolean }>(
  ({ className, children, size = 'md', hideClose, ...props }, ref) => (
    <DialogPrimitive.Portal container={portalContainer()}>
      <DialogOverlay />
      <DialogPrimitive.Content
        ref={ref}
        className={cn(
          'fixed left-1/2 top-1/2 z-[100001] grid max-h-[90vh] w-[calc(100vw-32px)] -translate-x-1/2 -translate-y-1/2 gap-4 overflow-y-auto rounded-xl border border-neutral-200 bg-white p-6 shadow-[0_16px_48px_rgba(0,0,0,.12)] focus:outline-none data-[state=open]:animate-nx-zoom',
          size === 'lg' ? 'max-w-[820px]' : 'max-w-[520px]',
          className
        )}
        {...props}
      >
        {children}
        {!hideClose && (
          <DialogPrimitive.Close className="absolute right-4 top-4 inline-flex size-8 items-center justify-center rounded-md text-neutral-500 transition-colors hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900" aria-label={__('Close', 'rankcraft-seo')}>
            <X className="size-4" aria-hidden />
          </DialogPrimitive.Close>
        )}
      </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
  )
);
DialogContent.displayName = 'DialogContent';
export const DialogHeader = ({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) => <div className={cn('flex flex-col gap-1.5 pr-8', className)} {...props} />;
export const DialogFooter = ({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) => <div className={cn('flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end', className)} {...props} />;
export const DialogTitle = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Title>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>>(({ className, ...props }, ref) => (
  <DialogPrimitive.Title ref={ref} className={cn('pr-8 text-lg font-semibold leading-7 tracking-[-0.01em] text-neutral-900', className)} {...props} />
));
DialogTitle.displayName = 'DialogTitle';
export const DialogDescription = React.forwardRef<React.ElementRef<typeof DialogPrimitive.Description>, React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description ref={ref} className={cn('text-sm leading-6 text-neutral-500', className)} {...props} />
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
    <DropdownPrimitive.Content ref={ref} align={align} sideOffset={sideOffset} className={cn('z-[100002] min-w-[200px] overflow-hidden rounded-lg border border-neutral-200 bg-white p-1 text-neutral-900 shadow-[0_8px_24px_rgba(0,0,0,.08)] data-[state=open]:animate-nx-in', className)} {...props} />
  </DropdownPrimitive.Portal>
));
DropdownMenuContent.displayName = 'DropdownMenuContent';
export const DropdownMenuItem = React.forwardRef<React.ElementRef<typeof DropdownPrimitive.Item>, React.ComponentPropsWithoutRef<typeof DropdownPrimitive.Item>>(({ className, ...props }, ref) => (
  <DropdownPrimitive.Item ref={ref} className={cn('relative flex cursor-pointer select-none items-center gap-2 rounded-md px-2 py-1.5 text-[13px] leading-5 outline-none transition-colors data-[disabled]:pointer-events-none data-[highlighted]:bg-neutral-100 data-[disabled]:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-neutral-500', className)} {...props} />
));
DropdownMenuItem.displayName = 'DropdownMenuItem';
export const DropdownMenuSeparator = () => <DropdownPrimitive.Separator className="-mx-1 my-1 h-px bg-neutral-200" />;
export const DropdownMenuLabel = React.forwardRef<React.ElementRef<typeof DropdownPrimitive.Label>, React.ComponentPropsWithoutRef<typeof DropdownPrimitive.Label>>(({ className, ...props }, ref) => (
  <DropdownPrimitive.Label ref={ref} className={cn('px-2 py-1.5 text-xs font-medium text-neutral-500', className)} {...props} />
));
DropdownMenuLabel.displayName = 'DropdownMenuLabel';

/* ---------------------------------------------------------------- Popover */
export const Popover = PopoverPrimitive.Root;
export const PopoverTrigger = PopoverPrimitive.Trigger;
export const PopoverContent = React.forwardRef<React.ElementRef<typeof PopoverPrimitive.Content>, React.ComponentPropsWithoutRef<typeof PopoverPrimitive.Content>>(({ className, align = 'end', sideOffset = 6, ...props }, ref) => (
  <PopoverPrimitive.Portal container={portalContainer()}>
    <PopoverPrimitive.Content ref={ref} align={align} sideOffset={sideOffset} className={cn('z-[100002] w-80 max-w-[calc(100vw-24px)] rounded-lg border border-neutral-200 bg-white text-neutral-900 shadow-[0_8px_24px_rgba(0,0,0,.08)] outline-none data-[state=open]:animate-nx-in', className)} {...props} />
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
          <TooltipPrimitive.Content side={side} sideOffset={6} className="z-[100003] max-w-[280px] rounded-md bg-neutral-900 px-2.5 py-1.5 text-xs leading-5 text-white data-[state=delayed-open]:animate-nx-fade">
            {content}
          </TooltipPrimitive.Content>
        </TooltipPrimitive.Portal>
      </TooltipPrimitive.Root>
    </TooltipPrimitive.Provider>
  );
}

/* ---------------------------------------------------------------- Tabs (underline style) */
export const Tabs = TabsPrimitive.Root;
export const TabsList = React.forwardRef<React.ElementRef<typeof TabsPrimitive.List>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.List>>(({ className, ...props }, ref) => (
  <TabsPrimitive.List ref={ref} className={cn('nx-scroll flex w-full max-w-full items-center gap-1 overflow-x-auto overflow-y-hidden border-b border-neutral-200', className)} {...props} />
));
TabsList.displayName = 'TabsList';
export const TabsTrigger = React.forwardRef<React.ElementRef<typeof TabsPrimitive.Trigger>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.Trigger>>(({ className, ...props }, ref) => (
  <TabsPrimitive.Trigger
    ref={ref}
    className={cn('-mb-px inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 whitespace-nowrap border-0 border-b-2 border-solid border-transparent bg-transparent px-3 text-[13px] font-medium text-neutral-500 transition-colors hover:text-neutral-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-neutral-900 disabled:opacity-50 data-[state=active]:border-black data-[state=active]:text-neutral-900 [&_svg]:size-4', className)}
    {...props}
  />
));
TabsTrigger.displayName = 'TabsTrigger';
export const TabsContent = React.forwardRef<React.ElementRef<typeof TabsPrimitive.Content>, React.ComponentPropsWithoutRef<typeof TabsPrimitive.Content>>(({ className, ...props }, ref) => (
  <TabsPrimitive.Content ref={ref} className={cn('pt-6 focus-visible:outline-none data-[state=inactive]:hidden', className)} {...props} />
));
TabsContent.displayName = 'TabsContent';
