import { useEntityProp, useEntityRecord, useEntityRecords } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';

export const editorSettings = window.docspressBlockEditor || {};

const docsQuery = {
  per_page: -1,
  orderby: 'menu_order',
  order: 'asc',
  _fields: 'id,parent,slug,title,excerpt,link,meta,docs_category,docspress_structure',
};

const noRecords = [];

export function useDocs() {
  const { records, hasResolved } = useEntityRecords('postType', 'docs', docsQuery);
  return { docs: records || noRecords, loading: !hasResolved };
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
  return plainText(post?.excerpt);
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
  const selected = editorSettings.singleDocumentationId;
  const roots = docs.filter(isDocumentation);
  let documentation = view === 'home' ? null : roots.find((doc) => doc.id === selected) || roots[0];
  let collection = null;

  if (post) {
    let ancestor = {
      ...post,
      parent,
      docspress_structure: parent === post.parent ? indexedPost?.docspress_structure : null,
    };
    const seen = new Set([ancestor.id]);

    while (docParent(ancestor) && byId.has(docParent(ancestor)) && !seen.has(docParent(ancestor))) {
      collection = ancestor;
      ancestor = byId.get(docParent(ancestor));
      seen.add(ancestor.id);
    }

    if (isDocumentation(ancestor)) {
      documentation = ancestor;
    } else if (indexedPost?.docspress_structure?.shared) {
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
    post,
    title: plainText(title) || docTitle(post),
    content,
    documentation,
    collection,
    docs,
    roots,
    groups: documentation?.docspress_structure?.groups,
    loading: loading || (Boolean(docId) && !hasResolved),
  };
}
