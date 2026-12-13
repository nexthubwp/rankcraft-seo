import * as React from 'react';
import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from '@/lib/variants';
import { cn } from '@/lib/utils';

/** shadcn/ui Button — monochrome. Small 32 px, default 36 px, large 40 px. */
export const buttonVariants = cva(
  'inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded-md border border-solid text-[13px] font-medium leading-none no-underline transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900 focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
  {
    variants: {
      variant: {
        default: 'border-black bg-black text-white hover:border-neutral-800 hover:bg-neutral-800 hover:text-white',
        secondary: 'border-neutral-200 bg-white text-neutral-900 hover:bg-neutral-100',
        outline: 'border-neutral-200 bg-white text-neutral-900 hover:bg-neutral-100',
        ghost: 'border-transparent bg-transparent text-neutral-900 hover:bg-neutral-100',
        destructive: 'border-neutral-900 bg-white text-neutral-900 hover:bg-neutral-900 hover:text-white',
        link: 'h-auto border-transparent bg-transparent px-0 text-neutral-900 underline decoration-neutral-300 underline-offset-4 hover:decoration-neutral-900',
      },
      size: {
        default: 'h-9 px-4',
        sm: 'h-8 px-3 text-xs [&_svg]:size-3.5',
        lg: 'h-10 px-5 text-sm',
        icon: 'size-9 p-0',
        'icon-sm': 'size-8 p-0',
      },
    },
    defaultVariants: { variant: 'default', size: 'default' },
  }
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
  asChild?: boolean;
  loading?: boolean;
}

export const Spinner = ({ className }: { className?: string }) => (
  <svg className={cn('size-4 animate-spin', className)} viewBox="0 0 24 24" fill="none" aria-hidden="true">
    <circle cx="12" cy="12" r="9" stroke="currentColor" strokeOpacity=".25" strokeWidth="3" />
    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
  </svg>
);

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(({ className, variant, size, asChild = false, loading, disabled, children, type, ...props }, ref) => {
  if (asChild) {
    return <Slot ref={ref} className={cn(buttonVariants({ variant, size }), className)} {...props}>{children}</Slot>;
  }
  return (
    <button ref={ref} type={type ?? 'button'} className={cn(buttonVariants({ variant, size }), className)} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
      {loading && <Spinner />}
      {children}
    </button>
  );
});
Button.displayName = 'Button';
