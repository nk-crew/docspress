import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef } from '@wordpress/element';
import {
  Button,
  DropdownMenu,
  MenuGroup,
  MenuItem,
  Navigator,
  useNavigator,
} from '@wordpress/components';

import {
  Icon,
  box,
  category,
  chevronLeft,
  chevronRight,
  plus,
  postList,
  share,
} from '@wordpress/icons';

import { ActionsMenu } from './actions';
import { title } from './utils';

const pathOf = (view) => (typeof view === 'number' ? `/product/${view}` : '/');

// Navigator keeps its own location; the app's view decides which panel shows.
function FollowView({ view }) {
  const { location, goTo } = useNavigator();
  const path = pathOf(view);

  useEffect(() => {
    if (location.path !== path) {
      goTo(path, { isBack: path === '/' });
    }
  }, [path, location.path, goTo]);

  return null;
}

function Item({ icon, label, count, selected, drill, onClick, dropProps = {} }) {
  return (
    <li>
      <button
        type="button"
        className="docspress-manager-nav__item"
        aria-current={selected ? 'true' : undefined}
        onClick={onClick}
        {...dropProps}
      >
        {icon ? <Icon icon={icon} size={24} /> : null}
        <span className="docspress-manager-nav__label">{label}</span>
        {count !== undefined ? <span className="docspress-manager-nav__count">{count}</span> : null}
        {drill ? <Icon icon={chevronRight} size={24} /> : null}
      </button>
    </li>
  );
}

function Header({ title: heading, onBack, actions }) {
  return (
    <div className="docspress-manager-nav__header">
      {onBack ? (
        <Button
          size="compact"
          icon={chevronLeft}
          label={__('Back', '@@text_domain')}
          className="docspress-manager-nav__button"
          onClick={onBack}
        />
      ) : null}
      <h1 className="docspress-manager-nav__title">{heading}</h1>
      {actions ? <div className="docspress-manager-nav__actions">{actions}</div> : null}
    </div>
  );
}

export default function Sidebar({
  tree,
  view,
  collection,
  onSelect,
  onAdd,
  productActions,
  dragging,
  onDropOnCollection,
}) {
  const open = typeof view === 'number' ? tree.products.find((p) => p.id === view) : null;
  // The product panel keeps its content while it slides out after Back.
  const last = useRef(open);
  if (open) {
    last.current = open;
  }
  const product = open || last.current;
  const groups = [{ id: 0, name: '' }, ...tree.groups];

  const dropProps = (target) =>
    dragging && dragging.kind !== 'collection' && dragging.kind !== 'product'
      ? {
          onDragOver: (event) => {
            event.preventDefault();
            event.currentTarget.classList.add('is-drop');
          },
          onDragLeave: (event) => event.currentTarget.classList.remove('is-drop'),
          onDrop: (event) => {
            event.preventDefault();
            event.currentTarget.classList.remove('is-drop');
            onDropOnCollection(target);
          },
        }
      : {};

  return (
    <Navigator initialPath={pathOf(view)} className="docspress-manager-nav">
      <FollowView view={view} />

      <Navigator.Screen path="/">
        <Header
          title={__('Docs', '@@text_domain')}
          actions={
            <DropdownMenu
              icon={plus}
              label={__('Add new', '@@text_domain')}
              toggleProps={{ size: 'compact', className: 'docspress-manager-nav__button' }}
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
          }
        />
        <ul className="docspress-manager-nav__list" aria-label={__('Products', '@@text_domain')}>
          {groups.map((group) => {
            const products = tree.products.filter((p) => p.group === group.id);
            if (!products.length) {
              return null;
            }
            return [
              group.id ? (
                <li key={`g${group.id}`} className="docspress-manager-nav__group">
                  {title(group.name)}
                </li>
              ) : null,
              ...products.map((p) => (
                <Item
                  key={p.id}
                  icon={box}
                  label={title(p.title)}
                  count={p.count}
                  drill
                  onClick={() => onSelect({ view: p.id, collection: null })}
                />
              )),
            ];
          })}
          <li className="docspress-manager-nav__separator" aria-hidden="true" />
          <Item
            icon={share}
            label={__('Shared articles', '@@text_domain')}
            count={tree.shared}
            selected={view === 'shared'}
            onClick={() => onSelect({ view: 'shared', collection: null })}
          />
        </ul>
        <p className="docspress-manager-nav__note">
          {__(
            'Shared articles are written once and listed in the sidebar of any product.',
            '@@text_domain'
          )}
        </p>
      </Navigator.Screen>

      <Navigator.Screen path="/product/:id">
        {product ? (
          <>
            <Header
              title={title(product.title)}
              onBack={() => onSelect({ view: null, collection: null })}
              actions={
                <>
                  <Button
                    size="compact"
                    icon={plus}
                    // translators: %s - product title.
                    label={sprintf(
                      __('New collection in %s', '@@text_domain'),
                      title(product.title)
                    )}
                    className="docspress-manager-nav__button"
                    onClick={() => onAdd({ kind: 'collection', product })}
                  />
                  <ActionsMenu
                    item={{ ...product, kind: 'product', parent: 0 }}
                    actions={productActions}
                    // translators: %s - product title.
                    label={sprintf(
                      __('Actions for product %s', '@@text_domain'),
                      title(product.title)
                    )}
                    toggleProps={{ size: 'compact', className: 'docspress-manager-nav__button' }}
                  />
                </>
              }
            />
            <ul
              className="docspress-manager-nav__list"
              // translators: %s - product title.
              aria-label={sprintf(__('Collections in %s', '@@text_domain'), title(product.title))}
            >
              <Item
                icon={postList}
                label={__('All articles', '@@text_domain')}
                count={product.count}
                selected={!collection}
                onClick={() => onSelect({ view: product.id, collection: null })}
              />
              {product.collections.map((c) => (
                <Item
                  key={c.id}
                  icon={category}
                  label={title(c.title)}
                  count={c.count}
                  selected={collection === c.id}
                  onClick={() => onSelect({ view: product.id, collection: c.id })}
                  dropProps={dropProps(c)}
                />
              ))}
            </ul>
          </>
        ) : null}
      </Navigator.Screen>
    </Navigator>
  );
}
