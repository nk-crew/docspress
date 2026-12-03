import { __, sprintf } from '@wordpress/i18n';
import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';

import {
  arrowDown,
  arrowUp,
  copy,
  download,
  file,
  link as linkIcon,
  moreHorizontal,
  pencil,
  plus,
  seen,
  share,
  trash,
} from '@wordpress/icons';

import { editLink, title } from './utils';

const canEdit = (row) => (row.kind === 'shared' ? row.article_caps.edit : row.caps.edit);

/**
 * Row actions for DataViews and the sidebar menus. Rows carry `kind`: product, collection,
 * article, shared or link. `siblings(row)` lists the rows that share its parent, in order.
 */
export function rowActions({ product, products, from, siblings, onAction }) {
  const neighbour = (row, dir) => {
    const list = siblings(row);
    return list[list.findIndex((x) => x.id === row.id) + dir];
  };
  const run =
    (action, extra = {}) =>
    ([row]) =>
      onAction(action, { row, ...extra });

  return [
    {
      id: 'edit',
      label: __('Edit', '@@text_domain'),
      icon: pencil,
      isEligible: (row) => row.kind !== 'link' && canEdit(row),
      callback: ([row]) => {
        window.location.href = editLink(row.edit_link, from);
      },
    },
    {
      id: 'edit-link',
      label: __('Edit link', '@@text_domain'),
      icon: pencil,
      isEligible: (row) => row.kind === 'link' && row.caps.edit,
      callback: run('edit-link'),
    },
    {
      id: 'rename-shared',
      label: __('Title in this product…', '@@text_domain'),
      icon: pencil,
      isEligible: (row) => row.kind === 'shared' && row.caps.edit,
      callback: run('rename-shared'),
    },
    {
      id: 'view',
      label: __('View on site', '@@text_domain'),
      icon: seen,
      isEligible: (row) => row.kind !== 'link' && !!row.link,
      callback: ([row]) => window.open(row.link, '_blank', 'noopener'),
    },
    {
      id: 'new-article',
      label: __('New article here', '@@text_domain'),
      icon: plus,
      isEligible: (row) => row.kind === 'collection' && row.caps.edit,
      callback: ([row]) => onAction('new-article', { collection: row }),
    },
    {
      id: 'add-shared',
      label: __('Add shared article…', '@@text_domain'),
      icon: share,
      isEligible: (row) => row.kind === 'collection' && row.caps.edit,
      callback: ([row]) => onAction('add-shared', { collection: row }),
    },
    {
      id: 'add-link',
      label: __('Add link…', '@@text_domain'),
      icon: linkIcon,
      isEligible: (row) => row.kind === 'collection' && row.caps.edit,
      callback: ([row]) => onAction('add-link', { collection: row }),
    },
    {
      id: 'move',
      label: __('Move to…', '@@text_domain'),
      icon: file,
      supportsBulk: true,
      isEligible: (row) =>
        (row.kind === 'article' || (row.kind === 'collection' && products.length > 1)) &&
        row.caps.edit,
      callback: (rows, { onActionPerformed } = {}) =>
        onAction('move-dialog', { rows, onDone: onActionPerformed }),
    },
    {
      id: 'move-up',
      label: __('Move up', '@@text_domain'),
      icon: arrowUp,
      isEligible: (row) => row.caps.edit && !!neighbour(row, -1),
      callback: ([row]) => onAction('nudge', { row, neighbour: neighbour(row, -1), dir: -1 }),
    },
    {
      id: 'move-down',
      label: __('Move down', '@@text_domain'),
      icon: arrowDown,
      isEligible: (row) => row.caps.edit && !!neighbour(row, 1),
      callback: ([row]) => onAction('nudge', { row, neighbour: neighbour(row, 1), dir: 1 }),
    },
    {
      id: 'make-shared',
      label: __('Make shared', '@@text_domain'),
      icon: share,
      isEligible: (row) => row.kind === 'article' && !row.shared && row.caps.edit,
      callback: run('make-shared'),
    },
    {
      id: 'duplicate',
      label: __('Duplicate', '@@text_domain'),
      icon: copy,
      isEligible: (row) => ['product', 'collection', 'article'].includes(row.kind) && row.caps.edit,
      callback: run('duplicate'),
    },
    {
      id: 'export',
      label: __('Export as HTML', '@@text_domain'),
      icon: download,
      isEligible: (row) => row.kind === 'product',
      callback: ([row]) => onAction('export', { product: row }),
    },
    {
      id: 'trash',
      label: (rows) =>
        rows.length === 1 && (rows[0].kind === 'shared' || rows[0].kind === 'link')
          ? // translators: %s - product title.
            sprintf(__('Remove from %s', '@@text_domain'), title(product && product.title))
          : __('Move to trash', '@@text_domain'),
      icon: trash,
      isDestructive: true,
      supportsBulk: true,
      isEligible: (row) => row.caps.delete,
      callback: (rows, { onActionPerformed } = {}) => {
        onAction('trash', { rows });
        if (onActionPerformed) {
          onActionPerformed(rows);
        }
      },
    },
  ];
}

/**
 * The same actions as a menu, for rows that live outside DataViews such as the open product.
 */
export function ActionsMenu({ item, actions, label, toggleProps }) {
  const eligible = actions.filter((a) => a.isEligible(item));
  const destructive = eligible.filter((a) => a.isDestructive);
  const rest = eligible.filter((a) => !a.isDestructive);

  return (
    <DropdownMenu
      icon={moreHorizontal}
      label={label}
      toggleProps={toggleProps}
      popoverProps={{ placement: 'bottom-end' }}
    >
      {({ onClose }) =>
        [rest, destructive].map((group) =>
          group.length ? (
            <MenuGroup key={group[0].id}>
              {group.map((a) => (
                <MenuItem
                  key={a.id}
                  icon={a.icon}
                  isDestructive={a.isDestructive}
                  onClick={() => {
                    onClose();
                    a.callback([item]);
                  }}
                >
                  {typeof a.label === 'function' ? a.label([item]) : a.label}
                </MenuItem>
              ))}
            </MenuGroup>
          ) : null
        )
      }
    </DropdownMenu>
  );
}
