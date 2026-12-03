import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { Button, DropdownMenu, MenuGroup, MenuItem, Spinner } from '@wordpress/components';

import { category, link as linkIcon, plus, seen, share } from '@wordpress/icons';

import { rowActions } from './actions';
import DocsList from './list';
import { STATUS_LABELS, editLink, fromView, title } from './utils';

function buildRows(data, collectionId) {
  const rows = [];

  data.collections.forEach((c) => {
    const nested = collectionId ? 0 : 1;
    if (!collectionId) {
      rows.push({
        ...c,
        kind: 'collection',
        parent: data.documentation.id,
        level: 0,
      });
    }
    if (!collectionId || collectionId === c.id) {
      c.items.forEach((item) =>
        rows.push({ ...item, kind: item.type, level: item.depth + nested, collection: c.id })
      );
    }
  });

  return rows;
}

export default function DocumentationView({
  documentation,
  single,
  docs,
  data,
  collectionId,
  focus,
  onFocusDone,
  onAction,
  onMove,
  onDragChange,
}) {
  const [selection, setSelection] = useState([]);
  const from = fromView({ view: documentation.id, collection: collectionId });

  useEffect(() => setSelection([]), [documentation.id, collectionId]);

  const all = useMemo(() => (data ? buildRows(data, null) : []), [data]);
  const rows = useMemo(
    () => (data && collectionId ? buildRows(data, collectionId) : all),
    [data, collectionId, all]
  );
  const byId = useMemo(() => new Map(all.map((row) => [row.id, row])), [all]);
  const collection = data && collectionId && data.collections.find((c) => c.id === collectionId);

  const actions = useMemo(
    () =>
      rowActions({
        documentation,
        docs,
        from,
        siblings: (row) =>
          row.kind === 'collection'
            ? all.filter((x) => x.kind === 'collection')
            : all.filter(
                (x) =>
                  x.kind !== 'collection' &&
                  x.collection === row.collection &&
                  x.parent === row.parent &&
                  x.depth === row.depth
              ),
        onAction: (action, args) =>
          onAction(action, {
            ...args,
            onDone: () => {
              setSelection([]);
              if (args.onDone) {
                args.onDone();
              }
            },
          }),
      }),
    [documentation, docs, from, all, onAction]
  );

  const canDrag = (row) => !!row.caps.edit;

  // A row dropped after another lands after that row's children, so the line goes under the last one.
  const lastOf = (target) => {
    let index = rows.indexOf(target);
    while (rows[index + 1] && rows[index + 1].level > target.level) {
      index += 1;
    }
    return rows[index].id;
  };

  const dropFor = (moving, target, after) => {
    if (moving.kind === 'collection') {
      // Anywhere in a collection's block but the top half of its row means after it.
      const block = target.kind === 'collection' ? target : byId.get(target.collection);
      if (!block || block.id === moving.id) {
        return null;
      }
      const before = target === block && !after;
      return {
        parent: documentation.id,
        [before ? 'before' : 'after']: block.id,
        mark: before ? 'before' : 'after',
        markRow: before ? null : lastOf(block),
      };
    }
    if (target.kind === 'collection') {
      return { parent: target.id, position: 'start', mark: 'inside', collection: target.id };
    }
    if (moving.kind !== 'article' && target.depth > 0) {
      return null;
    }
    for (let p = byId.get(target.parent); p; p = byId.get(p.parent)) {
      if (p.id === moving.id) {
        return null;
      }
    }
    return {
      parent: target.parent,
      [after ? 'after' : 'before']: target.id,
      mark: after ? 'after' : 'before',
      markRow: after ? lastOf(target) : null,
      collection: target.collection,
    };
  };

  const hrefFor = (row) => {
    if (row.kind === 'link') {
      return '';
    }
    const editable = row.kind === 'shared' ? row.article_caps.edit : row.caps.edit;
    return editable ? editLink(row.edit_link, from) : '';
  };

  const collections = data ? data.collections : [];
  const addTarget = collection || collections.find((c) => c.caps.edit) || collections[0];
  const documentationHeading = single
    ? __('All articles', '@@text_domain')
    : title(documentation.title);
  const heading = collection ? title(collection.title) : documentationHeading;
  const status = collection?.status || (!single && documentation.status);

  return (
    <div className="docspress-manager-page">
      <div className="docspress-manager-page__header">
        <div className="docspress-manager-page__title">
          <h2>{heading}</h2>
          {STATUS_LABELS[status] ? (
            <span className="docspress-manager-badge">{STATUS_LABELS[status]}</span>
          ) : null}
        </div>
        <div className="docspress-manager-page__actions">
          <Button
            __next40pxDefaultSize
            variant="tertiary"
            icon={seen}
            href={collection ? collection.link : documentation.link}
            target="_blank"
            rel="noopener noreferrer"
          >
            {__('View', '@@text_domain')}
          </Button>
          <DropdownMenu
            icon={plus}
            text={__('Add', '@@text_domain')}
            label={__('Add a collection, shared article or link', '@@text_domain')}
            toggleProps={{ __next40pxDefaultSize: true, variant: 'secondary' }}
            popoverProps={{ placement: 'bottom-end' }}
          >
            {({ onClose }) => (
              <MenuGroup>
                <MenuItem
                  icon={category}
                  onClick={() => {
                    onClose();
                    onAction('new-collection', { documentation });
                  }}
                >
                  {__('Collection', '@@text_domain')}
                </MenuItem>
                <MenuItem
                  icon={share}
                  disabled={!addTarget}
                  onClick={() => {
                    onClose();
                    onAction('add-shared', { collection: addTarget, choose: true });
                  }}
                >
                  {__('Shared article…', '@@text_domain')}
                </MenuItem>
                <MenuItem
                  icon={linkIcon}
                  disabled={!addTarget}
                  onClick={() => {
                    onClose();
                    onAction('add-link', { collection: addTarget, choose: true });
                  }}
                >
                  {__('Link…', '@@text_domain')}
                </MenuItem>
              </MenuGroup>
            )}
          </DropdownMenu>
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            disabled={!addTarget}
            accessibleWhenDisabled
            onClick={() => onAction('new-article', { collection: addTarget, choose: true })}
          >
            {__('New article', '@@text_domain')}
          </Button>
        </div>
      </div>
      <p className="docspress-manager-page__note">
        {__(
          'The order here is the order in the sidebar. Drag a row or use its menu to change it.',
          '@@text_domain'
        )}
      </p>

      {!data ? (
        <div className="docspress-manager-loading">
          <Spinner />
        </div>
      ) : (
        <DocsList
          key={`${documentation.id}-${collectionId}`}
          rows={rows}
          actions={actions}
          hrefFor={hrefFor}
          opensItself={(row) => row.kind === 'link' && row.caps.edit}
          onOpen={(row) => onAction('edit-link', { row })}
          canDrag={canDrag}
          dropFor={dropFor}
          onMove={onMove}
          onDragChange={onDragChange}
          focus={focus}
          onFocusDone={onFocusDone}
          selection={selection}
          onChangeSelection={setSelection}
          // translators: %s - documentation or collection title.
          searchLabel={sprintf(__('Search %s', '@@text_domain'), heading)}
          empty={
            collection ? (
              <div className="docspress-manager-empty">
                <p>{__('No articles in this collection yet.', '@@text_domain')}</p>
              </div>
            ) : (
              <div className="docspress-manager-empty">
                <h3>{__('No collections yet', '@@text_domain')}</h3>
                <p>
                  {__(
                    'A collection is a heading in the sidebar, such as Get started. Articles go under it.',
                    '@@text_domain'
                  )}
                </p>
                <Button
                  __next40pxDefaultSize
                  variant="primary"
                  icon={plus}
                  onClick={() => onAction('new-collection', { documentation })}
                >
                  {__('Add a collection', '@@text_domain')}
                </Button>
              </div>
            )
          }
        />
      )}
    </div>
  );
}
