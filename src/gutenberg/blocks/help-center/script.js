import { registerBlockType } from '@wordpress/blocks';
import {
  InnerBlocks,
  InspectorControls,
  useBlockProps,
  useInnerBlocksProps,
} from '@wordpress/block-editor';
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

import {
  arrowLeft,
  calendar,
  chevronUpDown,
  copy,
  filter,
  grid,
  heading,
  help as helpIcon,
  layout,
  levelUp,
  listView,
  navigation,
  pages,
  postList,
  search as searchIcon,
  sidebar as sidebarIcon,
  thumbsUp,
  title,
} from '@wordpress/icons';

import articleNavigation from '../article-navigation/block.json';
import documentationSidebar from '../documentation-sidebar/block.json';
import documentationSwitcher from '../documentation-switcher/block.json';
import documentationTitle from '../documentation-title/block.json';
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
import sidebar from '../sidebar/block.json';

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
        skipBlockSupportAttributes
        urlQueryArgs={{ docspress_preview: view }}
        EmptyResponsePlaceholder={EmptyPreview}
      />
    </Disabled>
  );
}

function HelpCenterEdit({ attributes, setAttributes }) {
  const blockProps = useBlockProps({ className: 'docspress-part' });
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

const settings = {
  [tableOfContents.name]: {
    key: 'collapsible',
    label: __('Collapsible', '@@text_domain'),
    help: __(
      'A closed “On this page” list for narrow screens. It hides where a table of contents shows beside the article.',
      '@@text_domain'
    ),
  },
  [articleNavigation.name]: {
    key: 'linkCollections',
    label: __('Link collection headings', '@@text_domain'),
    help: __(
      'Turn off to show collection headings as plain text. Article links stay available.',
      '@@text_domain'
    ),
  },
  [search.name]: {
    key: 'compact',
    label: __('Compact search', '@@text_domain'),
  },
};

function PartEdit({ name, attributes, setAttributes }) {
  const setting = settings[name];

  return (
    <div {...useBlockProps({ className: 'docspress-part' })}>
      {setting && (
        <InspectorControls>
          <PanelBody title={__('Settings', '@@text_domain')}>
            <ToggleControl
              __nextHasNoMarginBottom
              label={setting.label}
              help={setting.help}
              checked={attributes[setting.key]}
              onChange={(value) => setAttributes({ [setting.key]: value })}
            />
          </PanelBody>
        </InspectorControls>
      )}
      <Preview name={name} attributes={attributes} />
    </div>
  );
}

const sidebarTemplate = [
  [documentationSwitcher.name],
  [search.name, { compact: true }],
  [articleNavigation.name],
];

function SidebarEdit() {
  const blockProps = useBlockProps();
  const innerBlocksProps = useInnerBlocksProps(blockProps, { template: sidebarTemplate });
  return <div {...innerBlocksProps} />;
}

registerBlockType(helpCenter.name, {
  icon: helpIcon,
  edit: HelpCenterEdit,
  save: () => null,
});

registerBlockType(sidebar.name, {
  icon: sidebarIcon,
  edit: SidebarEdit,
  save: () => <InnerBlocks.Content />,
});

[
  [documentationSidebar, layout],
  [articleNavigation, navigation],
  [documentationSwitcher, chevronUpDown],
  [documentationTitle, title],
  [breadcrumbs, levelUp],
  [tableOfContents, listView],
  [copyPage, copy],
  [feedback, thumbsUp],
  [prevNext, arrowLeft],
  [collectionsIndex, grid],
  [search, searchIcon],
  [documentationIndex, pages],
  [docsTitle, heading],
  [updatedDate, calendar],
  [childArticles, postList],
  [searchResults, filter],
].forEach(([metadata, icon]) => {
  registerBlockType(metadata.name, {
    icon,
    edit: PartEdit,
    save: () => null,
  });
});
