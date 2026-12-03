import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
  Disabled,
  PanelBody,
  ToggleControl,
  __experimentalToggleGroupControl as ToggleGroupControl,
  __experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import documentationSidebar from '../documentation-sidebar/block.json';
import documentationSwitcher from '../documentation-switcher/block.json';
import breadcrumbs from '../breadcrumbs/block.json';
import tableOfContents from '../table-of-contents/block.json';
import copyPage from '../copy-page/block.json';
import feedback from '../feedback/block.json';
import prevNext from '../prev-next/block.json';
import collectionsIndex from '../collections-index/block.json';
import search from '../search/block.json';
import documentationIndex from '../documentation-index/block.json';
import docsTitle from '../docs-title/block.json';
import updatedDate from '../updated-date/block.json';
import childArticles from '../child-articles/block.json';
import searchResults from '../search-results/block.json';

import helpCenter from './block.json';

function usePreviewView() {
  return useSelect((select) => {
    const editor = select('core/editor');
    const id = editor ? String(editor.getCurrentPostId() || '') : '';

    if (/archive-docs$/.test(id)) {
      return 'home';
    }
    if (/search-docs$/.test(id)) {
      return 'search';
    }
    if (/docs-documentation$/.test(id)) {
      return 'documentation';
    }
    return 'article';
  }, []);
}

function EmptyPreview() {
  return (
    <p className="docspress-editor-empty">{__('Shows on documentation pages.', '@@text_domain')}</p>
  );
}

function Preview({ name, attributes }) {
  const view = usePreviewView();

  return (
    <Disabled>
      <ServerSideRender
        block={name}
        attributes={attributes}
        urlQueryArgs={{ docspress_preview: view }}
        EmptyResponsePlaceholder={EmptyPreview}
      />
    </Disabled>
  );
}

function HelpCenterEdit({ attributes, setAttributes }) {
  const blockProps = useBlockProps();
  const toggle = (key, label, help) => (
    <ToggleControl
      __nextHasNoMarginBottom
      label={label}
      help={help}
      checked={attributes[key]}
      onChange={(value) => setAttributes({ [key]: value })}
    />
  );

  return (
    <div {...blockProps}>
      <InspectorControls>
        <PanelBody title={__('Layout', '@@text_domain')}>
          {toggle(
            'sidebar',
            __('Sidebar', '@@text_domain'),
            __('Documentation switcher, search and the list of articles.', '@@text_domain')
          )}
          {toggle(
            'toc',
            __('Table of contents', '@@text_domain'),
            __('On this page, on wide screens.', '@@text_domain')
          )}
          <ToggleGroupControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            isBlock
            label={__('Content width', '@@text_domain')}
            value={attributes.contentWidth}
            onChange={(value) => setAttributes({ contentWidth: value })}
          >
            <ToggleGroupControlOption value="narrow" label={__('Narrow', '@@text_domain')} />
            <ToggleGroupControlOption value="default" label={__('Default', '@@text_domain')} />
            <ToggleGroupControlOption value="wide" label={__('Wide', '@@text_domain')} />
          </ToggleGroupControl>
        </PanelBody>
        <PanelBody title={__('Elements', '@@text_domain')}>
          {toggle('showBreadcrumbs', __('Breadcrumbs', '@@text_domain'))}
          {toggle('showPrevNext', __('Previous and next links', '@@text_domain'))}
          {toggle('showFeedback', __('Was this page helpful?', '@@text_domain'))}
          {toggle('showCopyPage', __('Copy page button', '@@text_domain'))}
        </PanelBody>
      </InspectorControls>
      <Preview name={helpCenter.name} attributes={attributes} />
    </div>
  );
}

function PartEdit({ name, attributes }) {
  return (
    <div {...useBlockProps()}>
      <Preview name={name} attributes={attributes} />
    </div>
  );
}

function TableOfContentsEdit({ name, attributes, setAttributes }) {
  return (
    <div {...useBlockProps()}>
      <InspectorControls>
        <PanelBody title={__('Settings', '@@text_domain')}>
          <ToggleControl
            __nextHasNoMarginBottom
            label={__('Collapsible', '@@text_domain')}
            help={__(
              'A closed “On this page” list for narrow screens. It hides where a table of contents shows beside the article.',
              '@@text_domain'
            )}
            checked={attributes.collapsible}
            onChange={(value) => setAttributes({ collapsible: value })}
          />
        </PanelBody>
      </InspectorControls>
      <Preview name={name} attributes={attributes} />
    </div>
  );
}

registerBlockType(helpCenter.name, {
  ...helpCenter,
  icon: 'media-document',
  edit: HelpCenterEdit,
  save: () => null,
});

registerBlockType(tableOfContents.name, {
  ...tableOfContents,
  icon: 'media-document',
  edit: TableOfContentsEdit,
  save: () => null,
});

[
  documentationSidebar,
  documentationSwitcher,
  breadcrumbs,
  copyPage,
  feedback,
  prevNext,
  collectionsIndex,
  search,
  documentationIndex,
  docsTitle,
  updatedDate,
  childArticles,
  searchResults,
].forEach((metadata) => {
  registerBlockType(metadata.name, {
    ...metadata,
    icon: 'media-document',
    edit: PartEdit,
    save: () => null,
  });
});
