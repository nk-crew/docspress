import { useEntityRecord, useEntityRecords } from '@wordpress/core-data';
import { Fragment } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import collectionsView from '../blocks/collections-index/view.json';
import directoryView from '../blocks/documentation-index/view.json';
import docsTitleView from '../blocks/docs-title/view.json';
import searchResultsView from '../blocks/search-results/view.json';
import searchView from '../blocks/search/view.json';

import {
  docExcerpt,
  docTitle,
  editorSettings,
  isDocumentation,
  plainText,
  useDocCategories,
  useDocs,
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
import { BreadcrumbsEdit } from './article';

function formatArticleCount(count) {
  // translators: %s: number of articles.
  return sprintf(_n('%s article', '%s articles', count, '@@text_domain'), count.toLocaleString());
}

function slugClass({ slug, id }) {
  return slug?.replace(/%[\da-f]{2}/gi, '').replace(/[^\w-]/g, '') || id;
}

function CollectionSample({ loading }) {
  return (
    <ViewElement view={collectionsView}>
      <section>
        <h2>
          <PreviewLink className="docspress-collection-link" href="#">
            <Sample loading={loading}>{__('Collection', '@@text_domain')}</Sample>
          </PreviewLink>
        </h2>
        <ul>
          <li>
            <PreviewLink href="#">
              <Sample loading={loading}>{__('Article title', '@@text_domain')}</Sample>
            </PreviewLink>
          </li>
        </ul>
      </section>
    </ViewElement>
  );
}

function CollectionCards({ documentation, docs, loading }) {
  if (loading || !documentation) {
    return <CollectionSample loading={loading} />;
  }

  const groups = documentation.docspress_structure?.groups || [];

  if (!groups.length) {
    return <p className="docspress-empty">{__('No articles yet.', '@@text_domain')}</p>;
  }

  const byId = new Map(docs.map((doc) => [doc.id, doc]));

  return (
    <ViewElement view={collectionsView}>
      {groups.map(({ collection, title, url, items }) => {
        const collectionDoc = byId.get(collection);
        const excerpt = docExcerpt(collectionDoc);
        const count = items.filter(({ kind }) => kind !== 'link').length;

        return (
          <section key={collection || items[0]?.id}>
            {!!collection && (
              <h2>
                <PreviewLink
                  className="docspress-collection-link"
                  href={collectionDoc?.link || url}
                >
                  {plainText(title) || __('Untitled collection', '@@text_domain')}
                </PreviewLink>
              </h2>
            )}
            {excerpt && <p>{excerpt}</p>}
            {count > 0 && <span className="docspress-meta">{formatArticleCount(count)}</span>}
            {items.length > 0 && (
              <ul>
                {items.map((item) => (
                  <li key={`${item.kind}-${item.id}`}>
                    <PreviewLink href={item.url}>
                      {plainText(item.title)}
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
          </section>
        );
      })}
    </ViewElement>
  );
}

export function CollectionsIndexEdit({ context, documentation, bare = false }) {
  const preview = usePreviewDoc(context);
  const cards = (
    <CollectionCards
      documentation={documentation || preview.documentation}
      docs={preview.docs}
      loading={preview.loading}
    />
  );
  return bare ? cards : <Part>{cards}</Part>;
}

function DocumentationCard({ doc, loading }) {
  const groups = doc?.docspress_structure?.groups || [];
  const count = new Set(
    groups.flatMap(({ items }) => items.filter(({ kind }) => kind !== 'link').map(({ id }) => id))
  ).size;
  const excerpt = docExcerpt(doc);

  return (
    <li className={`docspress-docs-item${doc ? ` docspress-docs-item-${slugClass(doc)}` : ''}`}>
      <PreviewLink href={doc?.link || '#'}>
        <b>
          {doc ? (
            docTitle(doc)
          ) : (
            <Sample loading={loading}>{__('Documentation title', '@@text_domain')}</Sample>
          )}
        </b>
        {excerpt && <p>{excerpt}</p>}
        <span className="docspress-meta">
          {doc ? (
            formatArticleCount(count)
          ) : (
            <Sample loading={loading}>{formatArticleCount(2)}</Sample>
          )}
        </span>
        <PreviewIcon name="arrowRight" size={20} />
      </PreviewLink>
    </li>
  );
}

function DocumentationDirectory({ roots, categories }) {
  const byId = new Map(categories.map((term) => [term.id, { term, docs: [] }]));
  const ungrouped = { docs: [] };

  roots.forEach((doc) => {
    const group = byId.get(doc.docs_category?.[0]) || ungrouped;
    group.docs.push(doc);
  });

  return [ungrouped, ...byId.values()]
    .filter(({ docs }) => docs.length > 0)
    .map(({ term, docs }) => (
      <Fragment key={term?.id || 0}>
        {term && (
          <h2 className={`docspress-docs-group docspress-docs-group-${slugClass(term)}`}>
            {plainText(term.name)}
          </h2>
        )}
        <ViewElement view={directoryView}>
          {docs.map((doc) => (
            <DocumentationCard key={doc.id} doc={doc} />
          ))}
        </ViewElement>
      </Fragment>
    ));
}

function DocumentationIndex() {
  const { docs, loading } = useDocs();
  const { categories, loading: categoriesLoading } = useDocCategories();
  const singleId = editorSettings.singleDocumentationId;
  const { record: single } = useEntityRecord('postType', 'docs', singleId, {
    enabled: Boolean(singleId),
  });
  const roots = docs.filter(isDocumentation);
  const singleDoc =
    roots.find(({ id }) => id === singleId) || (roots.length === 1 ? roots[0] : null);

  if (singleDoc) {
    return (
      <>
        {single?.content?.rendered && (
          <div className="docspress-content entry-content">
            <PreviewContent content={single.content.rendered} baseUrl={single.link} />
          </div>
        )}
        <CollectionCards documentation={singleDoc} docs={docs} loading={loading} />
      </>
    );
  }

  if (loading || categoriesLoading || !roots.length) {
    return (
      <ViewElement view={directoryView}>
        <DocumentationCard loading={loading || categoriesLoading} />
      </ViewElement>
    );
  }

  return <DocumentationDirectory roots={roots} categories={categories} />;
}

export function DocumentationIndexEdit({ bare = false }) {
  return bare ? (
    <DocumentationIndex />
  ) : (
    <Part>
      <DocumentationIndex />
    </Part>
  );
}

function DocsTitle() {
  const pageId = editorSettings.docsPageId;
  const { record: page } = useEntityRecord('postType', 'page', pageId, {
    enabled: Boolean(pageId),
  });
  const title =
    plainText(editorSettings.docsTitle) ||
    (page ? docTitle(page) : __('Documentation', '@@text_domain'));
  return (
    <>
      <ViewElement view={docsTitleView}>{title}</ViewElement>
      {page?.content?.rendered && (
        <div className="docspress-home-description">
          <PreviewContent content={page.content.rendered} baseUrl={page.link} />
        </div>
      )}
    </>
  );
}

export function DocsTitleEdit({ bare = false }) {
  return bare ? (
    <DocsTitle />
  ) : (
    <Part>
      <DocsTitle />
    </Part>
  );
}

function SearchField({ compact, scoped, term }) {
  const { searchMode } = editorSettings;
  const { tag: Tag, className, largeClassName, buttonClassName } = searchView;
  const label =
    scoped || searchMode === 'docsearch'
      ? __('Search', '@@text_domain')
      : __('Search all docs', '@@text_domain');
  if (searchMode === false) {
    return null;
  }

  return (
    <Tag
      className={[
        className,
        !compact && largeClassName,
        searchMode === 'docsearch' && 'docspress-docsearch',
      ]
        .filter(Boolean)
        .join(' ')}
    >
      <button type="button" className={buttonClassName} disabled>
        <PreviewIcon name="search" size={compact ? 16 : 18} />
        <span>{term || label}</span>
        <kbd className="docspress-kbd" aria-hidden="true">
          <span className="docspress-kbd-ctrl">Ctrl</span>
          <span className="docspress-kbd-cmd">⌘</span>K
        </kbd>
      </button>
    </Tag>
  );
}

export function SearchEdit({ context, attributes = {}, setAttributes, bare = false }) {
  const { docId, documentation, view, query } = usePreviewDoc(context);
  const { compact, requireDocumentation } = attributes;
  const scoped = Boolean(
    documentation ||
      editorSettings.singleDocumentationId ||
      (requireDocumentation && !docId && view !== 'home')
  );
  const field =
    requireDocumentation && !scoped ? (
      <p className="docspress-empty">{__('Shows on documentation pages.', '@@text_domain')}</p>
    ) : (
      <SearchField compact={compact} scoped={scoped} term={query.search} />
    );

  return bare ? (
    field
  ) : (
    <Part
      controls={
        <Setting
          label={__('Compact search', '@@text_domain')}
          checked={compact}
          onChange={(value) => setAttributes({ compact: value })}
        />
      }
    >
      {editorSettings.searchMode === false ? (
        <p className="docspress-empty">{__('Search', '@@text_domain')}</p>
      ) : (
        field
      )}
    </Part>
  );
}

function SearchResultSample({ loading }) {
  return (
    <ul className="docspress-results">
      <li>
        <PreviewLink href="#">
          <b>
            <Sample loading={loading}>{__('Article title', '@@text_domain')}</Sample>
          </b>
          <small>
            <Sample loading={loading}>{__('Article excerpt', '@@text_domain')}</Sample>
          </small>
        </PreviewLink>
      </li>
    </ul>
  );
}

function SearchResults({ context }) {
  const { documentation, query } = usePreviewDoc(context);
  const search = typeof query.search === 'string' ? query.search.trim() : '';
  const term = search || __('Getting started', '@@text_domain');
  const { records, hasResolved } = useEntityRecords(
    'postType',
    'docs',
    {
      search,
      per_page: 10,
      _fields: 'id,title,excerpt,link,docspress_structure',
    },
    { enabled: Boolean(search) }
  );

  let results = <SearchResultSample loading={Boolean(search) && !hasResolved} />;

  if (search && hasResolved) {
    results = records?.length ? (
      <ul className="docspress-results">
        {records.map((post) => {
          const excerpt = plainText(post.docspress_structure?.searchExcerpt ?? post.excerpt);
          return (
            <li key={post.id}>
              <PreviewLink href={post.link}>
                <b>{docTitle(post)}</b>
                {excerpt && <small>{excerpt}</small>}
              </PreviewLink>
            </li>
          );
        })}
      </ul>
    ) : (
      <p className="docspress-empty">
        {
          // translators: %s: search words.
          sprintf(
            __('No articles match “%s”. Try fewer or different words.', '@@text_domain'),
            term
          )
        }
      </p>
    );
  }

  return (
    <ViewElement view={searchResultsView}>
      <BreadcrumbsEdit context={context} bare />
      <h1 className="docspress-title">
        {
          // translators: %s: search words.
          sprintf(__('Search results for “%s”', '@@text_domain'), term)
        }
      </h1>
      {!documentation && <SearchField term={search} />}
      {results}
    </ViewElement>
  );
}

export function SearchResultsEdit({ context, bare = false }) {
  const results = <SearchResults context={context} />;
  return bare ? results : <Part>{results}</Part>;
}
