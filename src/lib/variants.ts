/**
 * Minimal variant helper with the class-variance-authority API used by the
 * shadcn/ui components (base classes + variants + defaultVariants).
 * Written in-house so the bundle has no Apache-2.0 code (GPLv2 compatibility).
 */
type VariantMap = Record<string, Record<string, string>>;
type Config<V extends VariantMap> = { variants: V; defaultVariants?: { [K in keyof V]?: keyof V[K] } };
export type VariantProps<F> = F extends (props?: infer P) => string ? Omit<NonNullable<P>, 'className'> : never;

export function cva<V extends VariantMap>(base: string, config: Config<V>) {
  return (props?: { [K in keyof V]?: keyof V[K] | null } & { className?: string }): string => {
    const out = [base];
    for (const key of Object.keys(config.variants) as (keyof V)[]) {
      const chosen = (props?.[key] ?? config.defaultVariants?.[key]) as string | undefined;
      if (chosen !== undefined && chosen !== null) out.push(config.variants[key][chosen] ?? '');
    }
    if (props?.className) out.push(props.className);
    return out.join(' ');
  };
}
