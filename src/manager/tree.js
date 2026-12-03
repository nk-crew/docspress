import { __, sprintf } from '@wordpress/i18n';
import { useRef } from '@wordpress/element';
import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';

import { Icon, box, category, chevronRight, plus, share } from '@wordpress/icons';

import { title } from './utils';

/**
 * Products, grouped by product group, with their collections, and the shared library.
 * Keyboard follows the WAI tree pattern: arrows move, Right/Left expand and collapse, Enter opens.
 */
export default function Tree({
  tree,
  view,
  expanded,
  onToggle,
  onSelect,
  onSelectCollection,
  onAdd,
  onDropOnCollection,
  dragging,
}) {
  const ref = useRef();
  const current = typeof view === 'number' ? tree.products.find((p) => p.id === view) : null;

  const nodes = () => [...ref.current.querySelectorAll('[data-tree-node]')];
  const focusNode = (node) => {
    if (node) {
      nodes().forEach((n) => n.setAttribute('tabindex', '-1'));
      node.setAttribute('tabindex', '0');
      node.focus();
    }
  };

  const onKeyDown = (event) => {
    const node = event.target.closest('[data-tree-node]');
    if (!node || event.target !== node) {
      return;
    }

    const list = nodes();
    const index = list.indexOf(node);
    const productId = parseInt(node.dataset.product, 10);
    const isProduct = node.dataset.treeNode === 'product';

    switch (event.key) {
      case 'ArrowDown':
        focusNode(list[index + 1]);
        break;
      case 'ArrowUp':
        focusNode(list[index - 1]);
        break;
      case 'Home':
        focusNode(list[0]);
        break;
      case 'End':
        focusNode(list[list.length - 1]);
        break;
      case 'ArrowRight':
        if (isProduct && !expanded.has(productId)) {
          onToggle(productId);
        } else if (isProduct) {
          focusNode(list[index + 1]);
        }
        break;
      case 'ArrowLeft':
        if (isProduct && expanded.has(productId)) {
          onToggle(productId);
        } else if (!isProduct && productId) {
          focusNode(
            list.find(
              (n) =>
                n.dataset.treeNode === 'product' && parseInt(n.dataset.product, 10) === productId
            )
          );
        }
        break;
      case 'Enter':
      case ' ':
        node.click();
        break;
      default:
        return;
    }

    event.preventDefault();
  };

  const groups = [{ id: 0, name: '' }, ...tree.groups];
  const firstFocusable =
    view === 'shared' ? 'shared' : view || (tree.products[0] && tree.products[0].id);

  const dropProps = (collection) =>
    dragging
      ? {
          onDragOver: (event) => {
            event.preventDefault();
            event.currentTarget.classList.add('is-drop');
          },
          onDragLeave: (event) => event.currentTarget.classList.remove('is-drop'),
          onDrop: (event) => {
            event.preventDefault();
            event.currentTarget.classList.remove('is-drop');
            onDropOnCollection(collection);
          },
        }
      : {};

  return (
    <div className="docspress-manager-tree" ref={ref}>
      <div className="docspress-manager-tree__head">
        <h1>{__('Docs', '@@text_domain')}</h1>
        <DropdownMenu
          icon={plus}
          label={__('Add new', '@@text_domain')}
          popoverProps={{ placement: 'bottom-end' }}
        >
          {({ onClose }) => (
            <MenuGroup>
              <MenuItem
                icon={box}
                onClick={() => {
                  onClose();
                  onAdd({ kind: 'product' });
                }}
              >
                {__('New product', '@@text_domain')}
              </MenuItem>
              {current ? (
                <MenuItem
                  icon={category}
                  onClick={() => {
                    onClose();
                    onAdd({ kind: 'collection', product: current });
                  }}
                >
                  {
                    // translators: %s - product title.
                    sprintf(__('New collection in %s', '@@text_domain'), title(current.title))
                  }
                </MenuItem>
              ) : null}
              <MenuItem
                icon={share}
                onClick={() => {
                  onClose();
                  onAdd({ kind: 'shared' });
                }}
              >
                {__('New shared article', '@@text_domain')}
              </MenuItem>
            </MenuGroup>
          )}
        </DropdownMenu>
      </div>

      {/* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions */}
      <ul role="tree" aria-label={__('Products', '@@text_domain')} onKeyDown={onKeyDown}>
        {groups.map((group) => {
          const products = tree.products.filter((p) => p.group === group.id);
          if (!products.length) {
            return null;
          }

          return [
            group.id ? (
              <li key={`g${group.id}`} role="none" className="docspress-manager-tree__group">
                {title(group.name)}
              </li>
            ) : null,
            ...products.map((p) => {
              const open = expanded.has(p.id);
              return (
                <li key={p.id} role="none">
                  <div
                    role="treeitem"
                    data-tree-node="product"
                    data-product={p.id}
                    tabIndex={firstFocusable === p.id ? 0 : -1}
                    aria-expanded={open}
                    aria-selected={view === p.id}
                    className="docspress-manager-tree__node"
                    onClick={() => onSelect(p.id)}
                    onKeyDown={() => {}}
                  >
                    <button
                      type="button"
                      tabIndex={-1}
                      className="docspress-manager-tree__chevron"
                      aria-label={
                        open ? __('Collapse', '@@text_domain') : __('Expand', '@@text_domain')
                      }
                      onClick={(event) => {
                        event.stopPropagation();
                        onToggle(p.id);
                      }}
                    >
                      <Icon icon={chevronRight} size={16} />
                    </button>
                    <Icon icon={box} size={20} />
                    <span className="docspress-manager-tree__label">
                      <strong>{title(p.title)}</strong>
                    </span>
                    <small>{p.count}</small>
                  </div>
                  {open ? (
                    <ul role="group">
                      {p.collections.map((c) => (
                        <li key={c.id} role="none">
                          <div
                            role="treeitem"
                            data-tree-node="collection"
                            data-product={p.id}
                            tabIndex={-1}
                            aria-selected={false}
                            className="docspress-manager-tree__node is-collection"
                            onClick={() => onSelectCollection(p.id, c.id)}
                            onKeyDown={() => {}}
                            {...dropProps(c)}
                          >
                            <span className="docspress-manager-tree__label">{title(c.title)}</span>
                            <small>{c.count}</small>
                          </div>
                        </li>
                      ))}
                      <li role="none">
                        <button
                          type="button"
                          className="docspress-manager-tree__add"
                          onClick={() => onAdd({ kind: 'collection', product: p })}
                        >
                          <Icon icon={plus} size={20} />
                          {__('Add collection', '@@text_domain')}
                        </button>
                      </li>
                    </ul>
                  ) : null}
                </li>
              );
            }),
          ];
        })}
        <li role="none" className="docspress-manager-tree__separator" />
        <li role="none">
          <div
            role="treeitem"
            data-tree-node="shared"
            tabIndex={firstFocusable === 'shared' ? 0 : -1}
            aria-selected={view === 'shared'}
            className="docspress-manager-tree__node"
            onClick={() => onSelect('shared')}
            onKeyDown={() => {}}
          >
            <span className="docspress-manager-tree__chevron" />
            <Icon icon={share} size={20} />
            <span className="docspress-manager-tree__label">
              <strong>{__('Shared articles', '@@text_domain')}</strong>
            </span>
            <small>{tree.shared}</small>
          </div>
        </li>
      </ul>
      <p className="docspress-manager-tree__note">
        {__(
          'Shared articles are written once and listed in the sidebar of any product.',
          '@@text_domain'
        )}
      </p>
    </div>
  );
}
