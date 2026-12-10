import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Notice, TextControl, TextareaControl } from '@wordpress/components';
import { addQueryArgs } from '@wordpress/url';

import { DataViews } from '@wordpress/dataviews/wp';
import { pencil, plus, trash } from '@wordpress/icons';

import { canOpenDocs } from './screens';
import { config, errorMessage, title } from './utils';

const path = '/wp/v2/docs_category';

const fields = [
  {
    id: 'name',
    label: __('Name', '@@text_domain'),
    render: ({ item }) => title(item.name),
    enableHiding: false,
  },
  {
    id: 'description',
    label: __('Description', '@@text_domain'),
    enableSorting: false,
    render: ({ item }) => (item.description ? title(item.description) : null),
  },
  { id: 'slug', label: __('Slug', '@@text_domain') },
  {
    id: 'count',
    label: __('Docs', '@@text_domain'),
    type: 'integer',
    render: ({ item }) =>
      canOpenDocs ? (
        <a href={addQueryArgs(config.classicUrl, { docs_category: item.slug })}>
          {item.count.toLocaleString()}
        </a>
      ) : (
        item.count.toLocaleString()
      ),
  },
];

function CategoryDialog({ item, deleting, onClose, onDone }) {
  const initial = {
    name: item.name ? title(item.name) : '',
    slug: item.slug || '',
    description: item.description ? title(item.description) : '',
  };
  const [name, setName] = useState(initial.name);
  const [slug, setSlug] = useState(initial.slug);
  const [description, setDescription] = useState(initial.description);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const pending = useRef(false);

  const submit = (event) => {
    event.preventDefault();
    if (pending.current) {
      return;
    }
    pending.current = true;
    setBusy(true);
    setError('');
    const values = { name, slug, description };
    const changes = item.id
      ? Object.fromEntries(Object.entries(values).filter(([key, value]) => value !== initial[key]))
      : values;
    if ('name' in changes) {
      changes.name = changes.name.trim();
    }
    const request = deleting
      ? { path: `${path}/${item.id}?force=true`, method: 'DELETE' }
      : {
          path: item.id ? `${path}/${item.id}` : path,
          method: 'POST',
          data: changes,
        };

    apiFetch(request)
      .then(onDone)
      .catch((failure) => {
        pending.current = false;
        setBusy(false);
        setError(errorMessage(failure));
      });
  };

  let heading = __('New category', '@@text_domain');
  if (deleting) {
    heading = __('Delete category?', '@@text_domain');
  } else if (item.id) {
    heading = __('Edit category', '@@text_domain');
  }

  return (
    <Modal
      title={heading}
      className="docspress-manager-dialog"
      onRequestClose={() => {
        if (!pending.current) {
          onClose();
        }
      }}
      focusOnMount="firstContentElement"
    >
      <form onSubmit={submit}>
        {deleting ? (
          <p>
            {sprintf(
              // translators: %s - category name.
              __('“%s” will be deleted from the documentation it groups.', '@@text_domain'),
              title(item.name)
            )}
          </p>
        ) : (
          <fieldset className="docspress-manager-dialog__fields" disabled={busy}>
            <TextControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              label={__('Name', '@@text_domain')}
              value={name}
              onChange={setName}
              required
            />
            <TextControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              label={__('Slug', '@@text_domain')}
              value={slug}
              onChange={setSlug}
            />
            <TextareaControl
              __nextHasNoMarginBottom
              label={__('Description', '@@text_domain')}
              value={description}
              onChange={setDescription}
            />
          </fieldset>
        )}
        {error ? (
          <Notice status="error" isDismissible={false}>
            {error}
          </Notice>
        ) : null}
        <div className="docspress-manager-dialog__footer">
          <Button __next40pxDefaultSize variant="tertiary" onClick={onClose} disabled={busy}>
            {__('Cancel', '@@text_domain')}
          </Button>
          <Button
            __next40pxDefaultSize
            variant="primary"
            isDestructive={deleting}
            type="submit"
            isBusy={busy}
            disabled={busy || (!deleting && !name.trim())}
          >
            {deleting ? __('Delete', '@@text_domain') : __('Save', '@@text_domain')}
          </Button>
        </div>
      </form>
    </Modal>
  );
}

