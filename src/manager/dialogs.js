import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Button, Modal, Notice, SelectControl, Spinner, TextControl } from '@wordpress/components';

import { api, requestId } from './api';
import { config, errorMessage, title } from './utils';

function Dialog({
  heading,
  onClose,
  onSubmit,
  submitLabel,
  busy,
  error,
  canSubmit = true,
  children,
}) {
  return (
    <Modal
      title={heading}
      onRequestClose={onClose}
      className="docspress-manager-dialog"
      focusOnMount="firstContentElement"
      size="medium"
    >
      <form
        onSubmit={(event) => {
          event.preventDefault();
          if (!busy && canSubmit && onSubmit) {
            onSubmit();
          }
        }}
      >
        {error ? (
          <Notice status="error" isDismissible={false} className="docspress-manager-dialog__error">
            {error}
          </Notice>
        ) : null}
        {children}
        <div className="docspress-manager-dialog__footer">
          <Button __next40pxDefaultSize variant="tertiary" onClick={onClose}>
            {__('Cancel', '@@text_domain')}
          </Button>
          {onSubmit ? (
            <Button
              __next40pxDefaultSize
              variant="primary"
              type="submit"
              isBusy={busy}
              disabled={busy || !canSubmit}
              accessibleWhenDisabled
            >
              {submitLabel}
            </Button>
          ) : null}
        </div>
      </form>
    </Modal>
  );
}

// Runs one save at a time and keeps the request ID of the open dialog, so a second press repeats the same request.
function useSave(onDone) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const id = useRef(requestId());

  const run = (save) => {
    setBusy(true);
    setError('');
    return save(id.current)
      .then((result) => {
        setBusy(false);
        onDone(result);
      })
      .catch((err) => {
        setBusy(false);
        setError(errorMessage(err));
      });
  };

  return { busy, error, run };
}

function CollectionPicker({ collections, value, onChange }) {
  return (
    <SelectControl
      __next40pxDefaultSize
      __nextHasNoMarginBottom
      label={__('Collection', '@@text_domain')}
      value={value}
      onChange={(next) => onChange(parseInt(next, 10))}
      options={collections.map((c) => ({ value: c.id, label: title(c.title) }))}
    />
  );
}

export function CreateDialog({ kind, parent, parentTitle, collections, onClose, onDone }) {
  const [name, setName] = useState('');
  const [target, setTarget] = useState(parent);
  const { busy, error, run } = useSave(onDone);

  const texts = {
    documentation: {
      heading: __('New documentation', '@@text_domain'),
      placeholder: __('For example: Ghost Kit', '@@text_domain'),
      help: __('Each set of docs has its own home, sidebar and search.', '@@text_domain'),
      submit: __('Create', '@@text_domain'),
    },
    collection: {
      heading: parentTitle
        ? // translators: %s - documentation title.
          sprintf(__('New collection in %s', '@@text_domain'), parentTitle)
        : __('New collection', '@@text_domain'),
      placeholder: __('For example: Get started', '@@text_domain'),
      help: __(
        'Readers see a collection as a heading in the sidebar, with its articles under it.',
        '@@text_domain'
      ),
      submit: __('Create', '@@text_domain'),
    },
    article: {
      heading: __('New article', '@@text_domain'),
      placeholder: __('For example: Install the plugin', '@@text_domain'),
      help: __('It is saved as a draft. Open it from the list to write it.', '@@text_domain'),
      submit: __('Add draft', '@@text_domain'),
    },
    shared: {
      heading: __('New shared article', '@@text_domain'),
      placeholder: __('For example: Refunds', '@@text_domain'),
      help: __(
        'It opens in the editor as a draft. Add it to docs from the Shared articles list.',
        '@@text_domain'
      ),
      submit: __('Create and edit', '@@text_domain'),
    },
  }[kind];

  return (
    <Dialog
      heading={texts.heading}
      onClose={onClose}
      submitLabel={texts.submit}
      busy={busy}
      error={error}
      canSubmit={!!name.trim()}
      onSubmit={() =>
        run((id) =>
          api
            .createDoc({ kind, title: name, parent: target || 0, request_id: id })
            .then((result) => ({ ...result, title: name }))
        )
      }
    >
      {collections ? (
        <CollectionPicker collections={collections} value={target} onChange={setTarget} />
      ) : null}
      <TextControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        label={kind === 'shared' ? __('Title', '@@text_domain') : __('Name', '@@text_domain')}
        value={name}
        onChange={setName}
        placeholder={texts.placeholder}
        help={texts.help}
      />
    </Dialog>
  );
}

