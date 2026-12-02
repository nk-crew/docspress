import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import {
  Button,
  DropdownMenu,
  MenuGroup,
  MenuItem,
  SearchControl,
  SelectControl,
  Spinner,
} from '@wordpress/components';

import {
  Icon,
  arrowDown,
  arrowUp,
  copy,
  download,
  dragHandle,
  external,
  file,
  link as linkIcon,
  moreHorizontal,
  pencil,
  plus,
  seen,
  share,
  trash,
} from '@wordpress/icons';

import { requestId } from './api';
import { STATUS_LABELS, editLink, formatDate, host, title } from './utils';

const rowTitle = (row) => title(row.title);

function StatusBadge({ status }) {
  return STATUS_LABELS[status] ? (
    <span className="docspress-manager-badge">{STATUS_LABELS[status]}</span>
  ) : null;
}

// Neighbours that share the row's parent, for Move up and Move down.
function siblings(collection, row) {
  return collection.items.filter((x) => x.parent === row.parent && x.depth === row.depth);
}

function RowMenu({ row, product, collection, onAction }) {
  const list = siblings(collection, row);
  const index = list.indexOf(row);
  const canEdit = row.caps.edit;
  const kind = {
    article: __('article', '@@text_domain'),
    shared: __('shared article', '@@text_domain'),
    link: __('link', '@@text_domain'),
  }[row.type];

  return (
    <DropdownMenu
      icon={moreHorizontal}
      // translators: %s - item title.
      label={sprintf(__('Actions for %s', '@@text_domain'), rowTitle(row))}
      toggleProps={{ size: 'small' }}
      popoverProps={{ placement: 'bottom-end' }}
    >
      {({ onClose }) => {
        const run = (action, extra) => () => {
          onClose();
          onAction(action, { row, collection, ...extra });
        };

        return (
          <>
            <MenuGroup>
              {row.type === 'link' ? (
                <MenuItem icon={pencil} onClick={run('edit-link')} disabled={!canEdit}>
                  {__('Edit link', '@@text_domain')}
                </MenuItem>
              ) : (
                <>
                  {(row.type === 'shared' ? row.article_caps.edit : canEdit) ? (
                    <MenuItem icon={pencil} href={editLink(row.edit_link, product.id)}>
                      {row.type === 'shared'
                        ? __('Edit shared article', '@@text_domain')
                        : __('Edit', '@@text_domain')}
                    </MenuItem>
                  ) : null}
                  {row.type === 'shared' ? (
                    <MenuItem icon={pencil} onClick={run('rename-shared')} disabled={!canEdit}>
                      {__('Title in this product…', '@@text_domain')}
                    </MenuItem>
                  ) : null}
                  <MenuItem icon={seen} href={row.link} target="_blank" rel="noopener noreferrer">
                    {__('View on site', '@@text_domain')}
                  </MenuItem>
                </>
              )}
            </MenuGroup>
            <MenuGroup>
              {row.type === 'article' ? (
                <MenuItem icon={file} onClick={run('move-dialog')} disabled={!canEdit}>
                  {__('Move to…', '@@text_domain')}
                </MenuItem>
              ) : null}
              <MenuItem
                icon={arrowUp}
                onClick={run('nudge', { dir: -1 })}
                disabled={!canEdit || index <= 0}
              >
                {__('Move up', '@@text_domain')}
              </MenuItem>
              <MenuItem
                icon={arrowDown}
                onClick={run('nudge', { dir: 1 })}
                disabled={!canEdit || index === list.length - 1}
              >
                {__('Move down', '@@text_domain')}
              </MenuItem>
              {row.type === 'article' && !row.shared ? (
                <MenuItem icon={share} onClick={run('make-shared')} disabled={!canEdit}>
                  {__('Make shared', '@@text_domain')}
                </MenuItem>
              ) : null}
              {row.type === 'article' ? (
                <MenuItem icon={copy} onClick={run('duplicate')} disabled={!canEdit}>
                  {__('Duplicate', '@@text_domain')}
                </MenuItem>
              ) : null}
            </MenuGroup>
            <MenuGroup>
              <MenuItem
                icon={trash}
                isDestructive
                onClick={run('trash')}
                disabled={!row.caps.delete}
              >
                {row.type === 'article'
                  ? __('Move to trash', '@@text_domain')
                  : // translators: 1 - kind of item, 2 - product title.
                    sprintf(
                      __('Remove %1$s from %2$s', '@@text_domain'),
                      kind,
                      title(product.title)
                    )}
              </MenuItem>
            </MenuGroup>
          </>
        );
      }}
    </DropdownMenu>
  );
}

