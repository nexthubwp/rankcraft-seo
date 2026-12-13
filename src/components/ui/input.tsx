import * as React from 'react';
import { cn } from '@/lib/utils';

export const inputClass = 'flex h-9 w-full min-w-0 rounded-md border border-solid border-neutral-200 bg-white px-3 py-1 text-sm text-neutral-900 transition-colors placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none focus:ring-1 focus:ring-neutral-900 disabled:cursor-not-allowed disabled:bg-neutral-50 disabled:text-neutral-500 aria-[invalid=true]:border-neutral-900';

export const Input = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement>>(({ className, type = 'text', ...props }, ref) => (
  <input ref={ref} type={type} className={cn(inputClass, className)} {...props} />
));
Input.displayName = 'Input';

export const Textarea = React.forwardRef<HTMLTextAreaElement, React.TextareaHTMLAttributes<HTMLTextAreaElement>>(({ className, ...props }, ref) => (
  <textarea ref={ref} className={cn(inputClass, 'h-auto min-h-[76px] resize-y py-2 leading-5', className)} {...props} />
));
Textarea.displayName = 'Textarea';

/** Native select styled like shadcn's SelectTrigger (keeps native keyboard/mobile behaviour). */
export const NativeSelect = React.forwardRef<HTMLSelectElement, React.SelectHTMLAttributes<HTMLSelectElement>>(({ className, children, ...props }, ref) => (
  <select ref={ref} className={cn('nx-select', inputClass, 'max-w-full cursor-pointer truncate pr-8 leading-5', className)} {...props}>
    {children}
  </select>
));
NativeSelect.displayName = 'NativeSelect';

export const Label = React.forwardRef<HTMLLabelElement, React.LabelHTMLAttributes<HTMLLabelElement>>(({ className, ...props }, ref) => (
  <label ref={ref} className={cn('text-[13px] font-medium leading-5 text-neutral-900 peer-disabled:opacity-60', className)} {...props} />
));
Label.displayName = 'Label';