export function LinkDialog({ collection: initial, collections, item, onClose, onDone }) {
  const [target, setTarget] = useState(initial.id);
  const collection = collections ? collections.find((c) => c.id === target) : initial;
  const [label, setLabel] = useState(item ? title(item.title) : '');
  const [url, setUrl] = useState(item ? item.url : '');
  const { busy, error, run } = useSave(onDone);

  return (
    <Dialog
      // translators: %s - collection title.
      heading={
        item
          ? __('Edit link', '@@text_domain')
          : sprintf(__('Add a link to %s', '@@text_domain'), title(collection.title))
      }
      onClose={onClose}
      submitLabel={item ? __('Save', '@@text_domain') : __('Add link', '@@text_domain')}
      busy={busy}
      error={error}
      canSubmit={!!label.trim() && !!url.trim()}
      onSubmit={() =>
        run((id) =>
          item
            ? api.updateItem(item.id, { title: label, url })
            : api.createItem({
                kind: 'link',
                collection: collection.id,
                title: label,
                url,
                request_id: id,
              })
        )
      }
    >
      <div className="docspress-manager-dialog__fields">
        {collections ? (
          <CollectionPicker collections={collections} value={target} onChange={setTarget} />
        ) : null}
        <TextControl
          __next40pxDefaultSize
          __nextHasNoMarginBottom
          label={__('Label', '@@text_domain')}
          value={label}
          onChange={setLabel}
          placeholder={__('For example: Changelog', '@@text_domain')}
        />
        <TextControl
          __next40pxDefaultSize
          __nextHasNoMarginBottom
          type="url"
          label={__('Address', '@@text_domain')}
          value={url}
          onChange={setUrl}
          placeholder="https://"
          help={__('A full address, or a path on this site that starts with /.', '@@text_domain')}
        />
      </div>
    </Dialog>
  );
}

function useShared() {
  const [list, setList] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api
      .shared()
      .then(setList)
      .catch((err) => setError(errorMessage(err)));
  }, []);

  return { list, error };
}

export function AddSharedDialog({
  documentation,
  collection: initial,
  collections,
  onClose,
  onDone,
  onCreateShared,
}) {
  const [target, setTarget] = useState(initial.id);
  const collection = collections ? collections.find((c) => c.id === target) : initial;
  const { list, error: loadError } = useShared();
  const [article, setArticle] = useState(0);
  const [label, setLabel] = useState('');
  const { busy, error, run } = useSave(onDone);

  const inHere = useMemo(
    () => new Set(collection.items.filter((x) => x.shared).map((x) => x.article)),
    [collection]
  );

  return (
    <Dialog
      // translators: 1 - documentation title, 2 - collection title.
      heading={sprintf(
        __('Add a shared article to %1$s › %2$s', '@@text_domain'),
        title(documentation.title),
        title(collection.title)
      )}
      onClose={onClose}
      submitLabel={__('Add to sidebar', '@@text_domain')}
      busy={busy}
      error={error || loadError}
      canSubmit={!!article && !inHere.has(article)}
      onSubmit={() =>
        run((id) =>
          api.createItem({
            kind: 'shared',
            collection: collection.id,
            article,
            title: label,
            request_id: id,
          })
        )
      }
    >
      <p className="docspress-manager-dialog__intro">
        {__(
          'Shared articles are written once. Editing one changes it in every documentation.',
          '@@text_domain'
        )}
      </p>
      {collections ? (
        <CollectionPicker collections={collections} value={target} onChange={setTarget} />
      ) : null}
      {!list && !loadError ? <Spinner /> : null}
      {list && !list.length ? (
        <p>
          {__('There are no shared articles yet.', '@@text_domain')}{' '}
          <Button variant="link" onClick={onCreateShared}>
            {__('Create one', '@@text_domain')}
          </Button>
        </p>
      ) : null}
      {list && list.length ? (
        <fieldset className="docspress-manager-choices">
          <legend className="screen-reader-text">{__('Shared article', '@@text_domain')}</legend>
          {list.map((x) => {
            const here = inHere.has(x.id);
            const where = x.places.map((p) => title(p.documentation.title));
            let note = here ? __('· already here', '@@text_domain') : '';
            if (!here && where.length) {
              // translators: %s - list of docs.
              note = sprintf(__('· in %s', '@@text_domain'), where.join(', '));
            }
            return (
              <label
                key={x.id}
                htmlFor={`docspress-shared-${x.id}`}
                className="docspress-manager-choices__option"
                aria-disabled={here}
              >
                <input
                  id={`docspress-shared-${x.id}`}
                  type="radio"
                  name="docspress-shared"
                  value={x.id}
                  disabled={here}
                  checked={article === x.id}
                  onChange={() => setArticle(x.id)}
                />
                <span>
                  {title(x.title)} <span className="docspress-manager-muted">{note}</span>
                </span>
              </label>
            );
          })}
        </fieldset>
      ) : null}
      <TextControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        label={__('Title in this documentation (optional)', '@@text_domain')}
        value={label}
        onChange={setLabel}
        placeholder={__('Same as the article', '@@text_domain')}
        help={__(
          'For example, “Contact support” in one documentation and “Get help from our team” in another.',
          '@@text_domain'
        )}
      />
    </Dialog>
  );
}

