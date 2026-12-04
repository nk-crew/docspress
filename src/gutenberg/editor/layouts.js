import { InspectorControls, useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import {
  PanelBody,
  ToggleControl,
  __experimentalToggleGroupControl as ToggleGroupControl,
  __experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import articleNavigationView from '../blocks/article-navigation/view.json';
import documentationSidebarView from '../blocks/documentation-sidebar/view.json';
import sidebarView from '../blocks/sidebar/view.json';
import switcherView from '../blocks/documentation-switcher/view.json';
import helpCenterView from '../blocks/help-center/view.json';
import helpCenter from '../blocks/help-center/block.json';

import {
  BreadcrumbsEdit,
  ChildArticlesEdit,
  CopyPageEdit,
  FeedbackEdit,
  PrevNextEdit,
  TableOfContentsEdit,
  UpdatedDateEdit,
  usePreviewHeadings,
} from './article';
import {
  docExcerpt,
  docParent,
  docTitle,
  editorSettings,
  navigationTitle,
  plainText,
  usePreviewDoc,
} from './data';
import {
  Part,
  PreviewContent,
  PreviewIcon,
  PreviewLink,
  Sample,
  Setting,
  ViewElement,
} from './elements';
import {
  CollectionsIndexEdit,
  DocsTitleEdit,
  DocumentationIndexEdit,
  SearchEdit,
  SearchResultsEdit,
} from './indexes';

const sidebarTemplate = [
  ['docspress/documentation-switcher'],
  ['docspress/search', { compact: true }],
  ['docspress/article-navigation'],
];

function Switcher({ preview, where = 'side' }) {
  const { documentation, loading, roots } = preview;
  const {
    tag: Tag,
    singleTag: SingleTag,
    className,
    currentClassName,
    menuClassName,
  } = switcherView;

  if (documentation && documentation.id === editorSettings.singleDocumentationId) {
    return null;
  }

  const title = documentation ? docTitle(documentation) : __('Documentation', '@@text_domain');
  const label = <Sample loading={loading && !documentation}>{title}</Sample>;

  if (roots.length < 2) {
    return (
      <SingleTag className={className}>
        <PreviewLink className={currentClassName} href={documentation?.link}>
          {label}
        </PreviewLink>
      </SingleTag>
    );
  }

  return (
    <Tag className={className} data-where={where}>
      <summary
        // translators: %s: documentation name.
        aria-label={sprintf(__('%s, switch documentation', '@@text_domain'), title)}
        aria-disabled="true"
        tabIndex={-1}
        onClick={(event) => event.preventDefault()}
      >
        {label}
        <PreviewIcon name="updown" size={14} />
      </summary>
      <div className={menuClassName}>
        {roots.map((root) => {
          const current = root.id === documentation?.id;
          const excerpt = docExcerpt(root);
          return (
            <PreviewLink key={root.id} href={root.link} aria-current={current || undefined}>
              <b>{docTitle(root)}</b>
              {current && <PreviewIcon name="check" />}
              {excerpt && <small>{excerpt}</small>}
            </PreviewLink>
          );
        })}
        <hr />
        <PreviewLink className="is-all" href="#">
          {__('All documentation', '@@text_domain')}
        </PreviewLink>
      </div>
    </Tag>
  );
}

export function DocumentationSwitcherEdit({ context, bare = false }) {
  const preview = usePreviewDoc(context);
  const switcher = <Switcher preview={preview} />;
  return bare ? switcher : <Part>{switcher}</Part>;
}

function navigationGroups({ groups, docs, documentation }) {
  if (groups) {
    return groups;
  }

  if (documentation) {
    return docs
      .filter((doc) => docParent(doc) === documentation.id)
      .map((collection) => ({
        collection: collection.id,
        title: navigationTitle(collection),
        url: collection.link,
        items: docs
          .filter((doc) => docParent(doc) === collection.id)
          .map((doc) => ({ id: doc.id, title: navigationTitle(doc), url: doc.link })),
      }));
  }

  return [
    {
      collection: 'sample',
      title: __('Getting started', '@@text_domain'),
      items: [
        { id: 'intro', title: __('Introduction', '@@text_domain'), url: '#' },
        { id: 'setup', title: __('Set up your first project', '@@text_domain'), url: '#' },
      ],
    },
  ];
}

function ArticleNavigation({ preview, linkCollections = true }) {
  const { documentation, docId, loading } = preview;
  const groups = navigationGroups(preview);
  const label =
    documentation && documentation.id !== editorSettings.singleDocumentationId
      ? // translators: %s: documentation name.
        sprintf(__('%s docs', '@@text_domain'), docTitle(documentation))
      : __('Documentation', '@@text_domain');

  return (
    <ViewElement view={articleNavigationView} aria-label={label}>
      {!groups.length && <span>{__('No articles yet.', '@@text_domain')}</span>}
      {groups.map((group, index) => {
        const heading = <Sample loading={loading}>{plainText(group.title)}</Sample>;
        return (
          <div
            className="docspress-nav-group"
            key={group.collection || group.items[0]?.id || index}
          >
            {group.title && (
              <h2 data-docspress-nav-label="">
                {linkCollections && group.url ? (
                  <PreviewLink href={group.url}>{heading}</PreviewLink>
                ) : (
                  heading
                )}
              </h2>
            )}
            {Boolean(group.items.length) && (
              <ul>
                {group.items.map((item) => (
                  <li key={item.id}>
                    <PreviewLink
                      href={item.url}
                      aria-current={item.kind !== 'link' && item.id === docId ? 'page' : undefined}
                    >
                      <Sample loading={loading}>{plainText(item.title)}</Sample>
                      {item.external && (
                        <span className="docspress-ext">
                          <PreviewIcon name="external" size={12} />
                        </span>
                      )}
                    </PreviewLink>
                  </li>
                ))}
              </ul>
            )}
          </div>
        );
      })}
    </ViewElement>
  );
}

export function ArticleNavigationEdit({ attributes = {}, context, setAttributes, bare = false }) {
  const preview = usePreviewDoc(context);
  const { linkCollections = true } = attributes;
  const navigation = <ArticleNavigation preview={preview} linkCollections={linkCollections} />;

  if (bare) {
    return navigation;
  }

  return (
    <Part
      controls={
        <Setting
          label={__('Link collection headings', '@@text_domain')}
          help={__(
            'Turn off to show collection headings as plain text. Article links stay available.',
            '@@text_domain'
          )}
          checked={linkCollections}
          onChange={(value) => setAttributes({ linkCollections: value })}
        />
      }
    >
      {navigation}
    </Part>
  );
}

function SideClose() {
  return (
    <button
      type="button"
      className="docspress-iconbtn docspress-side-close"
      aria-label={__('Close navigation', '@@text_domain')}
      disabled
    >
      <PreviewIcon name="close" size={20} />
    </button>
  );
}

function SidebarBar({ preview, id, hasSwitcher = true, hasSearch = true }) {
  const showSwitcher =
    hasSwitcher &&
    (!preview.documentation || preview.documentation.id !== editorSettings.singleDocumentationId);

  return (
    <div className="docspress-bar">
      <button
        type="button"
        className="docspress-menubtn"
        aria-controls={id}
        aria-expanded="false"
        disabled
      >
        <PreviewIcon name="menu" size={18} />
        {__('Menu', '@@text_domain')}
      </button>
      {showSwitcher && (
        <>
          <span className="docspress-bar-sep" aria-hidden="true" />
          <Switcher preview={preview} where="bar" />
        </>
      )}
      {hasSearch && editorSettings.searchMode !== false && (
        <button
          type="button"
          className="docspress-iconbtn docspress-bar-search"
          aria-controls={id}
          aria-label={__('Search the docs', '@@text_domain')}
          disabled
        >
          <PreviewIcon name="search" size={18} />
        </button>
      )}
    </div>
  );
}

function DocumentationSide({ context, preview, id }) {
  const isTitleless =
    preview.documentation && preview.documentation.id === editorSettings.singleDocumentationId;

  return (
    <div className="docspress-side" id={id} data-docspress-sidebar={preview.documentation?.id || 0}>
      <div className={isTitleless ? 'docspress-side-head is-titleless' : 'docspress-side-head'}>
        <Switcher preview={preview} />
        <SideClose />
      </div>
      <SearchEdit context={context} attributes={{ compact: true }} bare />
      <ArticleNavigation preview={preview} />
    </div>
  );
}

export function DocumentationSidebarEdit({ context }) {
  const preview = usePreviewDoc(context);
  const id = useId();
  return (
    <Part>
      <ViewElement view={documentationSidebarView}>
        <SidebarBar preview={preview} id={id} />
        <DocumentationSide context={context} preview={preview} id={id} />
      </ViewElement>
    </Part>
  );
}

export function SidebarEdit({ clientId, context }) {
  const preview = usePreviewDoc(context);
  const id = useId();
  const blockProps = useBlockProps({ className: 'docspress-part' });
  const innerBlocksProps = useInnerBlocksProps(
    {
      className: 'docspress-side',
      id,
      'data-docspress-sidebar': preview.documentation?.id || 0,
      'data-docspress-editor-sidebar': '',
    },
    { template: sidebarTemplate }
  );
  const { hasSwitcher, hasSearch } = useSelect(
    (select) => {
      const blocks = select('core/block-editor').getBlocks(clientId);
      return {
        hasSwitcher: blocks.some(({ name }) => name === 'docspress/documentation-switcher'),
        hasSearch: blocks.some(({ name }) => name === 'docspress/search'),
      };
    },
    [clientId]
  );
  const { children, ...innerProps } = innerBlocksProps;

  return (
    <div {...blockProps}>
      <ViewElement view={sidebarView}>
        <SidebarBar preview={preview} id={id} hasSwitcher={hasSwitcher} hasSearch={hasSearch} />
        <div {...innerProps}>
          <div className="docspress-side-head is-titleless">
            <SideClose />
          </div>
          {children}
        </div>
      </ViewElement>
    </div>
  );
}

const layoutDefaults = Object.fromEntries(
  Object.entries(helpCenter.attributes).map(([name, attribute]) => [name, attribute.default])
);

function HelpCenterControls({ attributes, setAttributes }) {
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
  );
}

function HelpCenterMain({ context, preview, attributes, view }) {
  if (view === 'home') {
    return (
      <div className="docspress-home">
        <DocsTitleEdit context={context} bare />
        <SearchEdit context={context} bare />
        <DocumentationIndexEdit context={context} bare />
      </div>
    );
  }

  if (view === 'search') {
    return <SearchResultsEdit context={context} bare />;
  }

  const { docId, documentation, post, title, content, loading } = preview;
  const displayRecord = view === 'documentation' ? documentation : post;
  const excerpt = docExcerpt(displayRecord);
  const isArticle = view === 'article';
  const Tag = isArticle ? 'article' : 'div';
  const displayTitle = !isArticle && !docId && documentation ? docTitle(documentation) : title;

  return (
    <Tag className={isArticle ? 'docspress-article' : 'docspress-documentation-home'}>
      {attributes.showBreadcrumbs && <BreadcrumbsEdit context={context} bare />}
      <h1 className="docspress-title">
        <Sample loading={loading && !displayRecord}>{displayTitle}</Sample>
      </h1>
      {excerpt && <p className="docspress-lead">{excerpt}</p>}
      {isArticle && (
        <>
          <div className="docspress-info">
            <UpdatedDateEdit context={context} bare />
            {attributes.showCopyPage && <CopyPageEdit context={context} bare />}
          </div>
          {attributes.toc && (
            <TableOfContentsEdit attributes={{ collapsible: true }} context={context} bare />
          )}
        </>
      )}
      {(isArticle || content) && (
        <div className="docspress-content entry-content">
          <PreviewContent
            content={content}
            baseUrl={post?.link}
            fallback={
              !docId && (
                <p>
                  <Sample loading={loading}>{__('Article content', '@@text_domain')}</Sample>
                </p>
              )
            }
          />
          {isArticle && <ChildArticlesEdit context={context} bare />}
        </div>
      )}
      {!isArticle && <CollectionsIndexEdit context={context} bare />}
      {isArticle && (attributes.showFeedback || attributes.showPrevNext) && (
        <div className="docspress-end">
          {attributes.showFeedback && <FeedbackEdit context={context} bare />}
          {attributes.showPrevNext && <PrevNextEdit context={context} bare />}
        </div>
      )}
    </Tag>
  );
}

function HelpCenterLayout({ attributes = layoutDefaults, context, controls, forcedView }) {
  const preview = usePreviewDoc(context);
  const id = useId();
  const view = forcedView || preview.view;
  const headings = usePreviewHeadings(preview);
  const showToc = view === 'article' && attributes.toc && headings.length >= 2;
  const hasSidebar =
    view !== 'home' && (!preview.docId || preview.loading || Boolean(preview.documentation));
  const columns = `${hasSidebar && attributes.sidebar ? 'side-' : ''}main${showToc ? '-toc' : ''}`;
  const { tag: Tag, className, bodyClassName, mainClassName } = helpCenterView;
  const blockProps = useBlockProps({ className });

  return (
    <Tag
      {...blockProps}
      data-view={view}
      data-sidebar={attributes.sidebar ? 'on' : 'off'}
      data-toc={attributes.toc ? 'on' : 'off'}
      data-width={attributes.contentWidth}
    >
      {controls}
      <div className={bodyClassName} data-cols={columns}>
        {hasSidebar && <DocumentationSide context={context} preview={preview} id={id} />}
        <div className={mainClassName}>
          {hasSidebar && <SidebarBar preview={preview} id={id} />}
          <HelpCenterMain view={view} context={context} preview={preview} attributes={attributes} />
        </div>
        {showToc && (
          <TableOfContentsEdit attributes={{ collapsible: false }} context={context} bare />
        )}
      </div>
    </Tag>
  );
}

export function HelpCenterEdit({ attributes, context, setAttributes }) {
  return (
    <HelpCenterLayout
      attributes={attributes}
      context={context}
      controls={<HelpCenterControls attributes={attributes} setAttributes={setAttributes} />}
    />
  );
}

export function ArchiveEdit({ context }) {
  return <HelpCenterLayout context={context} forcedView="home" />;
}

export function SingleEdit({ context }) {
  return <HelpCenterLayout context={context} />;
}
