import * as React from 'react';
import { cva, type VariantProps } from '@/lib/variants';
import { cn } from '@/lib/utils';

/** Badge: the PixelCraft pill badge; `pro` is PixelCraft's ProBadge. */
export const badgeVariants = cva('inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium [&_svg]:size-3 [&_svg]:shrink-0', {
  variants: {
    variant: {
      default: 'bg-secondary text-secondary-foreground', // neutral / inactive
      secondary: 'bg-secondary text-secondary-foreground',
      outline: 'border border-solid border-border text-muted-foreground',
      success: 'bg-emerald-50 text-emerald-800',
      warning: 'bg-amber-50 text-amber-800',
      danger: 'bg-red-50 text-red-700',
      info: 'bg-secondary text-secondary-foreground',
      brand: 'bg-primary text-primary-foreground',
      pro: 'rounded border border-solid border-current px-1 py-0 text-[10px] font-semibold leading-4 opacity-70',
    },
  },
  defaultVariants: { variant: 'default' },
});

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement>, VariantProps<typeof badgeVariants> {}
export function Badge({ className, variant, ...props }: BadgeProps) {
  return <span className={cn(badgeVariants({ variant }), className)} {...props} />;
}