function CollectionMenu({ collection, product, data, onAction }) {
  const index = data.collections.indexOf(collection);

  return (
    <DropdownMenu
      icon={moreHorizontal}
      // translators: %s - collection title.
      label={sprintf(__('Actions for collection %s', '@@text_domain'), title(collection.title))}
      toggleProps={{ size: 'small', className: 'docspress-manager-group__menu' }}
      popoverProps={{ placement: 'bottom-end' }}
    >
      {({ onClose }) => {
        const run = (action, extra) => () => {
          onClose();
          onAction(action, { collection, ...extra });
        };

        return (
          <>
            <MenuGroup>
              {collection.caps.edit ? (
                <MenuItem icon={pencil} href={editLink(collection.edit_link, product.id)}>
                  {__('Edit collection', '@@text_domain')}
                </MenuItem>
              ) : null}
              <MenuItem
                icon={seen}
                href={collection.link}
                target="_blank"
                rel="noopener noreferrer"
              >
                {__('View on site', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
            <MenuGroup>
              <MenuItem
                icon={arrowUp}
                onClick={run('collection-nudge', { dir: -1 })}
                disabled={!collection.caps.edit || index === 0}
              >
                {__('Move up', '@@text_domain')}
              </MenuItem>
              <MenuItem
                icon={arrowDown}
                onClick={run('collection-nudge', { dir: 1 })}
                disabled={!collection.caps.edit || index === data.collections.length - 1}
              >
                {__('Move down', '@@text_domain')}
              </MenuItem>
              <MenuItem
                icon={copy}
                onClick={run('duplicate', { row: collection })}
                disabled={!collection.caps.edit}
              >
                {__('Duplicate', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
            <MenuGroup>
              <MenuItem
                icon={trash}
                isDestructive
                onClick={run('trash', { row: collection })}
                disabled={!collection.caps.delete}
              >
                {__('Move to trash', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
          </>
        );
      }}
    </DropdownMenu>
  );
}

function AddMenu({ collection, onAction, onQuick }) {
  return (
    <DropdownMenu
      icon={plus}
      // translators: %s - collection title.
      label={sprintf(__('Add to %s', '@@text_domain'), title(collection.title))}
      text={__('Add', '@@text_domain')}
      toggleProps={{
        size: 'small',
        variant: 'tertiary',
        className: 'docspress-manager-group__add',
      }}
      popoverProps={{ placement: 'bottom-start' }}
    >
      {({ onClose }) => (
        <MenuGroup>
          <MenuItem
            icon={file}
            onClick={() => {
              onClose();
              onQuick(collection.id);
            }}
          >
            {__('New article', '@@text_domain')}
          </MenuItem>
          <MenuItem
            icon={share}
            onClick={() => {
              onClose();
              onAction('add-shared', { collection });
            }}
          >
            {__('Shared article…', '@@text_domain')}
          </MenuItem>
          <MenuItem
            icon={linkIcon}
            onClick={() => {
              onClose();
              onAction('add-link', { collection });
            }}
          >
            {__('Link…', '@@text_domain')}
          </MenuItem>
        </MenuGroup>
      )}
    </DropdownMenu>
  );
}

function QuickAdd({ collection, onCreate, onCancel }) {
  const [value, setValue] = useState('');
  const [busy, setBusy] = useState(false);
  const request = useRef(requestId());
  const input = useRef();

  const save = () => {
    if (!value.trim() || busy) {
      return;
    }
    setBusy(true);
    onCreate(collection, value, request.current).then((ok) => {
      setBusy(false);
      if (ok) {
        request.current = requestId();
        setValue('');
        // The new row lands above the field; keep the field in view for the next title.
        window.requestAnimationFrame(
          () => input.current && input.current.scrollIntoView({ block: 'nearest' })
        );
      }
    });
  };

  return (
    <tr className="docspress-manager-quick">
      <td />
      <td colSpan={3}>
        <div className="docspress-manager-quick__row">
          <input
            ref={input}
            className="components-text-control__input docspress-manager-quick__input"
            value={value}
            onChange={(event) => {
              // A new title is a new request; only a repeat of the same title reuses the ID.
              request.current = requestId();
              setValue(event.target.value);
            }}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault();
                save();
              } else if (event.key === 'Escape') {
                event.preventDefault();
                onCancel();
              }
            }}
            placeholder={__('Article title, then press Enter', '@@text_domain')}
            aria-label={__('New article title', '@@text_domain')}
            // eslint-disable-next-line jsx-a11y/no-autofocus
            autoFocus
          />
          <Button
            size="compact"
            variant="primary"
            onClick={save}
            isBusy={busy}
            disabled={busy || !value.trim()}
            accessibleWhenDisabled
          >
            {__('Add draft', '@@text_domain')}
          </Button>
          <Button size="compact" variant="tertiary" onClick={onCancel}>
            {__('Done', '@@text_domain')}
          </Button>
        </div>
      </td>
    </tr>
  );
}

function ProductMenu({ product, tree, onAction }) {
  const index = tree.products.indexOf(product);

  return (
    <DropdownMenu
      icon={moreHorizontal}
      // translators: %s - product title.
      label={sprintf(__('Actions for product %s', '@@text_domain'), title(product.title))}
      popoverProps={{ placement: 'bottom-end' }}
    >
      {({ onClose }) => {
        const run = (action, extra) => () => {
          onClose();
          onAction(action, { product, ...extra });
        };

        return (
          <>
            <MenuGroup>
              {product.caps.edit ? (
                <MenuItem icon={pencil} href={editLink(product.edit_link, product.id)}>
                  {__('Edit product page', '@@text_domain')}
                </MenuItem>
              ) : null}
              <MenuItem
                icon={arrowUp}
                onClick={run('product-nudge', { dir: -1 })}
                disabled={!product.caps.edit || index === 0}
              >
                {__('Move up', '@@text_domain')}
              </MenuItem>
              <MenuItem
                icon={arrowDown}
                onClick={run('product-nudge', { dir: 1 })}
                disabled={!product.caps.edit || index === tree.products.length - 1}
              >
                {__('Move down', '@@text_domain')}
              </MenuItem>
              <MenuItem
                icon={copy}
                onClick={run('duplicate', { row: product })}
                disabled={!product.caps.edit}
              >
                {__('Duplicate', '@@text_domain')}
              </MenuItem>
              <MenuItem icon={download} onClick={run('export')}>
                {__('Export as HTML', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
            <MenuGroup>
              <MenuItem
                icon={trash}
                isDestructive
                onClick={run('trash', { row: product })}
                disabled={!product.caps.delete}
              >
                {__('Move to trash', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
          </>
        );
      }}
    </DropdownMenu>
  );
}

export default function ProductView({
  product,
  tree,
  data,
  focus,
  scrollTo,
  onAction,
  onQuickCreate,
  onMove,
  onDragChange,
  onTargetDone,
}) {
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [quick, setQuick] = useState(null);
  const [checked, setChecked] = useState(new Set());
  const drag = useRef(null);
  const listRef = useRef();

  useEffect(() => {
    setChecked(new Set());
    setQuick(null);
    setSearch('');
  }, [product.id]);

  // A focus or scroll target applies once, to the first data that holds it; refreshes do not replay it.
  useEffect(() => {
    if (!data || !listRef.current || (!focus && !scrollTo)) {
      return;
    }

    if (focus) {
      const row =
        listRef.current.querySelector(`[data-row="${focus}"]`) ||
        listRef.current.querySelector(`[data-article="${focus}"]`);
      if (row) {
        row.scrollIntoView({ block: 'center' });
        row.classList.add('is-flash');
        const target = row.querySelector('a, button');
        if (target) {
          target.focus({ preventScroll: true });
        }
      }
    } else if (scrollTo) {
      const group = listRef.current.querySelector(`#docspress-collection-${scrollTo.id}`);
      if (group) {
        group.scrollIntoView({ block: 'start' });
        const add = group.querySelector('button');
        if (add) {
          add.focus({ preventScroll: true });
        }
      }
    }
    onTargetDone();
  }, [data, focus, scrollTo, onTargetDone]);

  const q = search.trim().toLowerCase();
  const matches = (row) =>
    (!q || rowTitle(row).toLowerCase().includes(q)) &&
    (status === 'all' || (row.type !== 'link' && row.status === status));

  const visibleRows = data ? data.collections.flatMap((c) => c.items.filter(matches)) : [];
  const selected = visibleRows.filter((x) => checked.has(x.id));

  // Escape in quick add returns focus to the collection's Add button.
  const cancelQuick = (collectionId) => {
    setQuick(null);
    window.requestAnimationFrame(() => {
      const add =
        listRef.current &&
        listRef.current.querySelector(
          `#docspress-collection-${collectionId} .docspress-manager-group__add`
        );
      if (add) {
        add.focus();
      }
    });
  };

  const toggle = (id) => {
    const next = new Set(checked);
    if (next.has(id)) {
      next.delete(id);
    } else {
      next.add(id);
    }
    setChecked(next);
  };

  // Drag and drop: rows drop before or after another row, or into a collection heading.
  const dragProps = (row, collection) => ({
    draggable: row.caps.edit,
    onDragStart: (event) => {
      drag.current = row;
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', String(row.id));
      event.currentTarget.classList.add('is-dragging');
      onDragChange(row);
    },
    onDragEnd: (event) => {
      event.currentTarget.classList.remove('is-dragging');
      drag.current = null;
      onDragChange(null);
    },
    onDragOver: (event) => {
      const moving = drag.current;
      if (!moving || moving.id === row.id || (moving.type !== 'article' && row.depth > 0)) {
        return;
      }
      event.preventDefault();
      const rect = event.currentTarget.getBoundingClientRect();
      const after = event.clientY > rect.top + rect.height / 2;
      event.currentTarget.classList.toggle('is-drop-after', after);
      event.currentTarget.classList.toggle('is-drop-before', !after);
    },
    onDragLeave: (event) => event.currentTarget.classList.remove('is-drop-after', 'is-drop-before'),
    onDrop: (event) => {
      event.preventDefault();
      const after = event.currentTarget.classList.contains('is-drop-after');
      event.currentTarget.classList.remove('is-drop-after', 'is-drop-before');
      if (drag.current && drag.current.id !== row.id) {
        onMove(drag.current, {
          parent: row.parent,
          [after ? 'after' : 'before']: row.id,
          collection,
        });
      }
    },
  });

  const groupDropProps = (collection) => ({
    onDragOver: (event) => {
      if (drag.current) {
        event.preventDefault();
        event.currentTarget.classList.add('is-drop');
      }
    },
    onDragLeave: (event) => event.currentTarget.classList.remove('is-drop'),
    onDrop: (event) => {
      event.preventDefault();
      event.currentTarget.classList.remove('is-drop');
      if (drag.current) {
        onMove(drag.current, { parent: collection.id, position: 'start', collection });
      }
    },
  });

  const renderRow = (row, collection) => {
    const editable = row.type === 'shared' ? row.article_caps.edit : row.caps.edit;
    let titleEl;
    let sub = null;

    if (row.type === 'link') {
      titleEl = row.caps.edit ? (
        <button
          type="button"
          className="docspress-manager-row__title is-button"
          onClick={() => onAction('edit-link', { row, collection })}
        >
          {rowTitle(row)}
        </button>
      ) : (
        <span className="docspress-manager-row__title">{rowTitle(row)}</span>
      );
      sub = (
        <span className="docspress-manager-row__sub">
          <Icon icon={external} size={14} />
          {host(row.url)}
        </span>
      );
    } else {
      titleEl = editable ? (
        <a className="docspress-manager-row__title" href={editLink(row.edit_link, product.id)}>
          {rowTitle(row)}
        </a>
      ) : (
        <span className="docspress-manager-row__title">{rowTitle(row)}</span>
      );

      if (row.shared) {
        const others = row.also_in.map((x) => title(x.product.title));
        sub = (
          <span className="docspress-manager-row__sub">
            <Icon icon={share} size={14} />
            {others.length
              ? // translators: %s - list of products.
                sprintf(__('Shared · also in %s', '@@text_domain'), [...new Set(others)].join(', '))
              : __('Shared', '@@text_domain')}
          </span>
        );
      }
    }

    return (
      <tr
        key={row.id}
        data-row={row.id}
        data-article={row.article}
        className="docspress-manager-row"
        aria-selected={checked.has(row.id)}
        {...dragProps(row, collection)}
      >
        <td>
          <input
            type="checkbox"
            checked={checked.has(row.id)}
            onChange={() => toggle(row.id)}
            // translators: %s - item title.
            aria-label={sprintf(__('Select %s', '@@text_domain'), rowTitle(row))}
          />
        </td>
        <td>
          <div
            className="docspress-manager-row__cell"
            style={{ paddingInlineStart: `${row.depth * 20}px` }}
          >
            <span
              className="docspress-manager-row__grip"
              aria-hidden="true"
              title={__('Drag to reorder', '@@text_domain')}
            >
              <Icon icon={dragHandle} size={16} />
            </span>
            <div className="docspress-manager-row__text">
              {titleEl}
              {sub}
            </div>
            {row.type !== 'link' ? <StatusBadge status={row.status} /> : null}
          </div>
        </td>
        <td className="docspress-manager-row__date">
          {row.type !== 'link' ? formatDate(row.modified) : ''}
        </td>
        <td className="docspress-manager-row__actions">
          <RowMenu row={row} product={product} collection={collection} onAction={onAction} />
        </td>
      </tr>
    );
  };

  const firstCollection = data && data.collections[0];

  return (
    <div className="docspress-manager-list" ref={listRef}>
      <div className="docspress-manager-list__head">
        <div className="docspress-manager-list__title">
          <h2>{title(product.title)}</h2>
          <StatusBadge status={product.status} />
        </div>
        <div className="docspress-manager-list__actions">
          <Button
            __next40pxDefaultSize
            variant="tertiary"
            icon={seen}
            href={product.link}
            target="_blank"
            rel="noopener noreferrer"
          >
            {__('View', '@@text_domain')}
          </Button>
          <Button
            __next40pxDefaultSize
            variant="secondary"
            icon={plus}
            onClick={() => onAction('new-collection', { product })}
          >
            {__('Collection', '@@text_domain')}
          </Button>
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            disabled={!firstCollection}
            accessibleWhenDisabled
            onClick={() => setQuick(firstCollection.id)}
          >
            {__('New article', '@@text_domain')}
          </Button>
          <ProductMenu product={product} tree={tree} onAction={onAction} />
        </div>
      </div>

      <div className="docspress-manager-toolbar">
        <SearchControl
          __nextHasNoMarginBottom
          value={search}
          onChange={setSearch}
          // translators: %s - product title.
          placeholder={sprintf(__('Search %s', '@@text_domain'), title(product.title))}
          label={__('Search articles', '@@text_domain')}
        />
        <SelectControl
          __next40pxDefaultSize
          __nextHasNoMarginBottom
          label={__('Status', '@@text_domain')}
          hideLabelFromVision
          value={status}
          onChange={setStatus}
          options={[
            { value: 'all', label: __('All statuses', '@@text_domain') },
            { value: 'publish', label: __('Published', '@@text_domain') },
            { value: 'draft', label: __('Draft', '@@text_domain') },
            { value: 'pending', label: __('Pending', '@@text_domain') },
            { value: 'private', label: __('Private', '@@text_domain') },
          ]}
        />
        <span className="docspress-manager-toolbar__hint">
          {__(
            'The order here is the order in the sidebar. Drag a row or use its menu to change it.',
            '@@text_domain'
          )}
        </span>
      </div>

      {selected.length ? (
        <div className="docspress-manager-bulk">
          <span>
            {
              // translators: %d - number of selected items.
              sprintf(
                _n('%d selected', '%d selected', selected.length, '@@text_domain'),
                selected.length
              )
            }
          </span>
          <Button
            size="compact"
            icon={file}
            disabled={!selected.some((x) => x.type === 'article')}
            accessibleWhenDisabled
            onClick={() =>
              onAction('move-dialog', { rows: selected, onDone: () => setChecked(new Set()) })
            }
          >
            {__('Move to…', '@@text_domain')}
          </Button>
          <Button
            size="compact"
            icon={trash}
            onClick={() => {
              onAction('trash', { rows: selected });
              setChecked(new Set());
            }}
          >
            {__('Remove', '@@text_domain')}
          </Button>
          <Button size="compact" onClick={() => setChecked(new Set())}>
            {__('Clear', '@@text_domain')}
          </Button>
        </div>
      ) : null}

      {!data ? (
        <div className="docspress-manager-loading">
          <Spinner />
        </div>
      ) : null}

      {data && !data.collections.length ? (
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
            onClick={() => onAction('new-collection', { product })}
          >
            {__('Add a collection', '@@text_domain')}
          </Button>
        </div>
      ) : null}

      {data && data.collections.length ? (
        <table className="docspress-manager-table">
          <thead>
            <tr>
              <th>
                <input
                  type="checkbox"
                  aria-label={__('Select all', '@@text_domain')}
                  checked={visibleRows.length > 0 && selected.length === visibleRows.length}
                  onChange={(event) =>
                    setChecked(
                      event.target.checked ? new Set(visibleRows.map((x) => x.id)) : new Set()
                    )
                  }
                />
              </th>
              <th>{__('Title', '@@text_domain')}</th>
              <th>{__('Updated', '@@text_domain')}</th>
              <th>
                <span className="screen-reader-text">{__('Actions', '@@text_domain')}</span>
              </th>
            </tr>
          </thead>
          {data.collections.map((collection) => {
            const rows = collection.items.filter(matches);
            return (
              <tbody key={collection.id}>
                <tr
                  className="docspress-manager-group"
                  id={`docspress-collection-${collection.id}`}
                  {...groupDropProps(collection)}
                >
                  <td />
                  <td colSpan={2}>
                    <span className="docspress-manager-group__title">
                      {title(collection.title)}
                    </span>
                    <small>{rows.length}</small>
                    <StatusBadge status={collection.status} />
                    <AddMenu collection={collection} onAction={onAction} onQuick={setQuick} />
                  </td>
                  <td className="docspress-manager-row__actions">
                    <CollectionMenu
                      collection={collection}
                      product={product}
                      data={data}
                      onAction={onAction}
                    />
                  </td>
                </tr>
                {rows.map((row) => renderRow(row, collection))}
                {!rows.length && quick !== collection.id ? (
                  <tr>
                    <td />
                    <td
                      colSpan={3}
                      className="docspress-manager-muted docspress-manager-table__empty"
                    >
                      {q || status !== 'all'
                        ? __('Nothing here matches.', '@@text_domain')
                        : __('Nothing in this collection yet.', '@@text_domain')}
                    </td>
                  </tr>
                ) : null}
                {quick === collection.id ? (
                  <QuickAdd
                    collection={collection}
                    onCreate={onQuickCreate}
                    onCancel={() => cancelQuick(collection.id)}
                  />
                ) : null}
              </tbody>
            );
          })}
        </table>
      ) : null}
    </div>
  );
}
