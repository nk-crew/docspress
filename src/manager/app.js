import { __, _n, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { Button, Modal, SnackbarList, Spinner, TextControl } from '@wordpress/components';

import { Icon, plus, postList } from '@wordpress/icons';

import { api } from './api';
import {
  AddSharedDialog,
  AddToProductDialog,
  ConfirmTrashDialog,
  CreateDialog,
  ExportDialog,
  LinkDialog,
  MoveDialog,
} from './dialogs';
import ProductView from './product-view';
import SharedView from './shared-view';
import Tree from './tree';
import {
  config,
  editLink,
  errorMessage,
  loadExpanded,
  readLocation,
  saveExpanded,
  title,
  writeLocation,
} from './utils';

// One undo notice at a time: a newer one replaces the older, and Ctrl+Z works while it shows.
const UNDO_NOTICE = 'docspress-manager-undo';

function TitleDialog({ row, onClose, onDone }) {
  const [value, setValue] = useState(row.title_in_here || '');
  const [busy, setBusy] = useState(false);

  return (
    <Modal
      title={__('Title in this product', '@@text_domain')}
      onRequestClose={onClose}
      size="medium"
      className="docspress-manager-dialog"
      focusOnMount="firstContentElement"
    >
      <form
        onSubmit={(event) => {
          event.preventDefault();
          setBusy(true);
          onDone(value);
        }}
      >
        <TextControl
          __next40pxDefaultSize
          __nextHasNoMarginBottom
          label={__('Title', '@@text_domain')}
          value={value}
          onChange={setValue}
          placeholder={title(row.article_title)}
          help={__('Leave empty to use the article title.', '@@text_domain')}
        />
        <div className="docspress-manager-dialog__footer">
          <Button __next40pxDefaultSize variant="tertiary" onClick={onClose}>
            {__('Cancel', '@@text_domain')}
          </Button>
          <Button
            __next40pxDefaultSize
            variant="primary"
            type="submit"
            isBusy={busy}
            disabled={busy}
          >
            {__('Save', '@@text_domain')}
          </Button>
        </div>
      </form>
    </Modal>
  );
}

export default function App() {
  const initial = useRef(readLocation()).current;
  const [tree, setTree] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [view, setView] = useState(initial.view);
  const [focus, setFocus] = useState(initial.focus);
  const [scrollTo, setScrollTo] = useState(null);
  const [expanded, setExpanded] = useState(loadExpanded);
  const [productData, setProductData] = useState(null);
  const [sharedList, setSharedList] = useState(null);
  const [dialog, setDialog] = useState(null);
  const [dragging, setDragging] = useState(null);
  const viewRef = useRef(view);
  viewRef.current = view;
  const lastUndo = useRef(null);
  const undoVisible = useRef(false);

  const { createSuccessNotice, createErrorNotice, removeNotice } = useDispatch(noticesStore);
  const snackbars = useSelect(
    (select) =>
      select(noticesStore)
        .getNotices()
        .filter((n) => n.type === 'snackbar'),
    []
  );
  undoVisible.current = snackbars.some((n) => n.id === UNDO_NOTICE);

  const loadView = useCallback((target) => {
    if (target === 'shared') {
      return api.shared().then((list) => viewRef.current === target && setSharedList(list));
    }
    if (typeof target === 'number') {
      return api.product(target).then((data) => viewRef.current === target && setProductData(data));
    }
    return Promise.resolve();
  }, []);

  const refresh = useCallback(
    () =>
      Promise.all([api.tree().then(setTree), loadView(viewRef.current)]).catch((error) => {
        if (error && error.code === 'docspress_not_found') {
          setView(null);
          return;
        }
        createErrorNotice(errorMessage(error), { type: 'snackbar' });
      }),
    [loadView, createErrorNotice]
  );

  // First load.
  useEffect(() => {
    api
      .tree()
      .then(setTree)
      .catch((error) => setLoadError(errorMessage(error)));
  }, []);

  // Keep the view valid when products come and go.
  useEffect(() => {
    if (!tree) {
      return;
    }
    if (view !== 'shared' && !tree.products.some((p) => p.id === view)) {
      setView(tree.products.length ? tree.products[0].id : null);
    }
  }, [tree, view]);

  // Load what the view shows and remember it in the address, so Back and the editor return here.
  useEffect(() => {
    if (view === null) {
      return;
    }
    writeLocation(view);
    if (typeof view === 'number') {
      setExpanded((current) => {
        if (current.has(view)) {
          return current;
        }
        const next = new Set(current).add(view);
        saveExpanded(next);
        return next;
      });
    }
    loadView(view).catch((error) => createErrorNotice(errorMessage(error), { type: 'snackbar' }));
  }, [view, loadView, createErrorNotice]);

  // Ctrl+Z or Cmd+Z undoes the last move or trash, as the Undo button in its notice does.
  useEffect(() => {
    const onKeyDown = (event) => {
      const field =
        event.target.closest &&
        event.target.closest('input, textarea, select, [contenteditable="true"]');
      if (
        (event.metaKey || event.ctrlKey) &&
        !event.shiftKey &&
        event.key.toLowerCase() === 'z' &&
        !field &&
        lastUndo.current &&
        undoVisible.current
      ) {
        event.preventDefault();
        lastUndo.current();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, []);

  // Another person may have changed the docs while this tab was in the background.
  useEffect(() => {
    const onFocus = () => refresh();
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  }, [refresh]);

  const clearTarget = useCallback(() => {
    setFocus(null);
    setScrollTo(null);
  }, []);

  const select = (next) => {
    setFocus(null);
    setScrollTo(null);
    if (next !== view) {
      setProductData(null);
      setSharedList(null);
      setView(next);
    }
  };

  const toggle = (id) => {
    const next = new Set(expanded);
    if (next.has(id)) {
      next.delete(id);
    } else {
      next.add(id);
    }
    saveExpanded(next);
    setExpanded(next);
  };

  const fail = (error) => {
    createErrorNotice(errorMessage(error), { type: 'snackbar' });
    return refresh();
  };

  const place = (collectionId) => {
    const p = tree.products.find((x) => x.collections.some((c) => c.id === collectionId));
    return p
      ? `${title(p.title)} › ${title(p.collections.find((c) => c.id === collectionId).title)}`
      : '';
  };

  const undoable = (message, undo, doneMessage) => {
    const run = () => {
      lastUndo.current = null;
      removeNotice(UNDO_NOTICE);
      return undo()
        .then(() => {
          createSuccessNotice(doneMessage, { type: 'snackbar' });
          return refresh();
        })
        .catch(fail);
    };
    lastUndo.current = run;
    createSuccessNotice(message, {
      id: UNDO_NOTICE,
      type: 'snackbar',
      actions: [{ label: __('Undo', '@@text_domain'), onClick: run }],
    });
  };

  const moveRows = (selected, target) => {
    const undos = [];
    let chain = Promise.resolve();

    // A row whose parent article also moves goes with it, so it keeps its place under that parent.
    const ids = new Set(selected.map((x) => x.id));
    const byId = new Map(
      (productData ? productData.collections.flatMap((c) => c.items) : []).map((x) => [x.id, x])
    );
    const inside = (row) => {
      for (let p = byId.get(row.parent); p; p = byId.get(p.parent)) {
        if (ids.has(p.id)) {
          return true;
        }
      }
      return false;
    };
    const rows = selected.filter((row) => !inside(row));

    rows.forEach((row, index) => {
      // Each row after the first goes right after the previous one, so the selection keeps its order.
      const anchor =
        index && target.anchor.position === 'start' ? { after: rows[index - 1].id } : target.anchor;
      chain = chain.then(() =>
        api
          .move({ id: row.id, parent: target.parent, from: row.parent, ...anchor })
          .then((result) => undos.unshift(result.undo))
      );
    });

    return chain
      .then(() => {
        if (target.onDone) {
          target.onDone();
        }
        const label =
          rows.length === 1
            ? // translators: %s - item title.
              sprintf(__('“%s”', '@@text_domain'), title(rows[0].title))
            : // translators: %d - number of items.
              sprintf(_n('%d item', '%d items', rows.length, '@@text_domain'), rows.length);
        const message = target.where
          ? // translators: 1 - moved item, 2 - destination.
            sprintf(__('Moved %1$s to %2$s.', '@@text_domain'), label, target.where)
          : // translators: %s - moved item.
            sprintf(__('Moved %s.', '@@text_domain'), label);
        undoable(
          target.skipped
            ? `${message} ${sprintf(
                // translators: %d - number of shared articles and links left in place.
                _n(
                  '%d shared article or link stays where it is: add it to the other product from its menu or from Shared articles.',
                  '%d shared articles or links stay where they are: add them to the other product from their menus or from Shared articles.',
                  target.skipped,
                  '@@text_domain'
                ),
                target.skipped
              )}`
            : message,
          () => undos.reduce((p, undo) => p.then(() => api.move(undo)), Promise.resolve()),
          __('Move undone.', '@@text_domain')
        );
        // Focus the moved row once the list shows it in its new place.
        return refresh().then(() => setFocus(rows.length === 1 ? rows[0].id : null));
      })
      .catch((error) => {
        if (undos.length) {
          undoable(
            // translators: %d - number of moved items.
            sprintf(
              _n(
                'Moved %d item before an error.',
                'Moved %d items before an error.',
                undos.length,
                '@@text_domain'
              ),
              undos.length
            ),
            () => undos.reduce((p, undo) => p.then(() => api.move(undo)), Promise.resolve()),
            __('Move undone.', '@@text_domain')
          );
        }
        return fail(error);
      });
  };

  const nudge = (row, list, dir, parent) => {
    const index = list.findIndex((x) => x.id === row.id);
    const neighbour = list[index + dir];
    if (!neighbour) {
      return;
    }
    moveRows([row], {
      parent,
      anchor: dir < 0 ? { before: neighbour.id } : { after: neighbour.id },
    });
  };

  const trashRows = (rows) => {
    const run = () =>
      api
        .trash(rows.map((x) => x.id))
        .then((result) => {
          setDialog(null);
          const label =
            rows.length === 1
              ? // translators: %s - item title.
                sprintf(__('“%s”', '@@text_domain'), title(rows[0].title))
              : // translators: %d - number of items.
                sprintf(_n('%d item', '%d items', rows.length, '@@text_domain'), rows.length);
          if (result.permanent) {
            // translators: %s - item title in quotes, or a number of items.
            createSuccessNotice(sprintf(__('Deleted %s.', '@@text_domain'), label), {
              type: 'snackbar',
            });
          } else {
            undoable(
              // translators: %s - item title in quotes, or a number of items.
              sprintf(__('%s moved to trash.', '@@text_domain'), label),
              () => api.restore(result.ids),
              __('Restored.', '@@text_domain')
            );
          }
          return refresh();
        })
        .catch(fail);

    if (!Number(config.trashDays)) {
      setDialog({
        kind: 'confirm-trash',
        label: rows.length === 1 ? title(rows[0].title) : String(rows.length),
        run,
      });
      return;
    }
    run();
  };

  const closeDialog = () => setDialog(null);
  const dialogDone = (message) => (result) => {
    setDialog(null);
    if (message) {
      createSuccessNotice(message, { type: 'snackbar' });
    }
    if (result && result.id) {
      setFocus(result.id);
    }
    return refresh();
  };

  const onAction = (action, args = {}) => {
    const { row, rows, collection, product, dir } = args;

    switch (action) {
      case 'new-collection':
        setDialog({ kind: 'create', type: 'collection', product });
        break;
      case 'new-shared':
        setDialog({ kind: 'create', type: 'shared' });
        break;
      case 'add-shared':
        setDialog({ kind: 'add-shared', collection });
        break;
      case 'add-link':
        setDialog({ kind: 'link', collection });
        break;
      case 'edit-link':
        setDialog({ kind: 'link', collection, item: row });
        break;
      case 'rename-shared':
        setDialog({ kind: 'rename', row });
        break;
      case 'add-to-product':
        setDialog({ kind: 'add-to-product', article: args.article });
        break;
      case 'move-dialog': {
        // Shared articles placed here and links are added to other products, not moved there.
        const all = rows || [row];
        const movable = all.filter((x) => x.type === 'article');
        setDialog({
          kind: 'move',
          rows: movable,
          skipped: all.length - movable.length,
          onDone: args.onDone,
        });
        break;
      }
      case 'export':
        setDialog({ kind: 'export', product });
        break;
      case 'nudge': {
        const list = collection.items.filter(
          (x) => x.parent === row.parent && x.depth === row.depth
        );
        nudge(row, list, dir, row.parent);
        break;
      }
      case 'collection-nudge':
        nudge(collection, productData.collections, dir, productData.product.id);
        break;
      case 'product-nudge':
        nudge(product, tree.products, dir, 0);
        break;
      case 'make-shared':
        api
          .share(row.id)
          .then(() => {
            createSuccessNotice(
              // translators: %s - article title.
              sprintf(
                __(
                  '“%s” is now a shared article. Add it to other products from Shared articles.',
                  '@@text_domain'
                ),
                title(row.title)
              ),
              { type: 'snackbar' }
            );
            return refresh();
          })
          .catch(fail);
        break;
      case 'duplicate':
        api
          .duplicate(row.id)
          .then((result) => {
            // translators: %s - item title.
            createSuccessNotice(
              sprintf(__('Duplicated “%s”.', '@@text_domain'), title(row.title)),
              { type: 'snackbar' }
            );
            setFocus(result.id);
            return refresh();
          })
          .catch(fail);
        break;
      case 'trash':
        trashRows(rows || [row || product]);
        break;
      default:
    }
  };

  const onQuickCreate = (collection, value, id) =>
    api
      .createDoc({ kind: 'article', title: value, parent: collection.id, request_id: id })
      .then((result) => {
        // translators: %s - article title.
        createSuccessNotice(sprintf(__('Draft “%s” added.', '@@text_domain'), value), {
          type: 'snackbar',
          actions: [{ label: __('Edit', '@@text_domain'), url: editLink(result.edit_link, view) }],
        });
        return refresh().then(() => true);
      })
      .catch((error) => {
        createErrorNotice(errorMessage(error), { type: 'snackbar' });
        return false;
      });

  const onDrop = (row, target) => {
    const anchor = {};
    ['before', 'after', 'position'].forEach((key) => {
      if (target[key]) {
        anchor[key] = target[key];
      }
    });
    moveRows([row], {
      parent: target.parent,
      anchor,
      where:
        target.collection && target.collection.id !== row.parent ? place(target.collection.id) : '',
    });
  };

  if (loadError) {
    return (
      <div className="docspress-manager-empty">
        <h3>{__('The docs could not be loaded', '@@text_domain')}</h3>
        <p>{loadError}</p>
      </div>
    );
  }

  if (!tree) {
    return (
      <div className="docspress-manager-loading">
        <Spinner />
      </div>
    );
  }

  const current = typeof view === 'number' ? tree.products.find((p) => p.id === view) : null;
  const empty = !tree.products.length && !tree.shared;

  return (
    <>
      {empty ? (
        <div className="docspress-manager-empty is-start">
          <Icon icon={postList} size={48} />
          <h3>{__('Start your help center', '@@text_domain')}</h3>
          <p>
            {__(
              'Create a product first, such as the name of your plugin or app. Then add collections like Get started, and write articles in them.',
              '@@text_domain'
            )}
          </p>
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            onClick={() => setDialog({ kind: 'create', type: 'product' })}
          >
            {__('Create your first product', '@@text_domain')}
          </Button>
        </div>
      ) : (
        <div className="docspress-manager-split">
          <Tree
            tree={tree}
            view={view}
            expanded={expanded}
            onToggle={toggle}
            onSelect={select}
            onSelectCollection={(productId, collectionId) => {
              select(productId);
              setScrollTo({ id: collectionId });
            }}
            onAdd={({ kind, product }) => setDialog({ kind: 'create', type: kind, product })}
            dragging={dragging}
            onDropOnCollection={(collection) =>
              dragging &&
              moveRows([dragging], {
                parent: collection.id,
                anchor: { position: 'end' },
                where: place(collection.id),
              })
            }
          />
          {view === 'shared' && sharedList ? (
            <SharedView
              list={sharedList}
              onAction={onAction}
              onSelectPlace={(productId, itemId) => {
                select(productId);
                setFocus(itemId);
              }}
            />
          ) : null}
          {view === 'shared' && !sharedList ? (
            <div className="docspress-manager-loading">
              <Spinner />
            </div>
          ) : null}
          {current ? (
            <ProductView
              product={current}
              tree={tree}
              data={productData && productData.product.id === current.id ? productData : null}
              focus={focus}
              scrollTo={scrollTo}
              onAction={onAction}
              onQuickCreate={onQuickCreate}
              onMove={onDrop}
              onDragChange={setDragging}
              onTargetDone={clearTarget}
            />
          ) : null}
        </div>
      )}

      {dialog && dialog.kind === 'create' ? (
        <CreateDialog
          kind={dialog.type}
          parent={dialog.product ? dialog.product.id : 0}
          parentTitle={dialog.product ? title(dialog.product.title) : ''}
          onClose={closeDialog}
          onDone={(result) => {
            if (dialog.type === 'shared') {
              window.location.href = editLink(result.edit_link, 'shared');
              return;
            }
            setDialog(null);
            // Open the new product only once the tree holds it, or the view falls back to the first product.
            refresh().then(() =>
              dialog.type === 'product' ? select(result.id) : setScrollTo({ id: result.id })
            );
          }}
        />
      ) : null}
      {dialog && dialog.kind === 'link' ? (
        <LinkDialog
          collection={dialog.collection}
          item={dialog.item}
          onClose={closeDialog}
          onDone={dialogDone(
            dialog.item ? __('Link saved.', '@@text_domain') : __('Link added.', '@@text_domain')
          )}
        />
      ) : null}
      {dialog && dialog.kind === 'add-shared' ? (
        <AddSharedDialog
          product={current}
          collection={dialog.collection}
          onClose={closeDialog}
          onCreateShared={() => setDialog({ kind: 'create', type: 'shared' })}
          onDone={dialogDone(__('Shared article added.', '@@text_domain'))}
        />
      ) : null}
      {dialog && dialog.kind === 'add-to-product' ? (
        <AddToProductDialog
          article={dialog.article}
          products={tree.products}
          onClose={closeDialog}
          onDone={dialogDone(__('Shared article added.', '@@text_domain'))}
        />
      ) : null}
      {dialog && dialog.kind === 'rename' ? (
        <TitleDialog
          row={dialog.row}
          onClose={closeDialog}
          onDone={(value) =>
            api
              .updateItem(dialog.row.id, { title: value })
              .then(dialogDone(__('Title saved.', '@@text_domain')))
              .catch((error) => {
                setDialog(null);
                return fail(error);
              })
          }
        />
      ) : null}
      {dialog && dialog.kind === 'move' ? (
        <MoveDialog
          items={dialog.rows}
          products={tree.products}
          onClose={closeDialog}
          onMove={(dest, position) => {
            setDialog(null);
            moveRows(dialog.rows, {
              parent: dest,
              anchor: { position },
              where: place(dest),
              skipped: dialog.skipped,
              onDone: dialog.onDone,
            });
          }}
        />
      ) : null}
      {dialog && dialog.kind === 'export' ? (
        <ExportDialog product={dialog.product} onClose={closeDialog} />
      ) : null}
      {dialog && dialog.kind === 'confirm-trash' ? (
        <ConfirmTrashDialog label={dialog.label} onClose={closeDialog} onConfirm={dialog.run} />
      ) : null}

      <SnackbarList
        className="docspress-manager-snackbars"
        notices={snackbars}
        onRemove={removeNotice}
      />
    </>
  );
}
