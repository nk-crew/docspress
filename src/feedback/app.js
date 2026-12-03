import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { Button, SnackbarList, Spinner } from '@wordpress/components';

import { DataViews } from '@wordpress/dataviews';
import { Icon, inbox } from '@wordpress/icons';

import { errorMessage, title } from '../manager/utils';

import { api } from './api';
import Detail from './detail';
import { STATUSES, VOTE_LABELS, VoteIcon, config, formatTime } from './utils';

const TABS = [['all', __('All', '@@text_domain')], ...Object.entries(STATUSES)];

const DEFAULT_VIEW = {
  type: 'table',
  search: '',
  page: 1,
  perPage: 20,
  sort: { field: 'date', direction: 'desc' },
  titleField: 'comment',
  fields: ['status', 'assignee', 'date'],
  filters: [],
  layout: {},
};

function readLocation() {
  const params = new URLSearchParams(window.location.search);
  const status = params.get('status');

  return {
    status: STATUSES[status] ? status : 'all',
    id: parseInt(params.get('id'), 10) || null,
  };
}

function writeLocation(status, id) {
  const url = new URL(window.location.href);
  ['status', 'id'].forEach((key) => url.searchParams.delete(key));
  if (status !== 'all') {
    url.searchParams.set('status', status);
  }
  if (id) {
    url.searchParams.set('id', id);
  }
  window.history.replaceState(null, '', url.toString());
}

// The Docs menu shows the number of new entries; keep it in step with the inbox.
function syncMenuCount(count) {
  const link = document.querySelector('#adminmenu a[href$="page=docspress-feedback"]');
  if (!link) {
    return;
  }
  let badge = link.querySelector('.awaiting-mod');
  if (!count) {
    if (badge) {
      badge.remove();
    }
    return;
  }
  if (!badge) {
    badge = document.createElement('span');
    badge.innerHTML = '<span class="pending-count"></span>';
    link.append(' ', badge);
  }
  badge.className = `awaiting-mod count-${count}`;
  badge.firstChild.textContent = count.toLocaleString();
}

function emptyHint() {
  if (!config.buttonsOn) {
    return __(
      'Readers do not see “Was this page helpful?” right now. Turn on “Display Feedback Buttons” in Docs → Settings → Single Document.',
      '@@text_domain'
    );
  }
  if (!config.suggestionsOn) {
    return __(
      'Readers can only vote right now. Turn on “Display Suggestion Form After Like” in Docs → Settings → Single Document so they can write what to improve.',
      '@@text_domain'
    );
  }
  return __(
    'Readers answer “Was this page helpful?” at the end of every article. What they write shows up here.',
    '@@text_domain'
  );
}

const filterValue = (view, field) => {
  const filter = (view.filters || []).find((f) => f.field === field);
  return filter && filter.value !== undefined && filter.value !== '' ? filter.value : null;
};

