import React, { useEffect } from 'react';
import '@/styles/fonts.css';
import '@/styles/base.css';
import { api, configureApi } from '@/lib/api';
import { Badge, Button, Field, Input, Select, Textarea } from '@/components/ui/primitives';
import { SwitchRow } from '@/components/ui/radix';
import { editorRegistry } from './registry';
import { blockAdapter, classicAdapter } from './adapters';
import { Panel, type EditorConfig } from './Panel';
import { seoStore, uiStore } from './store';
import { PinnedIcon, ToolbarScore } from './Score';
import { EditDetailsDialog } from './EditDetails';
import { DetailsDialog } from './Details';
import { openSidebar } from './gutenberg';

declare global {
  interface Window {
    rankcraftSeoEditor?: EditorConfig;
  }
}

/* eslint-disable @typescript-eslint/no-explicit-any */
const wpg = (window as any).wp;
const cfg = window.rankcraftSeoEditor;

if (cfg && wpg) {
  configureApi({ restUrl: cfg.restUrl, nonce: cfg.nonce });

  // Public extension API for the editor panel (used by RankCraft SEO Pro; shares this React).
  (window as any).RankCraftSEOEditor = {
    React,
    api,
    registerSection: editorRegistry.registerSection,
    ui: { Badge, Button, Field, Input, Select, SwitchRow, Textarea },
    config: cfg,
    // Live SEO analysis shared by the toolbar, the sidebar and the dialogs (read-only for extensions).
    seo: { get: seoStore.get, subscribe: seoStore.subscribe, refresh: seoStore.refresh },
    openEditDetails: () => uiStore.open('edit'),
  };
  document.dispatchEvent(new CustomEvent('rankcraft-seo-editor:ready'));

  if (cfg.mode === 'block' && wpg.plugins) {
    const adapter = blockAdapter(cfg.permalink);
    // PluginSidebar moved from wp.editPost to wp.editor in WordPress 6.6.
    const PluginSidebar = wpg.editor?.PluginSidebar ?? wpg.editPost?.PluginSidebar;
    const MoreMenuItem = wpg.editor?.PluginSidebarMoreMenuItem ?? wpg.editPost?.PluginSidebarMoreMenuItem;

    function Sidebar() {
      // Start once the editor has loaded the post (the plugin area renders after that).
      useEffect(() => seoStore.start(adapter, (cfg as EditorConfig).postId), []);
      return (
        <>
          {MoreMenuItem && <MoreMenuItem target="rankcraft-seo-sidebar">RankCraft SEO</MoreMenuItem>}
          <PluginSidebar name="rankcraft-seo-sidebar" title="RankCraft SEO" icon={<PinnedIcon />}>
            <Panel cfg={cfg as EditorConfig} adapter={adapter} />
          </PluginSidebar>
          {/* Always mounted (also while the sidebar is closed). */}
          <ToolbarScore />
          <EditDetailsDialog cfg={cfg as EditorConfig} adapter={adapter} />
          <DetailsDialog cfg={cfg as EditorConfig} />
        </>
      );
    }
    (window as any).RankCraftSEOEditor.openSidebar = openSidebar;
    if (PluginSidebar) {
      wpg.plugins.registerPlugin('rankcraft-seo', { render: Sidebar, icon: null });
    }
  } else if (cfg.mode === 'classic') {
    const mount = () => {
      const el = document.getElementById('rankcraft-seo-metabox-root');
      if (!el) return;
      const adapter = classicAdapter(cfg.permalink);
      seoStore.start(adapter, cfg.postId);
      const tree = (
        <>
          <Panel cfg={cfg} adapter={adapter} />
          <DetailsDialog cfg={cfg} />
        </>
      );
      const createRoot = wpg.element?.createRoot ?? (window as any).ReactDOM?.createRoot;
      if (createRoot) {
        createRoot(el).render(tree);
      } else {
        (window as any).ReactDOM.render(tree, el);
      }
    };
    if (wpg.domReady) wpg.domReady(mount);
    else document.addEventListener('DOMContentLoaded', mount);
  }
}