function CollectionChoices({ docs, value, onChange, disabled = () => false, name }) {
  return (
    <fieldset className="docspress-manager-choices">
      <legend className="screen-reader-text">{__('Collection', '@@text_domain')}</legend>
      {docs.map((p) => (
        <div key={p.id} role="group" aria-label={title(p.title)}>
          <div className="docspress-manager-choices__group">{title(p.title)}</div>
          {p.collections.map((c) => {
            const off = disabled(c.id);
            return (
              <label
                key={c.id}
                htmlFor={`${name}-${c.id}`}
                className="docspress-manager-choices__option is-nested"
                aria-disabled={!!off}
              >
                <input
                  id={`${name}-${c.id}`}
                  type="radio"
                  name={name}
                  value={c.id}
                  disabled={!!off}
                  checked={value === c.id}
                  onChange={() => onChange(c.id)}
                />
                <span>
                  {title(c.title)}{' '}
                  {off ? <span className="docspress-manager-muted">{off}</span> : null}
                </span>
              </label>
            );
          })}
        </div>
      ))}
    </fieldset>
  );
}

export function AddToDocumentationDialog({ article, docs, onClose, onDone }) {
  const [dest, setDest] = useState(0);
  const { busy, error, run } = useSave(onDone);
  const shownIn = new Set(article.places.map((p) => p.collection.id));

  return (
    <Dialog
      // translators: %s - article title.
      heading={sprintf(__('Add “%s” to a set of docs', '@@text_domain'), title(article.title))}
      onClose={onClose}
      submitLabel={__('Add to sidebar', '@@text_domain')}
      busy={busy}
      error={error}
      canSubmit={!!dest}
      onSubmit={() =>
        run((id) =>
          api.createItem({ kind: 'shared', collection: dest, article: article.id, request_id: id })
        )
      }
    >
      <CollectionChoices
        docs={docs}
        value={dest}
        onChange={setDest}
        name="docspress-dest"
        disabled={(id) => shownIn.has(id) && __('· already here', '@@text_domain')}
      />
    </Dialog>
  );
}

