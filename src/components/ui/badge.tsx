import * as React from 'react';
import { cva, type VariantProps } from '@/lib/variants';
import { cn } from '@/lib/utils';

/** shadcn/ui Badge — monochrome. States are told apart by fill weight, not colour. */
export const badgeVariants = cva('inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-md border border-solid px-2 py-0.5 text-[11px] font-medium leading-4 [&_svg]:size-3', {
  variants: {
    variant: {
      default: 'border-neutral-200 bg-neutral-100 text-neutral-700', // neutral / inactive
      secondary: 'border-neutral-200 bg-white text-neutral-700',
      outline: 'border-neutral-300 bg-white text-neutral-900',
      success: 'border-neutral-900 bg-neutral-900 text-white', // positive: solid
      warning: 'border-neutral-400 bg-white text-neutral-900', // attention: outlined
      danger: 'border-neutral-900 bg-white text-neutral-900 font-semibold', // problem: strong outline
      info: 'border-neutral-200 bg-neutral-100 text-neutral-900',
      brand: 'border-black bg-black text-white',
      pro: 'border-black bg-black px-1.5 text-[10px] font-semibold tracking-wide text-white',
    },
  },
  defaultVariants: { variant: 'default' },
});

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement>, VariantProps<typeof badgeVariants> {}
export function Badge({ className, variant, ...props }: BadgeProps) {
  return <span className={cn(badgeVariants({ variant }), className)} {...props} />;
}
