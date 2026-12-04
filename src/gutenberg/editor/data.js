import {
  store as coreStore,
  useEntityProp,
  useEntityRecord,
  useEntityRecords,
} from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';

export const editorSettings = window.docspressBlockEditor || {};

const docsQuery = {
  per_page: -1,
  orderby: 'menu_order',
  order: 'asc',
  _fields: 'id,parent,slug,title,link,meta,menu_order,date,docs_category,docspress_structure',
  ...(editorSettings.canEditDocs && { status: ['publish', 'private'] }),
};

const noRecords = [];
const currentStructureQuery = { context: 'edit', _fields: 'id,docspress_structure' };

export function useDocs() {
  const { records, hasResolved } = useEntityRecords('postType', 'docs', docsQuery);
  const docs = useMemo(
    () =>
      records
        ? [...records].sort(
            (a, b) =>
              a.menu_order - b.menu_order ||
              (b.date || '').localeCompare(a.date || '') ||
              a.id - b.id
          )
        : noRecords,
    [records]
  );
  return { docs, loading: !hasResolved };
}

export function useDocCategories() {
  const { records, hasResolved } = useEntityRecords('taxonomy', 'docs_category', {
    per_page: -1,
    hide_empty: false,
  });
  return { categories: records || noRecords, loading: !hasResolved };
}

export function plainText(value) {
  return decodeEntities(
    (typeof value === 'string' ? value : value?.rendered || '').replace(/<[^>]*>/g, '')
  );
}

export function docTitle(post) {
  return plainText(post?.title) || __('Title', '@@text_domain');
}

export function navigationTitle(post) {
  return post?.meta?.nav_title || docTitle(post);
}

export function docParent(post) {
  return post?.docspress_structure?.parent ?? post?.parent ?? 0;
}

export function isDocumentation(post) {
  return !docParent(post) && !post.docspress_structure?.shared;
}

export function docExcerpt(post) {
  return plainText(post?.docspress_structure?.excerpt);
}

export function usePreviewContext(context = {}) {
  const { postId, postType, query = {} } = context;
  const { id, type, slug } = useSelect((select) => {
    const editor = select('core/editor');
    return {
      id: editor?.getCurrentPostId(),
      type: editor?.getCurrentPostType(),
      slug: editor?.getCurrentPost()?.slug,
    };
  }, []);

  const template = slug || (typeof id === 'string' ? id.split('//').pop() : '');
  const contextualType = postType || type;
  const docId = contextualType === 'docs' ? Number(postId || id) || undefined : undefined;
  let view = 'article';

  if (!docId) {
    if (template === 'archive-docs') view = 'home';
    if (template === 'search-docs') view = 'search';
    if (template === 'docs-documentation') view = 'documentation';
  }

  return { docId, view, query };
}

export function usePreviewDoc(context = {}) {
  const { docId, view, query } = usePreviewContext(context);
  const { record: post, hasResolved } = useEntityRecord('postType', 'docs', docId, {
    enabled: Boolean(docId),
  });
  const [title] = useEntityProp('postType', 'docs', 'title', docId);
  const [content] = useEntityProp('postType', 'docs', 'content', docId);
  const [parent] = useEntityProp('postType', 'docs', 'parent', docId);
  const { docs, loading } = useDocs();
  const byId = new Map(docs.map((doc) => [doc.id, doc]));
  const indexedPost = byId.get(docId);
  const isIndexedStatus = post?.status === 'publish' || post?.status === 'private';
  const needsStructure = Boolean(
    editorSettings.canEditDocs && post && !indexedPost && (!isIndexedStatus || !loading)
  );
  const { structure, loadingStructure } = useSelect(
    (select) => {
      if (!needsStructure) {
        return { loadingStructure: false };
      }

      const store = select(coreStore);
      const args = ['postType', 'docs', docId, currentStructureQuery];
      return {
        structure: store.getEntityRecord(...args)?.docspress_structure,
        loadingStructure: !store.hasFinishedResolution('getEntityRecord', args),
      };
    },
    [docId, needsStructure]
  );
  const postStructure = indexedPost?.docspress_structure ?? structure;
  const selected = editorSettings.singleDocumentationId;
  const roots = docs.filter(isDocumentation);
  let documentation = view === 'home' ? null : roots.find((doc) => doc.id === selected) || roots[0];
  let collection = null;

  if (post) {
    let ancestor = {
      ...post,
      parent,
      title: title ?? post.title,
      docspress_structure: parent === post.parent ? postStructure : null,
    };
    const seen = new Set([ancestor.id]);

    while (docParent(ancestor) && byId.has(docParent(ancestor)) && !seen.has(docParent(ancestor))) {
      collection = ancestor;
      ancestor = byId.get(docParent(ancestor));
      seen.add(ancestor.id);
    }

    if (isDocumentation(ancestor) && (postStructure || (!loading && !loadingStructure))) {
      documentation = ancestor;
    } else if (postStructure?.shared) {
      documentation = roots.find((doc) =>
        doc.docspress_structure?.groups?.some(({ items }) =>
          items.some((item) => item.id === docId)
        )
      );
      const group = documentation?.docspress_structure?.groups?.find(({ items }) =>
        items.some((item) => item.id === docId)
      );
      collection = byId.get(group?.collection) || null;
    } else {
      documentation = null;
    }
  }

  return {
    docId,
    view: post && documentation?.id === docId ? 'documentation' : view,
    query,
    post: post && { ...post, docspress_structure: postStructure },
    title: plainText(title) || docTitle(post),
    content,
    documentation,
    collection,
    docs,
    roots,
    groups: documentation?.docspress_structure?.groups,
    loading: loading || loadingStructure || (Boolean(docId) && !hasResolved),
  };
}
