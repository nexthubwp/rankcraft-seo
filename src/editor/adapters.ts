/**
 * Data adapters so one SEO panel works in the block editor and the classic editor.
 */
export interface SeoMeta {
  title: string; description: string; focus_keyword: string; canonical: string; noindex: string;
  nofollow: boolean; noarchive: boolean; nosnippet: boolean; noimageindex: boolean;
  og_title: string; og_description: string; og_image: string;
  twitter_title: string; twitter_description: string; twitter_image: string;
  schema_type: string; schema: string; breadcrumb_title: string; sitemap_exclude: boolean;
}

export interface PostSnapshot {
  meta: SeoMeta;
  content: string;
  postTitle: string;
  excerpt: string;
  slug: string;
  permalink: string;
  featuredImage: string;
}

export interface Adapter {
  read(): PostSnapshot;
  write<K extends keyof SeoMeta>(key: K, value: SeoMeta[K]): void;
  /** Extension fields (window.rankcraftSeoEditor.extraMeta), read and written without the _nxseo_ prefix. */
  readExtra(): Record<string, string | boolean>;
  writeExtra(key: string, value: string | boolean): void;
  subscribe(cb: () => void): () => void;
}

/* Extension field keys and types from PHP. */
function extraKeys(): Record<string, string> {
  return ((window as unknown as { rankcraftSeoEditor?: { extraMeta?: Record<string, string> } }).rankcraftSeoEditor?.extraMeta) ?? {};
}

export const META_KEYS: (keyof SeoMeta)[] = ['title', 'description', 'focus_keyword', 'canonical', 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'og_title', 'og_description', 'og_image', 'twitter_title', 'twitter_description', 'twitter_image', 'schema_type', 'schema', 'breadcrumb_title', 'sitemap_exclude'];
const BOOL_KEYS = new Set<keyof SeoMeta>(['nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'sitemap_exclude']);

/* eslint-disable @typescript-eslint/no-explicit-any */
type WP = any;
function wp(): WP {
  return (window as unknown as { wp: WP }).wp;
}

/** Block editor (Gutenberg) adapter: meta is saved with the post through core REST. */
export function blockAdapter(permalinkFallback: string): Adapter {
  const select = (store: string) => wp().data.select(store);
  return {
    read() {
      const ed = select('core/editor');
      const raw = (ed.getEditedPostAttribute('meta') ?? {}) as Record<string, unknown>;
      const meta = {} as Record<string, unknown>;
      META_KEYS.forEach((k) => {
        const v = raw[`_nxseo_${k}`];
        meta[k] = BOOL_KEYS.has(k) ? Boolean(v) : typeof v === 'string' ? v : '';
      });
      const mediaId = ed.getEditedPostAttribute('featured_media');
      const media = mediaId ? select('core').getMedia(mediaId) : null;
      return {
        meta: meta as unknown as SeoMeta,
        content: ed.getEditedPostContent?.() ?? '',
        postTitle: ed.getEditedPostAttribute('title') ?? '',
        excerpt: ed.getEditedPostAttribute('excerpt') ?? '',
        slug: ed.getEditedPostSlug?.() ?? ed.getEditedPostAttribute('slug') ?? '',
        permalink: ed.getPermalink?.() ?? permalinkFallback,
        featuredImage: media?.source_url ?? '',
      };
    },
    write(key, value) {
      wp().data.dispatch('core/editor').editPost({ meta: { [`_nxseo_${key}`]: value } });
    },
    readExtra() {
      const raw = (select('core/editor').getEditedPostAttribute('meta') ?? {}) as Record<string, unknown>;
      const out: Record<string, string | boolean> = {};
      Object.entries(extraKeys()).forEach(([k, type]) => {
        const v = raw[`_nxseo_${k}`];
        out[k] = type === 'boolean' ? Boolean(v) : v == null ? '' : String(v);
      });
      return out;
    },
    writeExtra(key, value) {
      if (key in extraKeys()) wp().data.dispatch('core/editor').editPost({ meta: { [`_nxseo_${key}`]: value } });
    },
    subscribe(cb) {
      let last = '';
      return wp().data.subscribe(() => {
        const ed = select('core/editor');
        const sig = JSON.stringify([ed.getEditedPostAttribute('meta'), ed.getEditedPostAttribute('title'), ed.getEditedPostAttribute('excerpt'), ed.getEditedPostAttribute('featured_media'), ed.getEditedPostSlug?.()]) + (ed.getEditedPostContent?.()?.length ?? 0);
        if (sig !== last) {
          last = sig;
          cb();
        }
      });
    },
  };
}

/** Classic editor adapter: values live in hidden inputs submitted with the post form. */
export function classicAdapter(permalink: string): Adapter {
  const field = (k: string) => document.getElementById(`nxseo-field-${k}`) as HTMLInputElement | null;
  const content = (): string => {
    const tiny = (window as unknown as { tinymce?: { get: (id: string) => { isHidden: () => boolean; getContent: () => string } | null } }).tinymce;
    const ed = tiny?.get('content');
    if (ed && !ed.isHidden()) return ed.getContent();
    return (document.getElementById('content') as HTMLTextAreaElement | null)?.value ?? '';
  };
  return {
    read() {
      const meta = {} as Record<string, unknown>;
      META_KEYS.forEach((k) => {
        const v = field(k)?.value ?? '';
        meta[k] = BOOL_KEYS.has(k) ? v === '1' : v;
      });
      const thumb = document.querySelector<HTMLImageElement>('#postimagediv img');
      return {
        meta: meta as unknown as SeoMeta,
        content: content(),
        postTitle: (document.getElementById('title') as HTMLInputElement | null)?.value ?? '',
        excerpt: (document.getElementById('excerpt') as HTMLTextAreaElement | null)?.value ?? '',
        slug: (document.getElementById('editable-post-name-full')?.textContent ?? (document.getElementById('post_name') as HTMLInputElement | null)?.value ?? '').trim(),
        permalink: (document.querySelector<HTMLAnchorElement>('#sample-permalink a')?.href) || permalink,
        featuredImage: thumb?.src ?? '',
      };
    },
    write(key, value) {
      const el = field(key);
      if (el) {
        el.value = typeof value === 'boolean' ? (value ? '1' : '') : String(value);
        el.dispatchEvent(new Event('change', { bubbles: true }));
      }
    },
    readExtra() {
      const out: Record<string, string | boolean> = {};
      Object.entries(extraKeys()).forEach(([k, type]) => {
        const v = field(k)?.value ?? '';
        out[k] = type === 'boolean' ? v === '1' : v;
      });
      return out;
    },
    writeExtra(key, value) {
      const el = key in extraKeys() ? field(key) : null;
      if (el) {
        el.value = typeof value === 'boolean' ? (value ? '1' : '') : String(value);
        el.dispatchEvent(new Event('change', { bubbles: true }));
      }
    },
    subscribe(cb) {
      let last = '';
      const tick = () => {
        const snap = JSON.stringify(this.read());
        if (snap !== last) {
          last = snap;
          cb();
        }
      };
      const timer = window.setInterval(tick, 1500);
      document.addEventListener('input', tick);
      return () => {
        window.clearInterval(timer);
        document.removeEventListener('input', tick);
      };
    },
  };
}
