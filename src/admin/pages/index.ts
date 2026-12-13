import type React from 'react';
import Dashboard from './Dashboard';
import Analyzer from './Analyzer';
import Content from './Content';
import Titles from './Titles';
import Schema from './Schema';
import Sitemap from './Sitemap';
import Images from './Images';
import Settings from './Settings';
import ImportExport from './ImportExport';
import { AISEO } from './ProPages';
import Redirections from './Redirections';
import { LocalSEO, WooCommerceSEO } from './LocalWoo';
import Analytics from './Analytics';
import Modules from './Modules';
import Status from './Status';
import Wizard from './Wizard';

export const pages: Record<string, React.ComponentType> = {
  dashboard: Dashboard,
  analyzer: Analyzer,
  content: Content,
  titles: Titles,
  schema: Schema,
  sitemap: Sitemap,
  redirections: Redirections,
  images: Images,
  local: LocalSEO,
  woocommerce: WooCommerceSEO,
  ai: AISEO,
  analytics: Analytics,
  settings: Settings,
  import: ImportExport,
  modules: Modules,
  status: Status,
  wizard: Wizard,
};
