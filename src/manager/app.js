import { __, _n, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { Button, Modal, SnackbarList, Spinner, TextControl } from '@wordpress/components';

// eslint-disable-next-line import/no-extraneous-dependencies -- WordPress provides wp-compose.
import { useViewportMatch } from '@wordpress/compose';
import { Icon, category, comment, layout, plus, postList, settings, share } from '@wordpress/icons';

import Feedback from '../feedback/app';

import { rowActions } from './actions';
import { api } from './api';
import {
  AddSharedDialog,
  AddToDocumentationDialog,
  ConfirmTrashDialog,
  CreateDialog,
  ExportDialog,
  LinkDialog,
  MoveDialog,
} from './dialogs';
import Categories from './categories';
import Layout from './layout';
import {
  feedbackEmailSetting,
  isUtilityView,
  opensCanvas,
  readLocation,
  writeLocation,
} from './location';
import Settings, { focusSetting } from './settings';
import DocumentationView from './documentation-view';
import DocsView from './docs-view';
import SharedView from './shared-view';
import Sidebar from './sidebar';
import {
  canOpenDocs,
  canOpenScreen,
  defaultView,
  getPresentation,
  registerCoreScreen,
  screenForView,
} from './screens';
import { config, editLink, errorMessage, fromView, title } from './utils';

// One undo notice at a time: a newer one replaces the older, and Ctrl+Z works while it shows.
const UNDO_NOTICE = 'docspress-manager-undo';

function FeedbackScreen({ feedback, updateFeedbackCount, select }) {
  return (
    <Feedback
      config={feedback}
      onCountChange={updateFeedbackCount}
      onSettings={
        canOpenScreen(screenForView('settings'))
          ? () => select({ view: 'settings', collection: null, setting: feedbackEmailSetting })
          : null
      }
    />
  );
}

function CategoriesScreen({ refresh }) {
  return <Categories onChange={refresh} />;
}

function SettingsScreen({ setting, select, setFeedback, refresh }) {
  return (
    <Settings
      setting={setting}
      onSelect={(next, replaceHash) =>
        select({ view: 'settings', collection: null, setting: next, replaceHash })
      }
      onSave={(section, values) => {
        if (section === 'articles') {
          setFeedback(
            (previous) =>
              previous && {
                ...previous,
                buttonsOn: values.show_feedback_buttons,
                suggestionsOn: values.show_feedback_suggestion,
              }
          );
        }
        if (section === 'documentation') {
          refresh();
        }
      }}
    />
  );
}

registerCoreScreen('docs', { component: DocsView, icon: postList, group: 'content' });
registerCoreScreen('shared', { component: SharedView, icon: share, group: 'content' });
registerCoreScreen('feedback', { component: FeedbackScreen, icon: comment, group: 'inbox' });
registerCoreScreen('categories', { component: CategoriesScreen, icon: category, group: 'content' });
registerCoreScreen('settings', { component: SettingsScreen, icon: settings });
registerCoreScreen('templates', { icon: layout });

function TitleDialog({ row, onClose, onDone }) {
  const [value, setValue] = useState(row.title_in_here || '');
  const [busy, setBusy] = useState(false);

  return (
    <Modal
      title={__('Title in this documentation', '@@text_domain')}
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
  const initial = useRef(readLocation(window.location.search, defaultView)).current;
  const [tree, setTree] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [viewError, setViewError] = useState(null);
  const [place, setPlace] = useState(initial);
  const [focus, setFocus] = useState(initial.focus);
  const [documentationData, setDocumentationData] = useState(null);
  const [sharedList, setSharedList] = useState(null);
  const [dialog, setDialog] = useState(null);
  const [feedback, setFeedback] = useState(config.feedback);
  const updateFeedbackCount = useCallback((newCount) => {
    setFeedback((previous) => ({ ...previous, newCount }));
  }, []);
  const [dragging, setDragging] = useState(null);
  const { collection, canvas } = place;
  const single = tree?.docs.find((doc) => doc.id === tree.single_documentation);
  const view = place.view ?? single?.id ?? null;
  const isMobile = useViewportMatch('medium', '<');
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
    const shared = target === 'shared';
    if (!canOpenDocs || (!shared && typeof target !== 'number')) {
      return Promise.resolve();
    }

    return (shared ? api.shared() : api.documentation(target)).then((data) => {
      if (viewRef.current === target) {
        setViewError(null);
        if (shared) {
          setSharedList(data);
        } else {
          setDocumentationData(data);
        }
      }
    });
  }, []);

  const fetchTree = useCallback(
    () =>
      canOpenDocs
        ? api.tree().then((data) => {
            setTree(data);
            setLoadError('');
          })
        : Promise.resolve(),
    []
  );

  const refresh = useCallback(
    () =>
      Promise.all([fetchTree(), loadView(viewRef.current)]).catch((error) => {
        if (error && error.code === 'docspress_not_found') {
          setPlace({ view: null, collection: null, canvas: false });
          return;
        }
        createErrorNotice(errorMessage(error), { type: 'snackbar' });
      }),
    [fetchTree, loadView, createErrorNotice]
  );

  const loadTree = useCallback(() => {
    setLoadError('');
    fetchTree().catch((error) => setLoadError(errorMessage(error)));
  }, [fetchTree]);
  useEffect(loadTree, [loadTree]);

  // Keep the place valid when docs and collections come and go.
  useEffect(() => {
    if (!tree || typeof view !== 'number') {
      return;
    }
    const documentation = tree.docs.find((p) => p.id === view);
    if (!documentation) {
      setPlace({ view: null, collection: null, canvas: false });
    } else if (collection && !documentation.collections.some((c) => c.id === collection)) {
      setPlace({ view, collection: null, canvas });
    }
  }, [tree, view, collection, canvas]);

  // The address follows the place, so Back, reload and the editor's back button return here.
  useEffect(() => {
    writeLocation(place, false);
  }, [place]);

  useEffect(() => {
    const onPop = () => {
      const next = readLocation(window.location.search);
      setDialog(null);
      setFocus(null);
      setPlace(next);
    };
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, []);

  const loadCurrentView = useCallback(() => {
    setViewError(null);
    loadView(view).catch((error) => {
      if (viewRef.current === view) {
        setViewError({ view, message: errorMessage(error) });
      }
    });
  }, [view, loadView]);
  useEffect(loadCurrentView, [loadCurrentView]);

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

  const clearFocus = useCallback(() => setFocus(null), []);

  // A new panel is a new history entry, as in Appearance → Editor.
  const select = ({
    view: nextView,
    collection: nextCollection,
    canvas: openList,
    setting,
    replaceHash,
  }) => {
    setFocus(null);
    if (nextView !== view) {
      setDocumentationData(null);
      setSharedList(null);
    }
    const nextCanvas = !!(nextCollection || opensCanvas(nextView) || openList);
    if (
      (nextView ?? single?.id ?? null) !== view ||
      nextCollection !== collection ||
      nextCanvas !== canvas ||
      setting !== place.setting ||
      replaceHash
    ) {
      const next = { view: nextView, collection: nextCollection, canvas: nextCanvas, setting };
      writeLocation(next, !replaceHash, replaceHash);
      setPlace(next);
    } else if (nextView === 'settings' && setting) {
      focusSetting(setting);
    }
  };

  const goBack = () =>
    select({
      view: isMobile && canvas && !opensCanvas(view) ? view : null,
      collection: null,
    });

  const fail = (error) => {
    createErrorNotice(errorMessage(error), { type: 'snackbar' });
    return refresh();
  };

  const placeOf = (collectionId) => {
    const p = tree.docs.find((x) => x.collections.some((c) => c.id === collectionId));
    const collectionTitle = p && title(p.collections.find((c) => c.id === collectionId).title);
    return p && p.id !== single?.id
      ? `${title(p.title)} › ${collectionTitle}`
      : collectionTitle || '';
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
      (documentationData ? documentationData.collections.flatMap((c) => c.items) : []).map((x) => [
        x.id,
        x,
      ])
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
                  '%d shared article or link stays where it is: add it to the other documentation from its menu or from Shared articles.',
                  '%d shared articles or links stay where they are: add them to the other documentation from their menus or from Shared articles.',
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

  const nudge = (row, neighbour, dir) =>
    moveRows([row], {
      parent: row.parent,
      anchor: dir < 0 ? { before: neighbour.id } : { after: neighbour.id },
    });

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
    const { row, rows, documentation, dir } = args;
    const collections = documentationData ? documentationData.collections : [];

    switch (action) {
      case 'new-collection':
        setDialog({ kind: 'create', type: 'collection', documentation });
        break;
      case 'new-shared':
        setDialog({ kind: 'create', type: 'shared' });
        break;
      case 'new-article':
        setDialog({
          kind: 'create',
          type: 'article',
          parent: args.collection.id,
          collections: args.choose ? collections : null,
        });
        break;
      case 'add-shared':
        setDialog({
          kind: 'add-shared',
          collection: args.collection,
          collections: args.choose ? collections : null,
        });
        break;
      case 'add-link':
        setDialog({
          kind: 'link',
          collection: args.collection,
          collections: args.choose ? collections : null,
        });
        break;
      case 'edit-link':
        setDialog({ kind: 'link', collection: { id: row.parent }, item: row });
        break;
      case 'rename-shared':
        setDialog({ kind: 'rename', row });
        break;
      case 'add-to-documentation':
        setDialog({ kind: 'add-to-documentation', article: args.article });
        break;
      case 'move-dialog': {
        // Collections move to another documentation. Shared articles placed here and links are added
        // to other docs, not moved there. DataViews hands a bulk action every selected row.
        const all = rows || [row];
        const movingCollections = all.filter(
          (x) => x.kind === 'collection' && x.caps.edit && tree.docs.length > 1
        );
        const articles = all.filter((x) => x.kind === 'article' && x.caps.edit);
        if (movingCollections.length && articles.length) {
          createErrorNotice(__('Move collections and articles separately.', '@@text_domain'), {
            type: 'snackbar',
          });
          break;
        }
        const movable = movingCollections.length ? movingCollections : articles;
        if (!movable.length) {
          break;
        }
        setDialog({
          kind: 'move',
          rows: movable,
          skipped: movingCollections.length
            ? 0
            : all.filter((x) => x.kind === 'shared' || x.kind === 'link').length,
          onDone: args.onDone,
        });
        break;
      }
      case 'export':
        setDialog({ kind: 'export', documentation });
        break;
      case 'nudge':
        nudge(row, args.neighbour, dir);
        break;
      case 'make-shared':
        api
          .share(row.id)
          .then(() => {
            createSuccessNotice(
              // translators: %s - article title.
              sprintf(
                __(
                  '“%s” is now a shared article. Add it to other docs from Shared articles.',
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
        trashRows(rows || [row]);
        if (args.onDone) {
          args.onDone();
        }
        break;
      default:
    }
  };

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
        target.collection && target.collection !== row.collection ? placeOf(target.collection) : '',
    });
  };

  const documentationActions = tree
    ? rowActions({
        documentation: null,
        docs: tree.docs,
        from: typeof view === 'number' ? fromView(place) : '',
        siblings: () => tree.docs.map((p) => ({ ...p, kind: 'documentation', parent: 0 })),
        onAction,
      })
    : [];

  const loading = (
    <div className="docspress-manager-loading">
      <Spinner />
    </div>
  );
  const loadMessage = loadError || (viewError?.view === view ? viewError.message : '');
  const fallback = loadMessage ? (
    <div className="docspress-manager-empty" role="status">
      <h3>{__('The docs could not be loaded', '@@text_domain')}</h3>
      <p>{loadMessage}</p>
      <Button variant="secondary" onClick={loadError ? loadTree : loadCurrentView}>
        {__('Try again', '@@text_domain')}
      </Button>
    </div>
  ) : (
    loading
  );

  const current = typeof view === 'number' ? tree?.docs.find((p) => p.id === view) : null;
  let content = null;

  const inaccessible = (
    <div className="docspress-manager-empty" role="status">
      <h2>{__('You cannot access this screen.', '@@text_domain')}</h2>
    </div>
  );

  const screen = screenForView(view);
  const Screen = screen && getPresentation(screen.slug)?.component;
  const DocsScreen = getPresentation('docs').component;
  if (screen && !canOpenScreen(screen)) {
    content = inaccessible;
  } else if (isUtilityView(view)) {
    const props = screen.extension
      ? { title: screen.title, view }
      : { feedback, updateFeedbackCount, select, refresh, setFeedback, setting: place.setting };
    content = Screen ? (
      <Screen key={screen.slug} {...props} />
    ) : (
      <div className="docspress-manager-empty" role="status">
        <h2>{__('This screen could not be loaded.', '@@text_domain')}</h2>
      </div>
    );
  } else if (!canOpenDocs) {
    content = view || canvas ? inaccessible : null;
  } else if (!tree || loadMessage) {
    content = fallback;
  } else if (!tree.docs.length && !tree.shared && view !== 'shared') {
    content = (
      <div className="docspress-manager-empty is-start">
        <Icon icon={postList} size={48} />
        <h3>{__('Start your help center', '@@text_domain')}</h3>
        <p>
          {__(
            'Create and name your documentation. Then add collections such as Get started, and write articles in them.',
            '@@text_domain'
          )}
        </p>
        <Button
          __next40pxDefaultSize
          variant="primary"
          icon={plus}
          onClick={() => setDialog({ kind: 'create', type: 'documentation' })}
        >
          {__('Create your first documentation', '@@text_domain')}
        </Button>
      </div>
    );
  } else if (Screen) {
    content = sharedList ? (
      <Screen
        list={sharedList}
        onAction={onAction}
        onSelectPlace={(documentationId, itemId) => {
          select({ view: documentationId, collection: null, canvas: true });
          setFocus(itemId);
        }}
      />
    ) : (
      loading
    );
  } else if (current) {
    content = (
      <DocumentationView
        documentation={current}
        single={current.id === single?.id}
        docs={tree.docs}
        data={
          documentationData && documentationData.documentation.id === current.id
            ? documentationData
            : null
        }
        collectionId={collection}
        focus={focus}
        onFocusDone={clearFocus}
        onAction={onAction}
        onMove={onDrop}
        onDragChange={setDragging}
      />
    );
  } else {
    content = (
      <DocsScreen
        tree={tree}
        actions={documentationActions}
        focus={focus}
        onFocusDone={clearFocus}
        onOpen={(id) => select({ view: id, collection: null })}
        onAdd={({ kind }) => setDialog({ kind: 'create', type: kind })}
        onMove={(row, target) =>
          moveRows([row], {
            parent: 0,
            anchor: target.before ? { before: target.before } : { after: target.after },
          })
        }
        onDragChange={setDragging}
      />
    );
  }

  return (
    <>
      <Layout
        place={{ ...place, view }}
        single={view === single?.id}
        isMobile={isMobile}
        dialog={dialog}
        onBack={goBack}
        fallback={canOpenDocs && !tree && fallback}
        sidebar={
          <Sidebar
            tree={tree}
            single={single}
            view={loadError && typeof view === 'number' ? null : view}
            feedbackCount={feedback?.newCount}
            collection={collection}
            isMobile={isMobile}
            hidden={isMobile && canvas}
            onSelect={select}
            onBack={goBack}
            onAdd={({ kind, documentation }) =>
              setDialog({ kind: 'create', type: kind, documentation })
            }
            documentationActions={documentationActions}
            dragging={dragging}
            onDropOnCollection={(target) =>
              dragging &&
              moveRows([dragging], {
                parent: target.id,
                anchor: { position: 'end' },
                where: placeOf(target.id),
              })
            }
          />
        }
      >
        {content}
      </Layout>

      {dialog && dialog.kind === 'create' ? (
        <CreateDialog
          kind={dialog.type}
          parent={dialog.documentation ? dialog.documentation.id : dialog.parent || 0}
          parentTitle={
            dialog.documentation && dialog.documentation.id !== single?.id
              ? title(dialog.documentation.title)
              : ''
          }
          collections={dialog.collections}
          onClose={closeDialog}
          onDone={(result) => {
            if (dialog.type === 'shared') {
              window.location.href = editLink(result.edit_link, 'shared');
              return;
            }
            setDialog(null);
            if (dialog.type === 'article') {
              createSuccessNotice(
                // translators: %s - article title.
                sprintf(__('Draft “%s” added.', '@@text_domain'), title(result.title)),
                {
                  type: 'snackbar',
                  actions: [
                    {
                      label: __('Edit', '@@text_domain'),
                      url: editLink(result.edit_link, fromView(place)),
                    },
                  ],
                }
              );
            }
            // Open the new documentation only once the tree holds it, or the place falls back to the list.
            refresh().then(() =>
              dialog.type === 'documentation'
                ? select({ view: result.id, collection: null })
                : setFocus(result.id)
            );
          }}
        />
      ) : null}
      {dialog && dialog.kind === 'link' ? (
        <LinkDialog
          collection={dialog.collection}
          collections={dialog.collections}
          item={dialog.item}
          onClose={closeDialog}
          onDone={dialogDone(
            dialog.item ? __('Link saved.', '@@text_domain') : __('Link added.', '@@text_domain')
          )}
        />
      ) : null}
      {dialog && dialog.kind === 'add-shared' ? (
        <AddSharedDialog
          documentation={current}
          collection={dialog.collection}
          collections={dialog.collections}
          onClose={closeDialog}
          onCreateShared={() => setDialog({ kind: 'create', type: 'shared' })}
          onDone={dialogDone(__('Shared article added.', '@@text_domain'))}
        />
      ) : null}
      {dialog && dialog.kind === 'add-to-documentation' ? (
        <AddToDocumentationDialog
          article={dialog.article}
          docs={tree.docs}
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
          docs={tree.docs}
          onClose={closeDialog}
          onMove={(dest, position) => {
            setDialog(null);
            moveRows(dialog.rows, {
              parent: dest,
              anchor: { position },
              where: placeOf(dest) || title((tree.docs.find((p) => p.id === dest) || {}).title),
              skipped: dialog.skipped,
              onDone: dialog.onDone,
            });
          }}
        />
      ) : null}
      {dialog && dialog.kind === 'export' ? (
        <ExportDialog documentation={dialog.documentation} onClose={closeDialog} />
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