export function MoveDialog({ items, docs, onClose, onMove }) {
  const [dest, setDest] = useState(0);
  const [position, setPosition] = useState('end');
  const [busy, setBusy] = useState(false);
  const from = new Set(items.map((x) => x.parent));
  const collections = items[0].kind === 'collection';
  let heading;

  if (items.length > 1) {
    heading = collections
      ? // translators: %d - number of collections.
        sprintf(__('Move %d collections', '@@text_domain'), items.length)
      : // translators: %d - number of articles.
        sprintf(__('Move %d articles', '@@text_domain'), items.length);
  } else {
    // translators: %s - article or collection title.
    heading = sprintf(__('Move “%s”', '@@text_domain'), title(items[0].title));
  }

  return (
    <Dialog
      heading={heading}
      onClose={onClose}
      submitLabel={__('Move', '@@text_domain')}
      busy={busy}
      canSubmit={!!dest}
      onSubmit={() => {
        setBusy(true);
        onMove(dest, position);
      }}
    >
      <p className="docspress-manager-dialog__intro">
        {collections
          ? __(
              'Pick the documentation. The addresses of the collection and its articles change with it.',
              '@@text_domain'
            )
          : __('Pick the collection. The article address changes with its place.', '@@text_domain')}
      </p>
      {collections ? (
        <fieldset className="docspress-manager-choices">
          <legend className="screen-reader-text">{__('Documentation', '@@text_domain')}</legend>
          {docs.map((p) => {
            const here = from.has(p.id);
            return (
              <label
                key={p.id}
                htmlFor={`docspress-move-${p.id}`}
                className="docspress-manager-choices__option"
                aria-disabled={here}
              >
                <input
                  id={`docspress-move-${p.id}`}
                  type="radio"
                  name="docspress-move"
                  value={p.id}
                  disabled={here}
                  checked={dest === p.id}
                  onChange={() => setDest(p.id)}
                />
                <span>
                  {title(p.title)}{' '}
                  {here ? (
                    <span className="docspress-manager-muted">
                      {__('· here now', '@@text_domain')}
                    </span>
                  ) : null}
                </span>
              </label>
            );
          })}
        </fieldset>
      ) : (
        <CollectionChoices
          docs={docs}
          value={dest}
          onChange={setDest}
          name="docspress-move"
          disabled={(id) => items.length === 1 && from.has(id) && __('· here now', '@@text_domain')}
        />
      )}
      <SelectControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        label={__('Position', '@@text_domain')}
        value={position}
        onChange={setPosition}
        options={[
          { value: 'end', label: __('At the end', '@@text_domain') },
          { value: 'start', label: __('At the start', '@@text_domain') },
        ]}
      />
    </Dialog>
  );
}

export function ConfirmTrashDialog({ label, onClose, onConfirm }) {
  const [busy, setBusy] = useState(false);

  return (
    <Dialog
      heading={__('Delete permanently?', '@@text_domain')}
      onClose={onClose}
      submitLabel={__('Delete permanently', '@@text_domain')}
      busy={busy}
      onSubmit={() => {
        setBusy(true);
        onConfirm();
      }}
    >
      <p>
        {
          // translators: %s - item title.
          sprintf(
            __(
              '“%s” and everything inside it will be deleted. This cannot be undone.',
              '@@text_domain'
            ),
            label
          )
        }
      </p>
    </Dialog>
  );
}

export function ExportDialog({ documentation, onClose }) {
  const [state, setState] = useState({ message: __('Starting…', '@@text_domain'), progress: 0 });

  useEffect(() => {
    let steps = 0;
    let download;
    const chunks = [];
    const source = new window.EventSource(
      `${config.exportUrl}&doc_id=${documentation.id}&_wpnonce=${encodeURIComponent(
        config.exportNonce
      )}`
    );

    source.onmessage = (message) => {
      const data = JSON.parse(message.data);

      if (data.action === 'message') {
        steps += 1;
        setState({
          message: data.message,
          progress: data.max_delta ? Math.min(100, (100 * steps) / data.max_delta) : 0,
        });
      } else if (data.action === 'archive') {
        chunks.push(Uint8Array.from(window.atob(data.message), (byte) => byte.charCodeAt(0)));
      } else if (data.action === 'complete') {
        source.close();
        download = window.URL.createObjectURL(new Blob(chunks, { type: 'application/zip' }));
        chunks.length = 0;
        setState({ message: '', progress: 100, download, filename: data.message });
      } else if (data.action === 'error') {
        source.onerror();
      }
    };
    source.onerror = () => {
      source.close();
      chunks.length = 0;
      setState({
        error: __('The export stopped. Reload the page and try again.', '@@text_domain'),
      });
    };

    return () => {
      source.close();
      if (download) {
        window.URL.revokeObjectURL(download);
      }
    };
  }, [documentation.id]);

  return (
    // translators: %s - documentation title.
    <Dialog
      heading={sprintf(__('Export %s', '@@text_domain'), title(documentation.title))}
      onClose={onClose}
      error={state.error}
    >
      {state.download ? (
        <p>
          <Button
            __next40pxDefaultSize
            variant="primary"
            href={state.download}
            download={state.filename}
          >
            {__('Download ZIP', '@@text_domain')}
          </Button>
        </p>
      ) : null}
      {!state.download && !state.error ? (
        <div className="docspress-manager-export">
          <p aria-live="polite">{state.message}</p>
          <div className="docspress-manager-export__bar">
            <span style={{ width: `${state.progress}%` }} />
          </div>
        </div>
      ) : null}
    </Dialog>
  );
}
