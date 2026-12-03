import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';

// eslint-disable-next-line import/no-extraneous-dependencies -- WordPress provides wp-compose.
import { useMediaQuery } from '@wordpress/compose';
import { DataViews } from '@wordpress/dataviews';
import { Icon, dragHandle, external, share } from '@wordpress/icons';

import { STATUS_LABELS, formatDate, host, title } from './utils';

const STATUSES = [
  { value: 'publish', label: __('Published', '@@text_domain') },
  { value: 'draft', label: __('Draft', '@@text_domain') },
  { value: 'pending', label: __('Pending', '@@text_domain') },
  { value: 'private', label: __('Private', '@@text_domain') },
  { value: 'future', label: __('Scheduled', '@@text_domain') },
];

const DEFAULT_VIEW = {
  type: 'table',
  search: '',
  filters: [],
  page: 1,
  perPage: 100,
  titleField: 'title',
  fields: ['modified'],
  layout: {},
};

const MARKS = ['is-drop-before', 'is-drop-after', 'is-drop-inside'];
const NOT_ROW_CLICK =
  '.dataviews-view-table__checkbox-column, .dataviews-view-table__actions-column, a, button, input, select, textarea, label';

export function useTableColumns(view, fields, setView) {
  const narrow = useMediaQuery('(max-width: 559px)');
  if (!narrow) {
    return { view, fields, onChangeView: setView };
  }

  const dateIndex = view.fields.indexOf('modified');
  const dateSort = view.sort?.field === 'modified' ? view.sort : undefined;
  return {
    view: {
      ...view,
      fields: view.fields.filter((field) => field !== 'modified'),
      sort: dateSort ? undefined : view.sort,
    },
    fields: fields.filter((field) => field.id !== 'modified'),
    onChangeView: (next) => {
      const { fields: nextFields } = next;
      setView({
        ...next,
        sort: next.sort || dateSort,
        fields:
          dateIndex === -1
            ? nextFields
            : [...nextFields.slice(0, dateIndex), 'modified', ...nextFields.slice(dateIndex)],
      });
    },
  };
}

// Ctrl/Cmd/Shift-click stays DataViews' selection.
export function onRowClick(event, wrapper, open) {
  const tr = event.target.closest && event.target.closest('tbody tr');
  if (
    !tr ||
    !wrapper.contains(tr) ||
    event.button !== 0 ||
    // The second click of a double-click may land on a row once a dialog above it has closed.
    event.detail > 1 ||
    event.metaKey ||
    event.ctrlKey ||
    event.shiftKey ||
    event.altKey ||
    event.target.closest(NOT_ROW_CLICK) ||
    (document.getSelection() && document.getSelection().type === 'Range')
  ) {
    return;
  }
  const marker = tr.querySelector('[data-row-id]');
  if (marker) {
    event.stopPropagation();
    open(parseInt(marker.dataset.rowId, 10));
  }
}

function TitleCell({ row, draggable }) {
  let sub = null;

  if (row.kind === 'link') {
    sub = (
      <span className="docspress-manager-row__sub">
        <Icon icon={external} size={14} />
        {host(row.url)}
      </span>
    );
  } else if (row.shared) {
    const others = [...new Set((row.also_in || []).map((x) => title(x.product.title)))];
    sub = (
      <span className="docspress-manager-row__sub">
        <Icon icon={share} size={14} />
        {others.length
          ? // translators: %s - list of products.
            sprintf(__('Shared · also in %s', '@@text_domain'), others.join(', '))
          : __('Shared', '@@text_domain')}
      </span>
    );
  }

  return (
    <span
      className="docspress-manager-row"
      data-row-id={row.id}
      data-article={row.article}
      style={{ '--docspress-level': row.level || 0 }}
    >
      <span
        className="docspress-manager-row__grip"
        aria-hidden="true"
        title={draggable ? __('Drag to reorder', '@@text_domain') : undefined}
      >
        {draggable ? <Icon icon={dragHandle} size={16} /> : null}
      </span>
      <span className="docspress-manager-row__text">
        <span className="docspress-manager-row__title">{title(row.title)}</span>
        {sub}
      </span>
      {STATUS_LABELS[row.status] ? (
        <span className="docspress-manager-badge">{STATUS_LABELS[row.status]}</span>
      ) : null}
    </span>
  );
}

