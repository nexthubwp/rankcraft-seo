import React from 'react';
import { Toaster as Sonner, toast as sonner } from 'sonner';

/**
 * Toasts: the PixelCraft toaster (sonner, bottom-right, inherits Geist).
 * The `toast` API is unchanged for RankCraft SEO and Pro: success, error, info.
 */
export const toast = {
  success: (m: string) => sonner.success(m),
  error: (m: string) => sonner.error(m, { duration: 7000 }),
  info: (m: string) => sonner.info(m),
};

export function Toaster() {
  return <Sonner position="bottom-right" toastOptions={{ style: { fontFamily: 'inherit' } }} />;
}
