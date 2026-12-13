/** @type {import('tailwindcss').Config} */
/*
 * RankCraft SEO design system — monochrome (shadcn/ui conventions). Tailwind preset.
 *
 * This file ships, byte-identical, in RankCraft SEO and in RankCraft SEO Pro, so each
 * plugin builds on its own. Edit it in RankCraft SEO and copy it to Pro
 * (`npm run check:preset` in Pro fails if the copies differ).
 *
 * Only black, white and one neutral scale exist, plus three SEO status colours
 * (`status-good` green, `status-ok` yellow, `status-poor` red) reserved for score
 * indicators. There is no general red/green/amber/blue palette: a colour class
 * that isn't defined here produces no CSS, so nothing else colourful slips in.
 *
 * Utilities are scoped to the app root and, through :is() with an id that never
 * exists, get id-level specificity, so they beat wp-admin's element styles
 * without !important and never leak outside RankCraft screens.
 */
const neutral = {
  50: '#FAFAFA',
  100: '#F5F5F5', // muted background
  200: '#E5E5E5', // borders
  300: '#D4D4D4',
  400: '#A3A3A3',
  500: '#737373', // secondary text
  600: '#525252',
  700: '#404040',
  800: '#262626',
  900: '#111111', // main text, dark surfaces
  950: '#000000',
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
      background: '#FFFFFF',
      foreground: '#111111',
      muted: { DEFAULT: '#F5F5F5', foreground: '#737373' },
      border: '#E5E5E5',
      input: '#E5E5E5',
      ring: '#111111',
      primary: { DEFAULT: '#000000', foreground: '#FFFFFF' },
      secondary: { DEFAULT: '#FFFFFF', foreground: '#111111' },
      accent: { DEFAULT: '#F5F5F5', foreground: '#111111' },
      surface: { dark: '#111111' },
      // SEO score status only (toolbar indicator, score rings, check icons). Same thresholds as the analyzer.
      status: { good: '#16A34A', ok: '#EAB308', poor: '#DC2626', 'good-soft': '#F0FDF4', 'ok-soft': '#FEFCE8', 'poor-soft': '#FEF2F2' },
    },
    extend: {
      borderRadius: { lg: '10px', md: '8px', sm: '6px' },
      fontFamily: { sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif'], mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', 'monospace'] },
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
