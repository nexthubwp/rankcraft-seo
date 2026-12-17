import * as React from 'react';
import { cn } from '@/lib/utils';

/** Card: the PixelCraft card (white, 1 px border, 10 px radius, hairline shadow); titles are 15 px semibold without icons. */
export const Card = React.forwardRef<HTMLDivElement, React.HTMLAttributes<HTMLDivElement>>(({ className, ...props }, ref) => (
  <div ref={ref} className={cn('min-w-0 rounded-lg border border-solid border-border bg-card text-card-foreground shadow-card', className)} {...props} />
));
Card.displayName = 'Card';
export const CardHeader = React.forwardRef<HTMLDivElement, React.HTMLAttributes<HTMLDivElement>>(({ className, ...props }, ref) => (
  <div ref={ref} className={cn('nx-card-header flex min-w-0 flex-col px-5 pt-4', className)} {...props} />
));
CardHeader.displayName = 'CardHeader';
export const CardTitle = React.forwardRef<HTMLHeadingElement, React.HTMLAttributes<HTMLHeadingElement>>(({ className, ...props }, ref) => (
  <h3 ref={ref} className={cn('flex min-w-0 items-center gap-2 text-[15px] font-semibold tracking-tight [&>svg:first-child]:hidden [&_svg]:size-4 [&_svg]:shrink-0', className)} {...props} />
));
CardTitle.displayName = 'CardTitle';
export const CardDescription = React.forwardRef<HTMLParagraphElement, React.HTMLAttributes<HTMLParagraphElement>>(({ className, ...props }, ref) => (
  <p ref={ref} className={cn('mt-0.5 max-w-prose text-[13px] text-muted-foreground', className)} {...props} />
));
CardDescription.displayName = 'CardDescription';
export const CardContent = React.forwardRef<HTMLDivElement, React.HTMLAttributes<HTMLDivElement>>(({ className, ...props }, ref) => (
  <div ref={ref} className={cn('nx-card-content p-5', className)} {...props} />
));
CardContent.displayName = 'CardContent';
export const CardFooter = React.forwardRef<HTMLDivElement, React.HTMLAttributes<HTMLDivElement>>(({ className, ...props }, ref) => (
  <div ref={ref} className={cn('flex flex-wrap items-center justify-end gap-2 border-t border-border p-4', className)} {...props} />
));
CardFooter.displayName = 'CardFooter';
