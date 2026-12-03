import { __ } from '@wordpress/i18n';
import { useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { Button } from '@wordpress/components';

import { Icon, chevronLeft, wordpress } from '@wordpress/icons';

import { config, title } from './utils';

export default function Layout({
  place,
  single,
  isMobile,
  dialog,
  sidebar,
  fallback,
  onBack,
  children,
}) {
  const showList = isMobile && place.canvas;
  const navigation = useRef(null);
  const list = useRef(null);
  const dashboard = useRef(null);
  const listBack = useRef(null);
  const lastFocused = useRef(null);
  const previous = useRef({ place, isMobile });
  const [iconFailed, setIconFailed] = useState(false);

  useLayoutEffect(() => {
    const { place: from, isMobile: wasMobile } = previous.current;
    previous.current = { place, isMobile };
    if (isMobile !== wasMobile) {
      const active = document.activeElement;
      const focused = active === document.body ? lastFocused.current : active;
      if (isMobile && (showList ? navigation : list).current?.contains(focused)) {
        (showList ? listBack : dashboard).current?.focus();
      } else if (!isMobile && active === document.body && focused && !focused.isConnected) {
        list.current?.focus();
      }
      return;
    }

    if (!isMobile || from.canvas === place.canvas) {
      return;
    }

    if (showList) {
      listBack.current?.focus();
      return;
    }

    let destination = 'docs';
    if (from.view === 'shared') {
      destination = 'shared';
    } else if (from.view === place.view && from.collection) {
      destination = `collection-${from.collection}`;
    } else if (from.view === place.view && from.view) {
      destination = 'all-articles';
    } else if (from.view && !place.view) {
      destination = `documentation-${from.view}`;
    }

    const opener = navigation.current?.querySelector(
      `[data-docspress-destination="${destination}"]`
    );
    (opener || dashboard.current)?.focus();
  }, [isMobile, place, showList]);

  useEffect(() => {
    if (dialog || (!showList && (single || typeof place.view !== 'number'))) {
      return undefined;
    }

    const region = showList ? list : navigation;
    const onEscape = (event) => {
      if (
        event.key === 'Escape' &&
        !event.repeat &&
        !event.defaultPrevented &&
        region.current?.contains(event.target) &&
        !event.target.closest(
          'input, textarea, select, [contenteditable="true"], [aria-expanded="true"]'
        )
      ) {
        event.preventDefault();
        onBack();
      }
    };
    document.addEventListener('keydown', onEscape);
    return () => document.removeEventListener('keydown', onEscape);
  }, [dialog, onBack, place.view, showList, single]);

  return (
    <div
      className={`docspress-manager-layout${isMobile ? ' is-mobile' : ''}`}
      onFocusCapture={(event) => {
        lastFocused.current = event.target;
      }}
    >
      <aside
        ref={navigation}
        className="docspress-manager-sidebar"
        aria-label={__('Docs navigation', '@@text_domain')}
        hidden={showList}
      >
        <div className="docspress-manager-site-hub">
          <Button
            ref={dashboard}
            className="docspress-manager-site-hub__dashboard"
            href={config.dashboardUrl}
            label={__('Go to the Dashboard', '@@text_domain')}
            showTooltip
          >
            {config.siteIconUrl && !iconFailed ? (
              <img src={config.siteIconUrl} alt="" onError={() => setIconFailed(true)} />
            ) : (
              <Icon icon={wordpress} size={32} />
            )}
          </Button>
          {config.siteName ? (
            <span title={title(config.siteName)}>{title(config.siteName)}</span>
          ) : null}
        </div>
        {sidebar}
        {isMobile && !showList ? fallback : null}
      </aside>
      <section
        ref={list}
        className="docspress-manager-frame"
        aria-label={__('Docs list', '@@text_domain')}
        hidden={isMobile && !showList}
        tabIndex={-1}
      >
        {showList ? (
          <div className="docspress-manager-mobile-header">
            <Button
              ref={listBack}
              icon={chevronLeft}
              label={__('Back', '@@text_domain')}
              onClick={onBack}
            />
          </div>
        ) : null}
        {children}
      </section>
    </div>
  );
}