export default function Categories({ onChange }) {
  const initial = useRef(new URLSearchParams(window.location.search)).current;
  const [view, setView] = useState({
    type: 'table',
    search: initial.get('s') || '',
    page: 1,
    perPage: 20,
    sort: { field: 'name', direction: 'asc' },
    titleField: 'name',
    fields: ['description', 'slug', 'count'],
    layout: { styles: { description: { width: '40%' } } },
  });
  const [result, setResult] = useState({ items: [], totalItems: 0, totalPages: 0 });
  const [dialog, setDialog] = useState(null);
  const [revision, setRevision] = useState(0);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState('');
  const [termError, setTermError] = useState('');
  const [notice, setNotice] = useState('');
  const newCategory = useRef(null);

  useEffect(() => {
    const controller = new AbortController();
    const query = addQueryArgs(path, {
      context: config.canEditTerms ? 'edit' : 'view',
      search: view.search || '',
      page: view.page,
      per_page: view.perPage,
      orderby: view.sort?.field || 'name',
      order: view.sort?.direction || 'asc',
    });
    setBusy(true);
    setError('');
    apiFetch({ path: query, parse: false, signal: controller.signal })
      .then(async (response) => {
        const items = await response.json();
        if (controller.signal.aborted) {
          return;
        }
        const totalItems = Number(response.headers.get('X-WP-Total'));
        const totalPages = Number(response.headers.get('X-WP-TotalPages'));
        if (view.page > Math.max(1, totalPages)) {
          setView((current) => ({ ...current, page: Math.max(1, totalPages) }));
        }
        setResult({ items, totalItems, totalPages });
      })
      .catch((failure) => {
        if (!controller.signal.aborted) {
          setError(errorMessage(failure));
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setBusy(false);
        }
      });
    return () => controller.abort();
  }, [revision, view]);

  useEffect(() => {
    const term = Number(initial.get('term'));
    if (!term || !config.canEditTerms) {
      return undefined;
    }
    const controller = new AbortController();
    apiFetch({ path: `${path}/${term}?context=edit`, signal: controller.signal })
      .then((item) => {
        if (!controller.signal.aborted) {
          setDialog({ item });
        }
      })
      .catch((failure) => {
        if (!controller.signal.aborted) {
          setTermError(errorMessage(failure));
        }
      });
    return () => controller.abort();
  }, [initial]);

  const actions = useMemo(() => {
    const list = [];
    if (config.canEditTerms) {
      list.push({
        id: 'edit',
        label: __('Edit', '@@text_domain'),
        icon: pencil,
        isPrimary: true,
        callback: ([item]) => setDialog({ item }),
      });
    }
    if (config.canDeleteTerms) {
      list.push({
        id: 'delete',
        label: __('Delete', '@@text_domain'),
        icon: trash,
        isDestructive: true,
        callback: ([item]) => setDialog({ item, deleting: true }),
      });
    }
    return list;
  }, []);

  const closeDialog = () => {
    setDialog(null);
    const href = new URL(window.location.href);
    if (href.searchParams.has('term')) {
      href.searchParams.delete('term');
      window.history.replaceState(null, '', href);
    }
  };

  return (
    <div className="docspress-manager-page docspress-manager-categories">
      <div className="docspress-manager-page__header">
        <h2>{__('Categories', '@@text_domain')}</h2>
        {config.canEditTerms ? (
          <Button
            ref={newCategory}
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            onClick={() => setDialog({ item: {} })}
          >
            {__('New category', '@@text_domain')}
          </Button>
        ) : null}
      </div>
      {termError ? (
        <Notice status="error" onRemove={() => setTermError('')}>
          {termError}
        </Notice>
      ) : null}
      <span className="screen-reader-text" role="status">
        {notice}
      </span>
      {error ? (
        <div className="docspress-manager-empty">
          <p role="alert">{error}</p>
          <Button variant="secondary" onClick={() => setRevision((value) => value + 1)}>
            {__('Try again', '@@text_domain')}
          </Button>
        </div>
      ) : (
        <DataViews
          data={result.items}
          fields={fields}
          view={view}
          onChangeView={setView}
          actions={actions}
          isLoading={busy}
          isItemClickable={() => !!config.canEditTerms}
          onClickItem={(item) => setDialog({ item })}
          paginationInfo={{ totalItems: result.totalItems, totalPages: result.totalPages }}
          getItemId={(item) => String(item.id)}
          defaultLayouts={{ table: {} }}
          searchLabel={__('Search categories', '@@text_domain')}
          empty={
            <div className="docspress-manager-empty">
              <h3>
                {view.search
                  ? __('No matching categories', '@@text_domain')
                  : __('No categories yet', '@@text_domain')}
              </h3>
            </div>
          }
        />
      )}
      {dialog ? (
        <CategoryDialog
          {...dialog}
          onClose={closeDialog}
          onDone={() => {
            closeDialog();
            setNotice(
              dialog.deleting
                ? __('Category deleted.', '@@text_domain')
                : __('Category saved.', '@@text_domain')
            );
            if (dialog.deleting) {
              window.requestAnimationFrame(() => newCategory.current?.focus());
            }
            setRevision((value) => value + 1);
            onChange();
          }}
        />
      ) : null}
    </div>
  );
}
