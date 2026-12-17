/** @type {import('tailwindcss').Config} */
/*
 * RankCraft SEO design system = the PixelCraft design system (same tokens, radius, font, shadow). Tailwind preset.
 *
 * This file ships, byte-identical, in RankCraft SEO and in RankCraft SEO Pro, so each
 * plugin builds on its own. Edit it in RankCraft SEO and copy it to Pro
 * (`npm run check:preset` in Pro fails if the copies differ).
 *
 * Palette: white surfaces on a light grey canvas, a near-black primary, a dark sidebar,
 * one zinc neutral scale, and three soft status colours (emerald, amber, red) used only
 * for state (success / attention / problem) and SEO scores. A colour class that isn't
 * defined here produces no CSS, so nothing else colourful slips in (no blue, no purple).
 *
 * Utilities are scoped to the app root and, through :is() with an id that never
 * exists, get id-level specificity, so they beat wp-admin's element styles
 * without !important and never leak outside RankCraft screens.
 */
const neutral = {
  50: '#FAFAFA',
  100: '#F4F4F5', // muted background
  200: '#E4E4E7', // borders
  300: '#D4D4D8', // input borders
  400: '#A1A1AA',
  500: '#71717A', // secondary text
  600: '#52525B',
  700: '#3F3F46',
  800: '#27272A',
  900: '#18181B', // main text, dark surfaces
  950: '#09090B',
};
export default {
  important: ':is(.nxseo-app, #nxseo-specificity)',
  corePlugins: { preflight: false },
  theme: {
    colors: {
      transparent: 'transparent',
      current: 'currentColor',
      inherit: 'inherit',
      black: '#000000',
      white: '#FFFFFF',
      neutral,
      gray: neutral, // alias so existing gray-* classes use the same scale
      zinc: neutral, // PixelCraft writes zinc-*
      // Semantic tokens: the same HSL values and variable names as the PixelCraft design system
      // (defined on .nxseo-app in src/styles/base.css), so opacity modifiers such as bg-primary/85 work.
      background: 'hsl(var(--background))',
      canvas: 'hsl(var(--canvas))',
      foreground: 'hsl(var(--foreground))',
      card: { DEFAULT: 'hsl(var(--card))', foreground: 'hsl(var(--card-foreground))' },
      muted: { DEFAULT: 'hsl(var(--muted))', foreground: 'hsl(var(--muted-foreground))' },
      border: 'hsl(var(--border))',
      input: 'hsl(var(--input))',
      ring: 'hsl(var(--ring))',
      primary: { DEFAULT: 'hsl(var(--primary))', foreground: 'hsl(var(--primary-foreground))' },
      secondary: { DEFAULT: 'hsl(var(--secondary))', foreground: 'hsl(var(--secondary-foreground))' },
      accent: { DEFAULT: 'hsl(var(--accent))', foreground: 'hsl(var(--accent-foreground))' },
      surface: { dark: 'hsl(var(--sidebar))' },
      sidebar: { DEFAULT: 'hsl(var(--sidebar))', foreground: 'hsl(var(--sidebar-foreground))', accent: 'hsl(var(--sidebar-accent))', border: 'hsl(var(--sidebar-border))' },
      // State only (badges, notices, check icons). Soft backgrounds, readable text.
      emerald: { 50: '#ECFDF5', 100: '#D1FAE5', 500: '#10B981', 600: '#059669', 700: '#047857', 800: '#065F46' },
      amber: { 50: '#FFFBEB', 100: '#FEF3C7', 500: '#F59E0B', 600: '#D97706', 700: '#B45309', 800: '#92400E' },
      red: { 50: '#FEF2F2', 100: '#FEE2E2', 500: '#EF4444', 600: '#DC2626', 700: '#B91C1C', 800: '#991B1B' },
      // SEO score status only (toolbar indicator, score rings, check icons). Same thresholds as the analyzer.
      status: { good: '#16A34A', ok: '#EAB308', poor: '#DC2626', 'good-soft': '#F0FDF4', 'ok-soft': '#FEFCE8', 'poor-soft': '#FEF2F2' },
    },
    extend: {
      borderRadius: { lg: 'var(--radius)', md: 'calc(var(--radius) - 2px)', sm: 'calc(var(--radius) - 4px)' },
      fontFamily: { sans: ['"Geist Variable"', 'system-ui', 'sans-serif'], mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', 'monospace'] },
      boxShadow: { card: '0 1px 2px 0 rgb(9 9 11 / 0.04)' },
      fontSize: { '2xs': ['11px', '16px'] },
      keyframes: {
        'nx-in': { from: { opacity: '0', transform: 'translateY(4px)' }, to: { opacity: '1', transform: 'none' } },
        'nx-fade': { from: { opacity: '0' }, to: { opacity: '1' } },
        'nx-slide-left': { from: { transform: 'translateX(-100%)' }, to: { transform: 'none' } },
        'nx-zoom': { from: { opacity: '0', transform: 'translate(-50%, -48%) scale(.97)' }, to: { opacity: '1', transform: 'translate(-50%, -50%) scale(1)' } },
      },
      animation: { 'nx-in': 'nx-in .15s ease-out', 'nx-fade': 'nx-fade .15s ease-out', 'nx-slide-left': 'nx-slide-left .2s ease-out', 'nx-zoom': 'nx-zoom .15s ease-out' },
    },
  },
  plugins: [],
};
