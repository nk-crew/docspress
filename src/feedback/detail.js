import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, SelectControl, Spinner, TextareaControl } from '@wordpress/components';

import { close, pencil } from '@wordpress/icons';

import { requestId } from '../manager/api';
import { title } from '../manager/utils';

import { STATUSES, VoteIcon, VOTE_LABELS, formatTime } from './utils';

function CopyEmail({ email, onCopied }) {
  return (
    <Button
      variant="link"
      className="docspress-feedback-detail__copy"
      onClick={() => window.navigator.clipboard.writeText(email).then(onCopied)}
    >
      {__('Copy', '@@text_domain')}
    </Button>
  );
}

const READER_ACTIONS = {
  positive: __('said the page helped', '@@text_domain'),
  negative: __('said the page did not help', '@@text_domain'),
};

function historyText(event) {
  if (event.type === 'status') {
    // translators: %s - status name.
    return sprintf(
      __('set the status to %s', '@@text_domain'),
      STATUSES[event.value] || event.value
    );
  }
  if (event.type === 'assignee') {
    return event.value
      ? // translators: %s - person name.
        sprintf(__('assigned it to %s', '@@text_domain'), event.value)
      : __('removed the assignee', '@@text_domain');
  }
  // translators: %s - note text.
  return sprintf(__('noted: “%s”', '@@text_domain'), event.value);
}

export default function Detail({ id, entry, team, onClose, onUpdate, onNote, onCopied }) {
  const [note, setNote] = useState('');
  const [noteBusy, setNoteBusy] = useState(false);
  const noteRequest = useRef(null);
  const headingRef = useRef(null);

  // Esc closes the details from anywhere on the page, as it does in the prototype.
  useEffect(() => {
    const onKeyDown = (event) => {
      if (
        event.key === 'Escape' &&
        !event.defaultPrevented &&
        !(event.target.tagName === 'TEXTAREA' && event.target.value.trim()) &&
        !document.querySelector('.components-modal__screen-overlay')
      ) {
        event.preventDefault();
        onClose();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [onClose]);

  useEffect(() => {
    setNote('');
    noteRequest.current = null;
    if (headingRef.current) {
      headingRef.current.focus();
    }
  }, [id]);

  const addNote = () => {
    const text = note.trim();
    if (!text || noteBusy) {
      return;
    }
    // The same note keeps its request ID across retries, so the server saves it once.
    noteRequest.current = noteRequest.current || requestId();
    setNoteBusy(true);
    onNote(text, noteRequest.current)
      .then((ok) => {
        if (ok) {
          setNote('');
          noteRequest.current = null;
        }
      })
      .finally(() => setNoteBusy(false));
  };

  const history = entry
    ? [
        ...entry.history.map((event) => ({
          who: event.user,
          what: historyText(event),
          date: event.date,
        })),
        {
          who: __('Reader', '@@text_domain'),
          what: READER_ACTIONS[entry.vote] || __('sent a suggestion', '@@text_domain'),
          date: entry.date,
        },
      ].sort((a, b) => (a.date < b.date ? 1 : -1))
    : [];

  return (
    <aside
      className="docspress-feedback-detail"
      aria-label={__('Feedback details', '@@text_domain')}
    >
      <div className="docspress-feedback-detail__head">
        {entry ? <VoteIcon vote={entry.vote} /> : null}
        <h2 ref={headingRef} tabIndex={-1}>
          {entry ? VOTE_LABELS[entry.vote] || __('Suggestion', '@@text_domain') : ''}
        </h2>
        <Button icon={close} label={__('Close details', '@@text_domain')} onClick={onClose} />
      </div>

      {!entry ? (
        <div className="docspress-feedback-loading">
          <Spinner />
        </div>
      ) : (
        <div className="docspress-feedback-detail__body">
          <blockquote className="docspress-feedback-detail__quote">{entry.comment}</blockquote>

          <dl className="docspress-feedback-detail__facts">
            <dt>{__('Article', '@@text_domain')}</dt>
            <dd>
              {entry.article ? (
                <a href={entry.article.link} target="_blank" rel="noreferrer">
                  {title(entry.article.title)}
                </a>
              ) : (
                <span className="docspress-feedback-muted">
                  {__('Deleted article', '@@text_domain')}
                </span>
              )}
            </dd>
            <dt>{__('From', '@@text_domain')}</dt>
            <dd>
              {entry.name ? <div>{entry.name}</div> : null}
              {entry.email ? (
                <div className="docspress-feedback-detail__email">
                  <span>{entry.email}</span> <CopyEmail email={entry.email} onCopied={onCopied} />
                </div>
              ) : null}
              {!entry.name && !entry.email ? (
                <span className="docspress-feedback-muted">
                  {__('Anonymous reader', '@@text_domain')}
                </span>
              ) : null}
            </dd>
            <dt>{__('Received', '@@text_domain')}</dt>
            <dd>{formatTime(entry.date)}</dd>
          </dl>

          <div className="docspress-feedback-detail__row">
            <SelectControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              label={__('Status', '@@text_domain')}
              value={entry.status}
              options={Object.keys(STATUSES).map((value) => ({ value, label: STATUSES[value] }))}
              onChange={(value) => onUpdate({ status: value })}
            />
            <SelectControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              label={__('Assignee', '@@text_domain')}
              value={entry.assignee ? String(entry.assignee.id) : '0'}
              options={[
                { value: '0', label: __('Unassigned', '@@text_domain') },
                ...team.map((person) => ({ value: String(person.id), label: person.name })),
              ]}
              onChange={(value) => onUpdate({ assignee: parseInt(value, 10) || 0 })}
            />
          </div>

          <form
            className="docspress-feedback-detail__note"
            onSubmit={(event) => {
              event.preventDefault();
              addNote();
            }}
          >
            <TextareaControl
              __nextHasNoMarginBottom
              label={__('Internal note', '@@text_domain')}
              placeholder={__('Only your team sees this', '@@text_domain')}
              value={note}
              onChange={(value) => {
                setNote(value);
                noteRequest.current = null;
              }}
              rows={3}
              disabled={noteBusy}
            />
            <div className="docspress-feedback-detail__note-actions">
              <Button
                __next40pxDefaultSize
                variant="secondary"
                type="submit"
                isBusy={noteBusy}
                disabled={noteBusy || !note.trim()}
                accessibleWhenDisabled
              >
                {__('Add note', '@@text_domain')}
              </Button>
            </div>
          </form>

          <div>
            <h3 className="docspress-feedback-detail__label">{__('History', '@@text_domain')}</h3>
            <ul className="docspress-feedback-detail__history">
              {history.map((event) => (
                <li key={`${event.date}-${event.who}-${event.what}`}>
                  <b>{event.who}</b> {event.what} ·{' '}
                  {formatTime(event.date)}
                </li>
              ))}
            </ul>
          </div>

          {entry.article && entry.article.edit_link ? (
            <Button
              __next40pxDefaultSize
              variant="secondary"
              icon={pencil}
              href={entry.article.edit_link}
              className="docspress-feedback-detail__edit"
            >
              {__('Open the article in the editor', '@@text_domain')}
            </Button>
          ) : null}
        </div>
      )}
    </aside>
  );
}
