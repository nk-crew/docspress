import { __ } from '@wordpress/i18n';
import { useMemo, useRef, useState } from '@wordpress/element';
import { Button } from '@wordpress/components';

import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews/wp';
import { pencil, plus, trash } from '@wordpress/icons';

import { onRowClick, useTableColumns } from './list';
import { STATUS_LABELS, editLink, formatDate, title } from './utils';

const DEFAULT_VIEW = {
  type: 'table',
  search: '',
  page: 1,
  perPage: 50,
  sort: { field: 'title', direction: 'asc' },
  titleField: 'title',
  fields: ['places', 'modified'],
  layout: { styles: { places: { width: '40%' } } },
};

export default function SharedView({ list, onAction, onSelectPlace }) {
  const [view, setView] = useState(DEFAULT_VIEW);
  const wrapper = useRef();

  const fields = useMemo(
    () => [
      {
        id: 'title',
        label: __('Title', '@@text_domain'),
        enableGlobalSearch: true,
        enableHiding: false,
        getValue: ({ item }) => title(item.title),
        render: ({ item }) => (
          <span className="docspress-manager-shared__title" data-row-id={item.id}>
            {item.caps.edit ? (
              <a href={editLink(item.edit_link, 'shared')}>{title(item.title)}</a>
            ) : (
              title(item.title)
            )}
            {STATUS_LABELS[item.status] ? (
              <span className="docspress-manager-badge">{STATUS_LABELS[item.status]}</span>
            ) : null}
          </span>
        ),
      },
      {
        id: 'places',
        label: __('Where shown', '@@text_domain'),
        enableSorting: false,
        getValue: ({ item }) =>
          item.places
            .map((p) => `${title(p.documentation.title)} › ${title(p.collection.title)}`)
            .join(', '),
        render: ({ item }) =>
          item.places.length ? (
            <ul className="docspress-manager-places">
              {item.places.map((p) => (
                <li key={`${p.collection.id}-${p.item}`}>
                  <Button variant="link" onClick={() => onSelectPlace(p.documentation.id, p.item)}>
                    {title(p.documentation.title)}
                  </Button>
                  <span className="docspress-manager-muted">
                    {' '}
                    › {title(p.collection.title)}
                  </span>
                </li>
              ))}
            </ul>
          ) : (
            <span className="docspress-manager-muted">
              {__('Not in any documentation yet', '@@text_domain')}
            </span>
          ),
      },
      {
        id: 'modified',
        label: __('Updated', '@@text_domain'),
        type: 'datetime',
        getValue: ({ item }) => item.modified,
        render: ({ item }) => formatDate(item.modified),
      },
    ],
    [onSelectPlace]
  );

  const actions = useMemo(
    () => [
      {
        id: 'edit',
        label: __('Edit', '@@text_domain'),
        icon: pencil,
        isEligible: (item) => item.caps.edit,
        callback: ([item]) => {
          window.location.href = editLink(item.edit_link, 'shared');
        },
      },
      {
        id: 'add-to-documentation',
        label: __('Add to a set of docs…', '@@text_domain'),
        icon: plus,
        callback: ([item]) => onAction('add-to-documentation', { article: item }),
      },
      {
        id: 'trash',
        label: __('Move to trash', '@@text_domain'),
        icon: trash,
        isDestructive: true,
        isEligible: (item) => item.caps.delete,
        callback: ([item]) => onAction('trash', { row: item }),
      },
    ],
    [onAction]
  );

  const columns = useTableColumns(view, fields, setView);
  const { data, paginationInfo } = useMemo(
    () => filterSortAndPaginate(list, view, fields),
    [list, view, fields]
  );

  return (
    <div className="docspress-manager-page">
      <div className="docspress-manager-page__header">
        <div className="docspress-manager-page__title">
          <h2>{__('Shared articles', '@@text_domain')}</h2>
        </div>
        <div className="docspress-manager-page__actions">
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            onClick={() => onAction('new-shared')}
          >
            {__('New shared article', '@@text_domain')}
          </Button>
        </div>
      </div>
      <p className="docspress-manager-page__note">
        {__(
          'Written once, listed in the sidebar of every documentation that needs them. Edit one and every documentation shows the change.',
          '@@text_domain'
        )}
      </p>
      {list.length ? (
        // eslint-disable-next-line jsx-a11y/no-static-element-interactions, jsx-a11y/click-events-have-key-events
        <div
          ref={wrapper}
          className="docspress-manager-list"
          onClickCapture={(event) =>
            onRowClick(event, wrapper.current, (id) => {
              const item = list.find((x) => x.id === id);
              if (item && item.caps.edit) {
                window.location.href = editLink(item.edit_link, 'shared');
              }
            })
          }
        >
          <DataViews
            data={data}
            {...columns}
            actions={actions}
            paginationInfo={paginationInfo}
            getItemId={(item) => String(item.id)}
            defaultLayouts={{ table: {} }}
            searchLabel={__('Search shared articles', '@@text_domain')}
          />
        </div>
      ) : (
        <div className="docspress-manager-empty">
          <h3>{__('No shared articles yet', '@@text_domain')}</h3>
          <p>
            {__(
              'Write an answer that several docs share, such as Licenses or Refunds, once, then add it to each documentation.',
              '@@text_domain'
            )}
          </p>
          <Button
            __next40pxDefaultSize
            variant="primary"
            icon={plus}
            onClick={() => onAction('new-shared')}
          >
            {__('New shared article', '@@text_domain')}
          </Button>
        </div>
      )}
    </div>
  );
}