export default function App() {
  const initial = useRef(readLocation()).current;
  const [status, setStatus] = useState(initial.status);
  const [view, setView] = useState(DEFAULT_VIEW);
  const [list, setList] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [openId, setOpenId] = useState(initial.id);
  const [entry, setEntry] = useState(null);
  const listRequest = useRef(0);
  const entryRequest = useRef(0);
  const opener = useRef(null);
  const tabsRef = useRef(null);

  const { createSuccessNotice, createErrorNotice, removeNotice } = useDispatch(noticesStore);
  const snackbars = useSelect(
    (select) =>
      select(noticesStore)
        .getNotices()
        .filter((n) => n.type === 'snackbar'),
    []
  );

  const query = useMemo(
    () => ({
      status,
      article: filterValue(view, 'article') || 0,
      vote: filterValue(view, 'vote') || '',
      search: view.search || '',
      page: view.page,
      per_page: view.perPage,
      order: view.sort && view.sort.direction === 'asc' ? 'asc' : 'desc',
    }),
    [status, view]
  );

  const loadList = useCallback(() => {
    listRequest.current += 1;
    const request = listRequest.current;
    setIsLoading(true);
    return api
      .list(query)
      .then((data) => {
        if (request === listRequest.current) {
          // A change can empty the last page; step back to a page that still has entries.
          if (!data.items.length && query.page > 1) {
            setView((current) =>
              current.page === query.page ? { ...current, page: current.page - 1 } : current
            );
          }
          setList(data);
          setLoadError('');
          syncMenuCount(data.counts.new);
        }
      })
      .catch((error) => request === listRequest.current && setLoadError(errorMessage(error)))
      .finally(() => request === listRequest.current && setIsLoading(false));
  }, [query]);

  const loadEntry = useCallback((id) => {
    entryRequest.current += 1;
    const request = entryRequest.current;
    return api
      .entry(id)
      .then((data) => request === entryRequest.current && setEntry(data))
      .catch((error) => {
        if (request === entryRequest.current) {
          setOpenId(null);
          createErrorNotice(errorMessage(error), { type: 'snackbar' });
        }
      });
  }, []);

  useEffect(() => {
    loadList();
  }, [loadList]);

  const loadListRef = useRef(loadList);
  loadListRef.current = loadList;

  useEffect(() => {
    writeLocation(status, openId);
    setEntry(null);
    if (openId) {
      loadEntry(openId);
    } else {
      entryRequest.current += 1;
    }
  }, [openId, status, loadEntry]);

  // Someone else may have worked the inbox while this tab was in the background.
  useEffect(() => {
    const onFocus = () => {
      loadList();
      if (openId) {
        loadEntry(openId);
      }
    };
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  }, [loadList, loadEntry, openId]);

  // Replies to a save land after the person may have opened another entry.
  const openRef = useRef(openId);
  openRef.current = openId;

  const open = (item) => {
    opener.current = document.activeElement;
    setOpenId(item.id);
  };

  const closeDetail = () => setOpenId(null);

  // On narrow screens the list is hidden while details are open, so focus returns once it shows again.
  useEffect(() => {
    const back = opener.current;
    if (!openId && back) {
      opener.current = null;
      if (back.isConnected) {
        back.focus();
      }
    }
  }, [openId]);

  const onUpdate = (change) => {
    const id = openId;
    return api
      .update(id, change)
      .then((data) => {
        if (data.id === openRef.current) {
          setEntry(data);
        }
        createSuccessNotice(
          change.status
            ? __('Status changed.', '@@text_domain')
            : __('Assignee changed.', '@@text_domain'),
          { type: 'snackbar' }
        );
        return loadListRef.current();
      })
      .catch((error) => {
        createErrorNotice(errorMessage(error), { type: 'snackbar' });
        return id === openRef.current ? loadEntry(id) : null;
      });
  };

  const onNote = (text, request) =>
    api
      .note(openId, text, request)
      .then((data) => {
        if (data.id === openRef.current) {
          setEntry(data);
        }
        createSuccessNotice(__('Note added.', '@@text_domain'), { type: 'snackbar' });
        return true;
      })
      .catch((error) => {
        createErrorNotice(errorMessage(error), { type: 'snackbar' });
        return false;
      });

  const fields = useMemo(
    () => [
      {
        id: 'vote',
        label: __('Answer', '@@text_domain'),
        elements: Object.keys(VOTE_LABELS).map((value) => ({ value, label: VOTE_LABELS[value] })),
        filterBy: { operators: ['is'], isPrimary: true },
        enableSorting: false,
        enableHiding: false,
        getValue: ({ item }) => item.vote,
      },
      {
        id: 'comment',
        label: __('Comment', '@@text_domain'),
        enableSorting: false,
        enableHiding: false,
        getValue: ({ item }) => item.comment,
        render: ({ item }) => (
          <span className="docspress-feedback-row" data-open={item.id === openId || undefined}>
            <VoteIcon vote={item.vote} />
            <span>
              <span className="docspress-feedback-comment">{item.comment}</span>
              <span className="docspress-feedback-muted docspress-feedback-article">
                {item.article ? title(item.article.title) : __('Deleted article', '@@text_domain')}
              </span>
            </span>
          </span>
        ),
      },
      {
        id: 'article',
        label: __('Article', '@@text_domain'),
        elements: list
          ? list.articles.map((article) => ({ value: article.id, label: title(article.title) }))
          : [],
        filterBy: { operators: ['is'], isPrimary: true },
        enableSorting: false,
        enableHiding: false,
        getValue: ({ item }) => (item.article ? item.article.id : 0),
        render: ({ item }) => (
          <span className="docspress-feedback-muted">
            {item.article ? title(item.article.title) : __('Deleted article', '@@text_domain')}
          </span>
        ),
      },
      {
        id: 'status',
        label: __('Status', '@@text_domain'),
        enableSorting: false,
        getValue: ({ item }) => item.status,
        render: ({ item }) => (
          <span className="docspress-feedback-status" data-status={item.status}>
            {STATUSES[item.status] || item.status}
          </span>
        ),
      },
      {
        id: 'assignee',
        label: __('Assignee', '@@text_domain'),
        enableSorting: false,
        getValue: ({ item }) => (item.assignee ? item.assignee.name : ''),
        render: ({ item }) =>
          item.assignee ? (
            item.assignee.name
          ) : (
            <span className="docspress-feedback-muted">{__('Unassigned', '@@text_domain')}</span>
          ),
      },
      {
        id: 'date',
        label: __('Received', '@@text_domain'),
        type: 'datetime',
        enableHiding: false,
        getValue: ({ item }) => item.date,
        render: ({ item }) => (
          <span className="docspress-feedback-date">{formatTime(item.date)}</span>
        ),
      },
    ],
    [list, openId]
  );

  const onTabKey = (event) => {
    const index = TABS.findIndex(([key]) => key === status);
    const targets = {
      ArrowRight: (index + 1) % TABS.length,
      ArrowLeft: (index - 1 + TABS.length) % TABS.length,
      Home: 0,
      End: TABS.length - 1,
    };
    if (targets[event.key] === undefined) {
      return;
    }
    const next = TABS[targets[event.key]][0];
    event.preventDefault();
    setStatus(next);
    setView((current) => ({ ...current, page: 1 }));
    const button = tabsRef.current && tabsRef.current.querySelector(`[data-tab="${next}"]`);
    if (button) {
      button.focus();
    }
  };

  if (loadError && !list) {
    return (
      <div className="docspress-feedback-empty">
        <h3>{__('The feedback could not be loaded', '@@text_domain')}</h3>
        <p>{loadError}</p>
      </div>
    );
  }

  if (!list) {
    return (
      <div className="docspress-feedback-loading">
        <Spinner />
      </div>
    );
  }

  const filtered = status !== 'all' || query.article || query.vote || query.search;

  return (
    <>
      <div className="docspress-feedback-inbox" data-open={openId ? 'true' : 'false'}>
        <div className="docspress-feedback-list">
          <div className="docspress-feedback-list__head">
            <div>
              <h1>{__('Feedback', '@@text_domain')}</h1>
              <p>{__('What readers wrote under “Was this page helpful?”.', '@@text_domain')}</p>
            </div>
            {config.settingsUrl ? (
              <Button
                __next40pxDefaultSize
                variant="tertiary"
                href={config.settingsUrl}
                onClick={() => {
                  try {
                    // The settings screen opens the tab it finds here.
                    window.localStorage.setItem('activetab', '#docspress_single');
                  } catch (e) {
                    // Without storage the settings open on their first tab.
                  }
                }}
              >
                {__('Email notifications', '@@text_domain')}
              </Button>
            ) : null}
          </div>

          {list.counts.all ? (
            <>
              <div
                className="docspress-feedback-tabs"
                role="tablist"
                aria-label={__('Status', '@@text_domain')}
                ref={tabsRef}
              >
                {TABS.map(([key, label]) => (
                  <button
                    key={key}
                    type="button"
                    role="tab"
                    data-tab={key}
                    aria-selected={status === key}
                    tabIndex={status === key ? 0 : -1}
                    onKeyDown={onTabKey}
                    onClick={() => {
                      setStatus(key);
                      setView((current) => ({ ...current, page: 1 }));
                    }}
                  >
                    {label}
                    <small>{(list.counts[key] || 0).toLocaleString()}</small>
                  </button>
                ))}
              </div>
              <DataViews
                data={list.items}
                fields={fields}
                view={view}
                onChangeView={setView}
                actions={[]}
                isLoading={isLoading}
                paginationInfo={{ totalItems: list.total, totalPages: list.pages }}
                getItemId={(item) => String(item.id)}
                defaultLayouts={{ table: {} }}
                searchLabel={__('Search feedback', '@@text_domain')}
                onClickItem={open}
                isItemClickable={() => true}
                empty={
                  <div className="docspress-feedback-empty">
                    <h3>{__('Nothing here', '@@text_domain')}</h3>
                    <p>
                      {filtered
                        ? __('No feedback matches this status and these filters.', '@@text_domain')
                        : __('No feedback yet.', '@@text_domain')}
                    </p>
                  </div>
                }
              />
            </>
          ) : (
            <div className="docspress-feedback-empty is-start">
              <Icon icon={inbox} size={48} />
              <h3>{__('No feedback yet', '@@text_domain')}</h3>
              <p>{emptyHint()}</p>
            </div>
          )}
        </div>

        {openId ? (
          <Detail
            id={openId}
            entry={entry && entry.id === openId ? entry : null}
            team={list.team}
            onClose={closeDetail}
            onUpdate={onUpdate}
            onNote={onNote}
            onCopied={() =>
              createSuccessNotice(__('Email copied.', '@@text_domain'), { type: 'snackbar' })
            }
          />
        ) : null}
      </div>

      <SnackbarList
        className="docspress-feedback-snackbars"
        notices={snackbars}
        onRemove={removeNotice}
      />
    </>
  );
}
