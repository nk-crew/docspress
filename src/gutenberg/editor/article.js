import { dateI18n, getDate, getSettings } from '@wordpress/date';
import { createInterpolateElement, Fragment, useId, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import breadcrumbsView from '../blocks/breadcrumbs/view.json';
import pagerView from '../blocks/prev-next/view.json';
import updatedDateView from '../blocks/updated-date/view.json';
import childArticlesView from '../blocks/child-articles/view.json';
import copyView from '../blocks/copy-page/view.json';
import documentationTitleView from '../blocks/documentation-title/view.json';
import feedbackView from '../blocks/feedback/view.json';
import contentsViews from '../blocks/table-of-contents/view.json';

import {
  docParent,
  docTitle,
  editorSettings,
  navigationTitle,
  plainText,
  usePreviewDoc,
} from './data';
import { Part, PreviewIcon, PreviewLink, Sample, Setting, ViewElement } from './elements';

function ArticlePart({ bare, controls, empty, children }) {
  if (bare) {
    return children;
  }

  return <Part controls={controls}>{children || <p className="docspress-empty">{empty}</p>}</Part>;
}

function useBreadcrumbs(context) {
  const { docId, view, documentation, docs, collection, post, loading } = usePreviewDoc(context);
  const documentationLabel = __('Documentation', '@@text_domain');
  const home = { key: 'home', label: editorSettings.docsTitle || documentationLabel, href: '#' };
  const doc = {
    key: 'documentation',
    label: docTitle(documentation),
    href: documentation?.link || '#',
  };
  const single = documentation?.id && documentation.id === editorSettings.singleDocumentationId;

  if (view === 'home') {
    return [];
  }
  if (view === 'documentation') {
    return [
      home,
      {
        key: doc.key,
        label: documentation ? doc.label : <Sample loading={loading}>{documentationLabel}</Sample>,
      },
    ];
  }
  if (view === 'search') {
    return [
      home,
      ...(documentation && !single ? [doc] : []),
      { key: 'search', label: __('Search', '@@text_domain') },
    ];
  }

  const crumbs = [home];
  if (!documentation && !post) {
    crumbs.push({
      key: 'collection',
      label: <Sample loading={loading}>{__('Collection', '@@text_domain')}</Sample>,
      href: '#',
    });
    return crumbs;
  }
  if (documentation && !single) {
    crumbs.push(doc);
  }

  if (collection && collection.id !== docId) {
    const ancestors = new Map(docs.map((entry) => [entry.id, entry]));
    const nested = [];
    const seen = new Set([docId]);
    let parent = ancestors.get(docParent(post));

    while (parent && parent.id !== collection.id && !seen.has(parent.id)) {
      nested.unshift({ key: parent.id, label: docTitle(parent), href: parent.link });
      seen.add(parent.id);
      parent = ancestors.get(docParent(parent));
    }

    crumbs.push(
      { key: collection.id, label: docTitle(collection), href: collection.link },
      ...nested
    );
  } else if (!docId && documentation) {
    crumbs.push({
      key: 'collection',
      label: <Sample loading={loading}>{__('Collection', '@@text_domain')}</Sample>,
      href: '#',
    });
  }
  return crumbs;
}

export function BreadcrumbsEdit({ context, bare }) {
  const crumbs = useBreadcrumbs(context);

  return (
    <ArticlePart bare={bare} empty={__('Breadcrumbs', '@@text_domain')}>
      {crumbs.length > 0 && (
        <ViewElement view={breadcrumbsView} aria-label={__('Breadcrumbs', '@@text_domain')}>
          <ol>
            {crumbs.map(({ key, label, href }, index) => (
              <Fragment key={key}>
                {index > 0 && (
                  <li className="docspress-breadcrumbs-sep" aria-hidden="true">
                    <PreviewIcon name="next" size={12} />
                  </li>
                )}
                <li>
                  {href ? <PreviewLink href={href}>{label}</PreviewLink> : <span>{label}</span>}
                </li>
              </Fragment>
            ))}
          </ol>
        </ViewElement>
      )}
    </ArticlePart>
  );
}

export function DocumentationTitleEdit({ context, bare }) {
  const { documentation, loading } = usePreviewDoc(context);

  const { tag: Tag, className } = documentationTitleView;

  return (
    <ArticlePart bare={bare} empty={__('Documentation title', '@@text_domain')}>
      {(!documentation || documentation.id !== editorSettings.singleDocumentationId) && (
        <Tag className={className}>
          {documentation ? (
            docTitle(documentation)
          ) : (
            <Sample loading={loading}>{__('Title', '@@text_domain')}</Sample>
          )}
        </Tag>
      )}
    </ArticlePart>
  );
}

function contentHeadings(content) {
  const html = typeof content === 'string' ? content : content?.raw ?? content?.rendered;
  if (!html) {
    return [];
  }

  const template = document.createElement('template');
  template.innerHTML = html;
  return Array.from(template.content.querySelectorAll('h2, h3'), (heading, position) => ({
    id: `${heading.id}-${position}`,
    level: heading.tagName === 'H3' ? 3 : 2,
    text: heading.textContent.trim(),
  })).filter((heading) => heading.text);
}

export function usePreviewHeadings({ docId, content, loading }) {
  const actual = useMemo(() => contentHeadings(content), [content]);
  return !docId || (loading && !actual.length)
    ? [
        {
          id: 'overview',
          level: 2,
          text: <Sample loading={loading}>{__('Overview', '@@text_domain')}</Sample>,
        },
        {
          id: 'getting-started',
          level: 3,
          text: <Sample loading={loading}>{__('Getting started', '@@text_domain')}</Sample>,
        },
      ]
    : actual;
}

export function TableOfContentsEdit({ context, attributes = {}, setAttributes, bare }) {
  const preview = usePreviewDoc(context);
  const { view } = preview;
  const { collapsible = false } = attributes;
  const headings = usePreviewHeadings(preview);
  const title = __('On this page', '@@text_domain');
  const {
    tag: Tag,
    className,
    headingTag: Heading,
    icon,
    iconSize,
  } = contentsViews[collapsible ? 'collapsible' : 'aside'];
  const List = contentsViews.listTag;
  const list = (
    <List>
      {headings.map(({ id, level, text }) => (
        <li key={id}>
          <PreviewLink className={contentsViews.headingClassPrefix + level} href="#">
            {text}
          </PreviewLink>
        </li>
      ))}
    </List>
  );
  const controls = !bare && (
    <Setting
      label={__('Collapsible', '@@text_domain')}
      help={__(
        'A closed “On this page” list for narrow screens. It hides where a table of contents shows beside the article.',
        '@@text_domain'
      )}
      checked={collapsible}
      onChange={(value) => setAttributes({ collapsible: value })}
    />
  );

  return (
    <ArticlePart bare={bare} controls={controls} empty={title}>
      {view === 'article' && headings.length >= 2 && (
        <Tag className={className} aria-label={collapsible ? undefined : title}>
          {collapsible ? (
            <Heading tabIndex={-1} aria-disabled="true" onClick={(event) => event.preventDefault()}>
              {title}
              <PreviewIcon name={icon} size={iconSize} />
            </Heading>
          ) : (
            <Heading>
              <PreviewIcon name={icon} size={iconSize} />
              {title}
            </Heading>
          )}
          {list}
        </Tag>
      )}
    </ArticlePart>
  );
}

export function CopyPageEdit({ context, bare }) {
  const { view } = usePreviewDoc(context);
  const { tag: Tag, className, menuTag: Menu, menuClassName, buttonClassName } = copyView;
  const label = __('Copy page', '@@text_domain');

  return (
    <ArticlePart bare={bare} empty={label}>
      {view === 'article' && (
        <Tag className={className}>
          <button type="button" className={buttonClassName} disabled>
            <PreviewIcon name="copy" size={14} />
            <span>{label}</span>
          </button>
          <Menu className={menuClassName}>
            <summary
              className={buttonClassName}
              aria-label={__('More ways to use this page', '@@text_domain')}
              tabIndex={-1}
              aria-disabled="true"
              onClick={(event) => event.preventDefault()}
            >
              <PreviewIcon name="down" size={14} />
            </summary>
          </Menu>
        </Tag>
      )}
    </ArticlePart>
  );
}

export function FeedbackEdit({ context, bare }) {
  const { view } = usePreviewDoc(context);
  const id = useId();
  const { tag: Tag, className, rowClassName, buttonClassName } = feedbackView;
  const label = __('Was this page helpful?', '@@text_domain');

  return (
    <ArticlePart bare={bare} empty={label}>
      {view === 'article' && editorSettings.showFeedback !== false && (
        <Tag className={className}>
          <div className={rowClassName}>
            <h2 className="docspress-meta" id={id}>
              {label}
            </h2>
            <div className="docspress-actions" role="group" aria-labelledby={id}>
              <button type="button" className={buttonClassName} aria-pressed={false} disabled>
                <PreviewIcon name="thumbsUp" />
                <span>{__('Yes', '@@text_domain')}</span>
              </button>
              <button type="button" className={buttonClassName} aria-pressed={false} disabled>
                <PreviewIcon name="thumbsDown" />
                <span>{__('No', '@@text_domain')}</span>
              </button>
            </div>
          </div>
        </Tag>
      )}
    </ArticlePart>
  );
}

function PagerLink({ direction, item }) {
  const previous = direction === 'prev';
  return (
    <PreviewLink href={item.url} className={`is-${direction}`}>
      <span className="docspress-meta">
        {previous && <PreviewIcon name="prev" size={14} />}
        {previous ? __('Previous', '@@text_domain') : __('Next', '@@text_domain')}
        {!previous && <PreviewIcon name="next" size={14} />}
      </span>
      <b>{typeof item.title === 'string' ? plainText(item.title) : item.title}</b>
    </PreviewLink>
  );
}

export function PrevNextEdit({ context, bare }) {
  const { docId, view, groups, loading } = usePreviewDoc(context);
  const readingOrder = new Map();
  groups?.forEach(({ items }) => {
    items.forEach((item) => {
      if (item.kind !== 'link' && !readingOrder.has(item.id)) {
        readingOrder.set(item.id, item);
      }
    });
  });
  const items = [...readingOrder.values()];
  const index = items.findIndex((item) => item.id === docId);
  let previous = index > 0 ? items[index - 1] : null;
  let next = index >= 0 ? items[index + 1] : null;
  if (!docId || (loading && index === -1)) {
    previous = {
      url: '#',
      title: <Sample loading={loading}>{__('Previous article', '@@text_domain')}</Sample>,
    };
    next = {
      url: '#',
      title: <Sample loading={loading}>{__('Next article', '@@text_domain')}</Sample>,
    };
  }
  const label = __('Previous and next', '@@text_domain');

  return (
    <ArticlePart bare={bare} empty={label}>
      {view === 'article' && (previous || next) && (
        <ViewElement view={pagerView} aria-label={label}>
          {previous && <PagerLink direction="prev" item={previous} />}
          {next && <PagerLink direction="next" item={next} />}
        </ViewElement>
      )}
    </ArticlePart>
  );
}

export function UpdatedDateEdit({ context, bare }) {
  const { view, post, loading } = usePreviewDoc(context);
  const label = __('Updated date', '@@text_domain');
  const value = post?.modified;
  const date = value ? (
    <time dateTime={value}>{dateI18n(getSettings().formats.date, getDate(value))}</time>
  ) : (
    <Sample loading={loading}>{__('Date', '@@text_domain')}</Sample>
  );
  /* translators: %s: date the article was last changed. */
  const formatted = __('Updated %s', '@@text_domain').replace('%s', '<date />');

  return (
    <ArticlePart bare={bare} empty={label}>
      {view === 'article' && (
        <ViewElement view={updatedDateView}>
          {createInterpolateElement(formatted, { date })}
        </ViewElement>
      )}
    </ArticlePart>
  );
}

export function ChildArticlesEdit({ context, bare }) {
  const { docId, view, collection, groups, docs, loading } = usePreviewDoc(context);
  const label = __('Articles inside', '@@text_domain');
  const group =
    docId === collection?.id ? groups?.find((entry) => entry.collection === docId) : undefined;
  let children =
    group?.items ??
    docs
      .filter((entry) => docParent(entry) === docId)
      .map((entry) => ({
        id: entry.id,
        kind: 'article',
        title: navigationTitle(entry),
        url: entry.link,
      }));

  if (!docId || (loading && !children.length)) {
    children = [
      {
        id: 'article-title',
        title: <Sample loading={loading}>{__('Article title', '@@text_domain')}</Sample>,
        url: '#',
      },
    ];
  }

  return (
    <ArticlePart bare={bare} empty={label}>
      {view === 'article' && children.length > 0 && (
        <ViewElement view={childArticlesView}>
          {children.map(({ id, kind, title, url, external }) => (
            <li key={`${kind}-${id}`}>
              <PreviewLink href={url}>
                {typeof title === 'string' ? plainText(title) : title}
                {external && (
                  <span className="docspress-ext">
                    <PreviewIcon name="external" size={12} />
                  </span>
                )}
              </PreviewLink>
            </li>
          ))}
        </ViewElement>
      )}
    </ArticlePart>
  );
}
