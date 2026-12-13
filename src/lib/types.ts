export type Tier = 'free' | 'pro';

export interface Feature {
  label: string;
  description: string;
  tier: Tier;
  available: boolean;
}

export interface ProStatus {
  active: boolean;
  connected?: boolean;
  plan?: string;
  status?: string;
  message?: string;
  manage_route?: string;
}

export interface AppPage {
  route: string;
  slug: string;
  label: string;
}

export interface AppData {
  version: string;
  restUrl: string;
  wpRestUrl: string;
  nonce: string;
  adminUrl: string;
  route: string;
  pages: AppPage[];
  features: Record<string, Feature>;
  modules: Record<string, boolean>;
  wizard: { completed?: number; skipped?: number; mode?: string };
  pro: ProStatus | null;
  proInstalled: boolean;
  upgradeUrl: string;
  showUpgrade: boolean;
  woocommerce: boolean;
  siteName: string;
  contentFilters?: Record<string, string>;
  homeUrl: string;
  canManage: boolean;
  user: { name: string; avatar: string; profile: string };
  logoUrl: string;
  helpUrl: string;
}

export type CheckStatus = 'pass' | 'warning' | 'fail';

export interface Check {
  id: string;
  group: string;
  status: CheckStatus;
  weight: number;
  label: string;
  message: string;
}

export interface Analysis {
  score: number;
  rating: 'good' | 'ok' | 'poor';
  checks: Check[];
  summary: { passed: number; warnings: number; failed: number };
  stats: { words: number; internal_links: number; external_links: number; images: number; headings: number; flesch: number; reading_time: number };
  resolved?: { title: string; description: string; url: string };
  target?: { type: string; id?: number; title: string; url: string; edit?: string; keyword: string; seo_title?: string; seo_description?: string };
  analyzed_at?: string;
}

export interface ActivityItem {
  id: number;
  date: string;
  type: string;
  message: string;
  user: string;
}

export interface Issue {
  severity: 'critical' | 'warning' | 'info';
  title: string;
  description: string;
  route?: string;
  link?: string;
}

// Settings shape (mirrors PHP Options::defaults()).
export interface PostTypeSettings { title: string; description: string; noindex: boolean; schema: string; sitemap: boolean; analysis: boolean }
export interface TaxonomySettings { title: string; description: string; noindex: boolean; sitemap: boolean }

export interface Settings {
  general: {
    separator: string; home_title: string; home_description: string; knowledge_type: 'organization' | 'person';
    org_name: string; org_logo: string; person_name: string; social_profiles: string[]; twitter_username: string;
    facebook_app_id: string; default_og_image: string; output_on_conflict: boolean; opengraph: boolean;
    twitter_cards: boolean; twitter_card_type: 'summary' | 'summary_large_image';
  };
  post_types: Record<string, PostTypeSettings>;
  taxonomies: Record<string, TaxonomySettings>;
  archives: {
    author_title: string; author_description: string; author_noindex: boolean; author_disabled: boolean;
    date_title: string; date_noindex: boolean; search_title: string; notfound_title: string;
    noindex_paginated: boolean; noindex_empty_terms: boolean;
    pt_archives: Record<string, { title: string; description: string; noindex: boolean }>;
  };
  robots: { max_snippet: number; max_image_preview: 'none' | 'standard' | 'large'; max_video_preview: number };
  sitemap: { enabled: boolean; include_images: boolean; links_per_sitemap: number; exclude_posts: string; exclude_terms: string; authors: boolean; cache_hours: number };
  robots_txt: { custom: string; include_sitemap: boolean };
  breadcrumbs: { enabled: boolean; separator: string; home_label: string; show_home: boolean; prefix: string; show_current: boolean; search_prefix: string; notfound_label: string };
  webmaster: { google: string; bing: string; yandex: string; baidu: string; pinterest: string };
  roles: { manage_settings: string[]; edit_post_seo: string[] };
  advanced: {
    redirect_attachments: boolean; nofollow_external: boolean; open_external_blank: boolean; remove_shortlink: boolean; remove_rsd: boolean; remove_generator: boolean;
    strip_category_base: boolean; remove_replytocom: boolean; nofollow_image_links: boolean; rss_before: string; rss_after: string;
  };
  performance: { cache_analysis: boolean; analysis_ttl: number };
  images: { auto_alt: boolean; alt_template: string; auto_title: boolean };
  analyzer: { min_words: number; title_min: number; title_max: number; description_min: number; description_max: number };
  modules: Record<string, boolean>;
  redirections: { log_referrer: boolean; max_404_rows: number; ignore_404: string; fallback: 'none' | 'home' | 'custom'; fallback_url: string; auto_post_redirect: boolean };
  local: {
    type: string; name: string; description: string; street: string; city: string; region: string; postal: string; country: string;
    phone: string; email: string; price_range: string; lat: string; lng: string; image: string;
    hours: { day: string; closed: boolean; opens: string; closes: string }[]; same_as: string[]; area_served: string; cuisine: string; menu_url: string;
    contact_page: number; about_page: number;
  };
  woocommerce: { product_schema: boolean; remove_wc_schema: boolean; noindex_cart: boolean; noindex_hidden: boolean };
  analytics: { gsc_property: string; gsc_sitemap_submit: boolean; ga4_id: string; ga4_exclude_admins: boolean; ga4_property: string; ga4_stream: string };
  links: { suggestions: boolean; suggestion_count: number };
  indexnow: { post_types: string[]; auto_submit: boolean };
  llms: { post_types: string[]; limit: number; intro: string };
  buddypress: { member_title: string; group_title: string; noindex_members: boolean; noindex_groups: boolean };
  other: { remove_data_on_uninstall: boolean; show_admin_bar: boolean; show_upgrade_prompts: boolean };
  [key: string]: unknown;
}

export interface SettingsMeta {
  post_types: { name: string; label: string; singular: string; has_archive: boolean }[];
  taxonomies: { name: string; label: string }[];
  roles: { value: string; label: string }[];
  variables: Record<string, string>;
  separators: string[];
  site: { name: string; tagline: string; url: string; public: boolean };
  schema_types: string[];
}

export type DeepPartial<T> = { [K in keyof T]?: T[K] extends object ? (T[K] extends unknown[] ? T[K] : DeepPartial<T[K]>) : T[K] };
