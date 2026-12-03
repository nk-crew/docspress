import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useLayoutEffect, useRef } from '@wordpress/element';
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
  comment,
  plus,
  postList,
  settings,
  share,
} from '@wordpress/icons';

import { ActionsMenu } from './actions';
import { config, title } from './utils';

const pathOf = (view) => (typeof view === 'number' ? `/product/${view}` : '/');

// Navigator keeps its own location; the app's view decides which panel shows.
function FollowView({ view, hidden, root }) {
  const { location, goTo } = useNavigator();
  const previous = useRef(view);
  const path = pathOf(view);

  useLayoutEffect(() => {
    if (location.path !== path) {
      goTo(path, {
        isBack: path === '/',
        skipFocus: hidden,
        focusTargetSelector:
          path === '/' ? undefined : `[data-docspress-destination="product-${view}"]`,
      });
    }
  }, [path, view, hidden, location.path, goTo]);

  useEffect(() => {
    if (location.path !== path) {
      return;
    }
    if (path === '/' && !hidden && typeof previous.current === 'number') {
      root.current
        ?.querySelector(`[data-docspress-destination="product-${previous.current}"]`)
        ?.focus();
    }
    previous.current = view;
  }, [path, view, hidden, location.path, root]);

  return null;
}

function Item({ icon, label, count, selected, drill, destination, href, onClick, dropProps }) {
  const Control = href ? 'a' : 'button';
  return (
    <li>
      <Control
        href={href}
        type={href ? undefined : 'button'}
        className="docspress-manager-nav__item"
        aria-current={selected ? 'true' : undefined}
        data-docspress-destination={destination}
        onClick={onClick}
        {...dropProps}
      >
        {icon ? <Icon icon={icon} size={24} /> : null}
        <span className="docspress-manager-nav__label">{label}</span>
        {count !== undefined ? <span className="docspress-manager-nav__count">{count}</span> : null}
        {drill ? <Icon icon={chevronRight} size={24} /> : null}
      </Control>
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
  isMobile,
  hidden,
  onSelect,
  onBack,
  onAdd,
  productActions,
  dragging,
  onDropOnCollection,
}) {
  const root = useRef(null);
  const open = typeof view === 'number' ? tree?.products.find((p) => p.id === view) : null;
  // The product panel keeps its content while it slides out after Back.
  const last = useRef(open);
  if (open) {
    last.current = open;
  }
  const product = open || last.current;
  const groups = tree ? [{ id: 0, name: '' }, ...tree.groups] : [];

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
      <FollowView view={view} hidden={hidden} root={root} />

      <Navigator.Screen path="/" ref={root}>
        <Header
          title={__('Docs', '@@text_domain')}
          actions={
            tree ? (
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
            ) : null
          }
        />
        <ul aria-label={__('DocsPress', '@@text_domain')}>
          <Item
            icon={postList}
            label={__('Products', '@@text_domain')}
            destination="products"
            selected={!isMobile && !view}
            drill={isMobile}
            onClick={() => onSelect({ view: null, collection: null, canvas: true })}
          />
          <Item
            icon={share}
            label={__('Shared articles', '@@text_domain')}
            count={tree?.shared}
            destination="shared"
            selected={view === 'shared'}
            drill={isMobile}
            onClick={() => onSelect({ view: 'shared', collection: null })}
          />
          {config.feedbackUrl ? (
            <Item
              icon={comment}
              label={__('Feedback', '@@text_domain')}
              href={config.feedbackUrl}
            />
          ) : null}
          {config.settingsUrl ? (
            <Item
              icon={settings}
              label={__('Settings', '@@text_domain')}
              href={config.settingsUrl}
            />
          ) : null}
        </ul>
        {tree?.products.length ? (
          <div className="docspress-manager-nav__separator" aria-hidden="true" />
        ) : null}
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
                  destination={`product-${p.id}`}
                  onClick={() => onSelect({ view: p.id, collection: null })}
                />
              )),
            ];
          })}
        </ul>
        <div className="docspress-manager-nav__separator" aria-hidden="true" />
        <ul aria-label={__('Other docs screens', '@@text_domain')}>
          {config.categoriesUrl ? (
            <Item
              icon={category}
              label={__('Categories', '@@text_domain')}
              href={config.categoriesUrl}
            />
          ) : null}
          <Item
            icon={postList}
            label={__('Classic docs list', '@@text_domain')}
            href={config.classicUrl}
          />
        </ul>
      </Navigator.Screen>

      <Navigator.Screen path="/product/:id">
        {product ? (
          <>
            <Header
              title={title(product.title)}
              onBack={onBack}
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
                destination="all-articles"
                selected={!isMobile && !collection}
                drill={isMobile}
                onClick={() => onSelect({ view: product.id, collection: null, canvas: true })}
              />
              {product.collections.map((c) => (
                <Item
                  key={c.id}
                  icon={category}
                  label={title(c.title)}
                  count={c.count}
                  destination={`collection-${c.id}`}
                  selected={collection === c.id}
                  drill={isMobile}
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
