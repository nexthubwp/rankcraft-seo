/**
 * RankCraft design system — dialogs, tabs, menus and popovers (shadcn/ui on Radix).
 * Names and props are unchanged for existing screens and RankCraft SEO Pro.
 */
import React from 'react';
import { cn } from '@/lib/utils';
import * as O from '../ui/overlay';

export { portalContainer } from '../ui/overlay';

export const NpModal = O.Dialog;
export const NpModalTrigger = O.DialogTrigger;
export const NpModalClose = O.DialogClose;
export function NpModalContent({ className, children, wide, ...props }: React.ComponentPropsWithoutRef<typeof O.DialogContent> & { wide?: boolean }) {
  return <O.DialogContent size={wide ? 'lg' : 'md'} className={className} {...props}>{children}</O.DialogContent>;
}
export const NpModalTitle = O.DialogTitle;
export const NpModalDescription = O.DialogDescription;
export const NpModalFooter = ({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) => <O.DialogFooter className={className} {...props} />;

/** Tabs, controlled (value) or uncontrolled (defaultValue). */
export function NpTabs({ className, ...props }: React.ComponentPropsWithoutRef<typeof O.Tabs>) {
  return <O.Tabs className={cn('min-w-0', className)} {...props} />;
}
export const NpTabsList = O.TabsList;
export const NpTabsTrigger = O.TabsTrigger;
export const NpTabsContent = O.TabsContent;

export const NpDropdown = O.DropdownMenu;
export const NpDropdownTrigger = O.DropdownMenuTrigger;
export const NpDropdownContent = O.DropdownMenuContent;
export const NpDropdownItem = O.DropdownMenuItem;
export const NpDropdownSeparator = O.DropdownMenuSeparator;
export const NpDropdownLabel = O.DropdownMenuLabel;

export const NpPopover = O.Popover;
export const NpPopoverTrigger = O.PopoverTrigger;
export const NpPopoverContent = O.PopoverContent;
