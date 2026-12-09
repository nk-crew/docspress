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
  external,
  plus,
  postList,
  share,
} from '@wordpress/icons';

import { ActionsMenu } from './actions';
import { canOpenDocs, getPresentation, screens } from './screens';
import { config, title } from './utils';

const pathOf = (view) => (typeof view === 'number' ? `/documentation/${view}` : '/');

const navigationGroups = {
  content: __('Content', '@@text_domain'),
  inbox: __('Inbox', '@@text_domain'),
  configuration: __('Configuration', '@@text_domain'),
};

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
          path === '/' ? undefined : `[data-docspress-destination="documentation-${view}"]`,
      });
    }
  }, [path, view, hidden, location.path, goTo]);

  useEffect(() => {
    if (location.path !== path) {
      return;
    }
    if (path === '/' && !hidden && typeof previous.current === 'number') {
      root.current
        ?.querySelector(`[data-docspress-destination="documentation-${previous.current}"]`)
        ?.focus();
    }
    previous.current = view;
  }, [path, view, hidden, location.path, root]);

  return null;
}

function Item({
  icon,
  label,
  count,
  selected,
  drill,
  opensEditor,
  destination,
  href,
  onClick,
  dropProps,
}) {
  const Control = href ? 'a' : 'button';
  return (
    <li>
      <Control
        href={href}
        type={href ? undefined : 'button'}
        className={`docspress-manager-nav__item${count !== undefined ? ' has-count' : ''}`}
        aria-current={selected ? 'true' : undefined}
        data-docspress-destination={destination}
        onClick={onClick}
        {...dropProps}
      >
        {icon ? <Icon icon={icon} size={24} /> : null}
        <span className="docspress-manager-nav__label">{label}</span>
        {count !== undefined ? <span className="docspress-manager-nav__count">{count}</span> : null}
        {drill ? (
          <Icon className="docspress-manager-nav__suffix" icon={chevronRight} size={24} />
        ) : null}
        {opensEditor ? (
          <Icon className="docspress-manager-nav__external" icon={external} size={24} />
        ) : null}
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

function DocumentationActions({ documentation, actions }) {
  return (
    <ActionsMenu
      item={{ ...documentation, kind: 'documentation', parent: 0 }}
      actions={actions}
      // translators: %s - documentation title.
      label={sprintf(
        __('Actions for documentation %s', '@@text_domain'),
        title(documentation.title)
      )}
      toggleProps={{ size: 'compact', className: 'docspress-manager-nav__button' }}
    />
  );
}

export default function Sidebar({
  tree,
  single,
  view,
  collection,
  feedbackCount,
  isMobile,
  hidden,
  onSelect,
  onBack,
  onAdd,
  documentationActions,
  dragging,
  onDropOnCollection,
}) {
  const root = useRef(null);
  const panel = view === single?.id ? null : view;
  const open = typeof view === 'number' ? tree?.docs.find((p) => p.id === view) : null;
  // The documentation panel keeps its content while it slides out after Back.
  const last = useRef(open);
  if (open) {
    last.current = open;
  }
  const documentation = open || last.current;
  const groups = tree ? [{ id: 0, name: '' }, ...tree.groups] : [];
  const navigation = { content: [], inbox: [], configuration: [] };
  screens.forEach((screen) => {
    if (screen.allowed && !screen.setting) {
      const { group } = getPresentation(screen.slug) ?? {};
      (Object.hasOwn(navigation, group) ? navigation[group] : navigation.configuration).push(
        screen
      );
    }
  });
  const counts = new Map([
    ['shared', tree?.shared],
    ['feedback', feedbackCount || undefined],
  ]);

  const dropProps = (target) =>
    dragging && dragging.kind !== 'collection' && dragging.kind !== 'documentation'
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

  const collectionItems = (doc) =>
    doc.collections.map((c) => (
      <Item
        key={c.id}
        icon={category}
        label={title(c.title)}
        count={c.count}
        destination={`collection-${c.id}`}
        selected={view === doc.id && collection === c.id}
        drill={isMobile}
        onClick={() => onSelect({ view: doc.id, collection: c.id })}
        dropProps={dropProps(c)}
      />
    ));

  return (
    <Navigator initialPath={pathOf(panel)} className="docspress-manager-nav">
      <FollowView view={panel} hidden={hidden} root={root} />

      <Navigator.Screen path="/" ref={root}>
        <Header
          title={__('Docs', '@@text_domain')}
          actions={
            tree ? (
              <>
                <DropdownMenu
                  icon={plus}
                  label={__('Add new', '@@text_domain')}
                  toggleProps={{ size: 'compact', className: 'docspress-manager-nav__button' }}
                  popoverProps={{ placement: 'bottom-end' }}
                >
                  {({ onClose }) => (
                    <MenuGroup>
                      <MenuItem
                        icon={single ? category : box}
                        onClick={() => {
                          onClose();
                          onAdd(
                            single
                              ? { kind: 'collection', documentation: single }
                              : { kind: 'documentation' }
                          );
                        }}
                      >
                        {single
                          ? __('New collection', '@@text_domain')
                          : __('New documentation', '@@text_domain')}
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
                {single?.caps.edit ? (
                  <DocumentationActions
                    documentation={single}
                    actions={documentationActions.filter(
                      ({ id }) => id === 'edit' || id === 'export'
                    )}
                  />
                ) : null}
              </>
            ) : null
          }
        />
        {Object.entries(navigation)
          .filter(([, items]) => items.length)
          .map(([group, items]) => (
            <div className="docspress-manager-nav__section" key={group}>
              <p className="docspress-manager-nav__group" id={`docspress-nav-${group}`}>
                {navigationGroups[group]}
              </p>
              <ul aria-labelledby={`docspress-nav-${group}`}>
                {items.map((screen) => {
                  const { slug, view: screenView, href } = screen;
                  const isRoot = slug === 'docs';
                  const destination = isRoot && single ? 'all-articles' : screen.destination;
                  const target = isRoot ? single?.id ?? null : screenView;
                  return (
                    <Item
                      key={slug}
                      icon={getPresentation(slug)?.icon || postList}
                      label={isRoot && single ? __('All articles', '@@text_domain') : screen.title}
                      count={counts.get(slug)}
                      destination={destination}
                      selected={!href && view === target && (!isRoot || (!isMobile && !collection))}
                      drill={isMobile && !href}
                      opensEditor={slug === 'templates'}
                      href={href || undefined}
                      onClick={
                        href
                          ? undefined
                          : () =>
                              onSelect({
                                view: target,
                                collection: null,
                                canvas: isRoot,
                              })
                      }
                    />
                  );
                })}
              </ul>
            </div>
          ))}
        {tree?.docs.length ? (
          <div className="docspress-manager-nav__separator" aria-hidden="true" />
        ) : null}
        <ul className="docspress-manager-nav__list" aria-label={__('Docs', '@@text_domain')}>
          {single ? collectionItems(single) : null}
          {groups.map((group) => {
            const docs = tree.docs.filter((p) => p.id !== single?.id && p.group === group.id);
            if (!docs.length) {
              return null;
            }
            return [
              group.id ? (
                <li key={`g${group.id}`} className="docspress-manager-nav__group">
                  {title(group.name)}
                </li>
              ) : null,
              ...docs.map((p) => (
                <Item
                  key={p.id}
                  icon={box}
                  label={title(p.title)}
                  count={p.count}
                  drill
                  destination={`documentation-${p.id}`}
                  onClick={() => onSelect({ view: p.id, collection: null })}
                />
              )),
            ];
          })}
        </ul>
        {canOpenDocs ? (
          <>
            <div className="docspress-manager-nav__separator" aria-hidden="true" />
            <ul aria-label={__('Other docs screens', '@@text_domain')}>
              <Item
                icon={postList}
                label={__('Classic docs list', '@@text_domain')}
                href={config.classicUrl}
              />
            </ul>
          </>
        ) : null}
      </Navigator.Screen>

      <Navigator.Screen path="/documentation/:id">
        {documentation ? (
          <>
            <Header
              title={title(documentation.title)}
              onBack={onBack}
              actions={
                <>
                  <Button
                    size="compact"
                    icon={plus}
                    // translators: %s - documentation title.
                    label={sprintf(
                      __('New collection in %s', '@@text_domain'),
                      title(documentation.title)
                    )}
                    className="docspress-manager-nav__button"
                    onClick={() => onAdd({ kind: 'collection', documentation })}
                  />
                  <DocumentationActions
                    documentation={documentation}
                    actions={documentationActions}
                  />
                </>
              }
            />
            <ul
              className="docspress-manager-nav__list"
              // translators: %s - documentation title.
              aria-label={sprintf(
                __('Collections in %s', '@@text_domain'),
                title(documentation.title)
              )}
            >
              <Item
                icon={postList}
                label={__('All articles', '@@text_domain')}
                count={documentation.count}
                destination="all-articles"
                selected={!isMobile && !collection}
                drill={isMobile}
                onClick={() => onSelect({ view: documentation.id, collection: null, canvas: true })}
              />
              {collectionItems(documentation)}
            </ul>
          </>
        ) : null}
      </Navigator.Screen>
    </Navigator>
  );
}
