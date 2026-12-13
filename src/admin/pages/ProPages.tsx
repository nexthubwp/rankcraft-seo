import React from 'react';
import { Bot } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import { PageHeader } from '@/components/common';
import { ProLock } from '@/components/pro';

/*
 * Free renders only the upgrade experience for Pro-only areas.
 * The real implementations ship in RankCraft SEO Pro, which registers its
 * own page components through window.RankCraftSEO.registerPage().
 */

export function AISEO() {
  return (
    <div>
      <PageHeader icon={<Bot />} title={__('AI SEO', 'rankcraft-seo')} description={__('Generate SEO copy with the AI provider of your choice.', 'rankcraft-seo')} />
      <ProLock
        feature="ai"
        icon={<Bot />}
        title={__('AI SEO Assistant', 'rankcraft-seo')}
        description={__('Use your own OpenAI-compatible API key to draft titles, descriptions, FAQs and ALT text. Requests are only sent when you click generate.', 'rankcraft-seo')}
        benefits={[
          __('SEO title and description generation', 'rankcraft-seo'),
          __('Keyword suggestions', 'rankcraft-seo'),
          __('Content optimization tips', 'rankcraft-seo'),
          __('Outlines and heading suggestions', 'rankcraft-seo'),
          __('FAQ and schema generation', 'rankcraft-seo'),
          __('Image ALT generation', 'rankcraft-seo'),
        ]}
      />
    </div>
  );
}