/**
 * Rows in a DataViews table, in their stored order. DataViews has no drag and drop and opens a
 * row only from its title, so this adds both: a click anywhere on a row opens it, as in
 * Appearance → Editor, and editable rows can be dragged onto the places `dropFor` accepts.
 */
export default function DocsList({
  rows,
  actions,
  hrefFor,
  opensItself = () => false,
  onOpen,
  canDrag,
  dropFor,
  onMove,
  onDragChange,
  focus,
  onFocusDone,
  selection,
  onChangeSelection,
  searchLabel,
  empty,
}) {
  const [view, setView] = useState(DEFAULT_VIEW);
  const wrapper = useRef();
  const drag = useRef(null);
  const byId = useMemo(() => new Map(rows.map((row) => [row.id, row])), [rows]);

  const q = view.search.trim().toLowerCase();
  const statusFilter = view.filters.find((f) => f.field === 'status' && f.value && f.value.length);
  const shown = rows.filter(
    (row) =>
      (!q || title(row.title).toLowerCase().includes(q)) &&
      (!statusFilter || statusFilter.value.includes(row.status))
  );
  const totalPages = Math.max(1, Math.ceil(shown.length / view.perPage));
  const page = Math.min(view.page, totalPages);
  const data = shown.slice((page - 1) * view.perPage, page * view.perPage);

  const fields = useMemo(
    () => [
      {
        id: 'title',
        label: __('Title', '@@text_domain'),
        enableHiding: false,
        enableSorting: false,
        enableGlobalSearch: true,
        getValue: ({ item }) => title(item.title),
        render: ({ item }) => <TitleCell row={item} draggable={canDrag(item)} />,
      },
      {
        id: 'modified',
        label: __('Updated', '@@text_domain'),
        enableSorting: false,
        getValue: ({ item }) => item.modified,
        render: ({ item }) => (
          <span className="docspress-manager-row__date">{formatDate(item.modified)}</span>
        ),
      },
      {
        id: 'status',
        label: __('Status', '@@text_domain'),
        enableSorting: false,
        elements: STATUSES,
        filterBy: { operators: ['isAny'] },
        getValue: ({ item }) => item.status,
        render: ({ item }) => STATUS_LABELS[item.status] || '',
      },
    ],
    [canDrag]
  );
  const columns = useTableColumns({ ...view, page }, fields, setView);

  const rowOf = (element) => {
    const marker = element && element.querySelector('[data-row-id]');
    return marker ? byId.get(parseInt(marker.dataset.rowId, 10)) : null;
  };
  const trOf = (event) => {
    const tr = event.target.closest && event.target.closest('tbody tr');
    return tr && wrapper.current.contains(tr) ? tr : null;
  };
  const clearMarks = () =>
    wrapper.current
      .querySelectorAll(MARKS.map((m) => `.${m}`).join(','))
      .forEach((el) => el.classList.remove(...MARKS));
  const open = (row) => {
    if (opensItself(row)) {
      onOpen(row);
    } else if (hrefFor(row)) {
      window.location.href = hrefFor(row);
    }
  };

  // DataViews renders the rows; mark the ones that can be dragged.
  useEffect(() => {
    const mark = () =>
      wrapper.current.querySelectorAll('tbody tr').forEach((tr) => {
        const row = rowOf(tr);
        const on = !!row && canDrag(row);
        if (tr.draggable !== on) {
          tr.draggable = on;
        }
      });
    mark();
    const observer = new window.MutationObserver(mark);
    observer.observe(wrapper.current, { childList: true, subtree: true });
    return () => observer.disconnect();
  });

  useEffect(() => {
    if (!focus) {
      return;
    }
    let index = shown.findIndex((row) => row.id === focus);
    if (index < 0) {
      index = shown.findIndex((row) => row.article === focus);
    }
    if (index < 0) {
      onFocusDone();
      return;
    }
    const targetPage = Math.floor(index / view.perPage) + 1;
    if (targetPage !== page) {
      setView({ ...view, page: targetPage });
      return;
    }
    const marker = wrapper.current.querySelector(`[data-row-id="${shown[index].id}"]`);
    const tr = marker && marker.closest('tr');
    if (tr) {
      tr.scrollIntoView({ block: 'center' });
      tr.classList.add('is-flash');
      const target = tr.querySelector('.dataviews-title-field');
      if (target) {
        target.focus({ preventScroll: true });
      }
    }
    onFocusDone();
  });

  const dropAt = (event, tr) => {
    const target = rowOf(tr);
    if (!drag.current || !target || target.id === drag.current.id) {
      return null;
    }
    const rect = tr.getBoundingClientRect();
    return dropFor(drag.current, target, event.clientY > rect.top + rect.height / 2);
  };

  return (
    // eslint-disable-next-line jsx-a11y/no-static-element-interactions, jsx-a11y/click-events-have-key-events
    <div
      ref={wrapper}
      className="docspress-manager-list"
      onClickCapture={(event) =>
        onRowClick(event, wrapper.current, (id) => byId.get(id) && open(byId.get(id)))
      }
      onDragStart={(event) => {
        const tr = trOf(event);
        const row = tr && rowOf(tr);
        if (!row || !canDrag(row)) {
          return;
        }
        drag.current = row;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(row.id));
        tr.classList.add('is-dragging');
        onDragChange(row);
      }}
      onDragOver={(event) => {
        const tr = trOf(event);
        if (!tr) {
          return;
        }
        const drop = dropAt(event, tr);
        clearMarks();
        if (drop) {
          event.preventDefault();
          const marker =
            drop.markRow && wrapper.current.querySelector(`[data-row-id="${drop.markRow}"]`);
          (marker ? marker.closest('tr') : tr).classList.add(`is-drop-${drop.mark}`);
        }
      }}
      onDragLeave={(event) => {
        if (!wrapper.current.contains(event.relatedTarget)) {
          clearMarks();
        }
      }}
      onDrop={(event) => {
        const tr = trOf(event);
        const drop = tr && dropAt(event, tr);
        clearMarks();
        if (drop) {
          event.preventDefault();
          onMove(drag.current, drop);
        }
      }}
      onDragEnd={(event) => {
        clearMarks();
        const tr = trOf(event);
        if (tr) {
          tr.classList.remove('is-dragging');
        }
        drag.current = null;
        onDragChange(null);
      }}
    >
      <DataViews
        data={data}
        {...columns}
        actions={actions}
        paginationInfo={{ totalItems: shown.length, totalPages }}
        defaultLayouts={{ table: {} }}
        getItemId={(row) => String(row.id)}
        selection={selection}
        onChangeSelection={onChangeSelection}
        isItemClickable={(row) => opensItself(row) || !!hrefFor(row)}
        renderItemLink={({ item, ...props }) => (
          // DataViews passes the title as children.
          // eslint-disable-next-line jsx-a11y/anchor-has-content
          <a
            {...props}
            href={hrefFor(item) || '#'}
            onClick={(event) => {
              const plain = !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
              if (event.detail > 1) {
                event.preventDefault();
              } else if (opensItself(item) && plain) {
                event.preventDefault();
                onOpen(item);
              } else if (!hrefFor(item)) {
                event.preventDefault();
              }
            }}
          />
        )}
        searchLabel={searchLabel}
        config={{ perPageSizes: [25, 50, 100, 200] }}
        empty={empty}
      />
    </div>
  );
}
