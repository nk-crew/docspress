import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
  Button,
  Notice,
  SelectControl,
  Spinner,
  TextControl,
  TextareaControl,
  ToggleControl,
} from '@wordpress/components';

import { feedbackEmailSetting, locationFor, settingsFragment } from './location';
import { getSettingsSection } from './screens';
import { errorMessage, title } from './utils';

const path = '/docspress/v1/manager/settings';
const panelId = (name) => `docspress-settings-${name}`;
const tabId = (name) => `docspress-tab-${name}`;
const isPlainClick = ({ button, metaKey, ctrlKey, shiftKey, altKey }) =>
  !button && !metaKey && !ctrlKey && !shiftKey && !altKey;
const articleGroups = [
  [__('Reading', '@@text_domain'), ['show_comments', 'show_anchor_links']],
  [
    __('Feedback', '@@text_domain'),
    [
      'show_feedback_buttons',
      'show_feedback_buttons_likes',
      'show_feedback_suggestion',
      'feedback_email',
      'show_feedback_suggestion_email',
    ],
  ],
  [
    __('Search', '@@text_domain'),
    ['sidebar_show_search', 'docsearch_app_id', 'docsearch_api_key', 'docsearch_index_name'],
  ],
  [__('Navigation', '@@text_domain'), ['ajax', 'ajax_custom_js']],
];

const valuesOf = (fields) => Object.fromEntries(fields.map(({ name, value }) => [name, value]));

function showField(name, values) {
  switch (name) {
    case 'show_feedback_buttons_likes':
    case 'show_feedback_suggestion':
      return values.show_feedback_buttons;
    case 'docsearch_app_id':
    case 'docsearch_api_key':
    case 'docsearch_index_name':
      return values.sidebar_show_search === 'docsearch';
    case 'ajax_custom_js':
      return values.ajax;
    default:
      return true;
  }
}

function Setting({ field, value, onChange, id }) {
  const { type, label, help, options, placeholder, readOnly } = field;
  const props = { label, help, onChange, __nextHasNoMarginBottom: true };

  switch (type) {
    case 'toggle':
      return <ToggleControl {...props} checked={value} />;
    case 'select':
      return (
        <SelectControl
          {...props}
          __next40pxDefaultSize
          value={value}
          options={options.map((option) => ({
            label: title(option.label),
            value: String(option.value),
          }))}
        />
      );
    case 'textarea':
      return <TextareaControl {...props} value={value} rows={5} readOnly={readOnly} />;
    default:
      return (
        <TextControl
          {...props}
          __next40pxDefaultSize
          type={type}
          value={value}
          placeholder={placeholder}
          id={id}
        />
      );
  }
}

function SettingsSection({ name, initial, onSave }) {
  const [section, setSection] = useState(initial);
  const saved = valuesOf(section.fields);
  const [draft, setDraft] = useState(saved);
  const [status, setStatus] = useState('idle');
  const [error, setError] = useState('');
  const pending = useRef(false);

  const changes = Object.fromEntries(
    section.fields
      .filter(({ name: key, needsSave }) => needsSave || draft[key] !== saved[key])
      .map(({ name: key }) => [key, draft[key]])
  );
  const canSave = Object.keys(changes).length > 0;
  const groups =
    name === 'articles'
      ? articleGroups.map(([label, names]) => [
          label,
          section.fields.filter((field) => names.includes(field.name)),
        ])
      : [[null, section.fields]];

  const submit = (event) => {
    event.preventDefault();
    if (pending.current || !canSave) {
      return;
    }
    pending.current = true;
    setStatus('saving');
    setError('');
    const data = { values: changes };
    if (name === 'documentation' && 'single_documentation_id' in changes) {
      data.expected_layout = saved.single_documentation_id;
    }
    apiFetch({ path: `${path}/${name}`, method: 'PATCH', data })
      .then((result) => {
        const values = valuesOf(result.fields);
        setSection(result);
        setDraft(values);
        setStatus('saved');
        onSave(name, values);
      })
      .catch((failure) => {
        setError(errorMessage(failure));
        setStatus('idle');
      })
      .finally(() => {
        pending.current = false;
      });
  };

  return (
    <form onSubmit={submit}>
      <fieldset
        className="docspress-manager-settings__groups"
        aria-label={section.label}
        disabled={status === 'saving'}
      >
        {groups.map(([label, fields]) => (
          <div className="docspress-manager-settings__card" key={label ?? name}>
            {label && <h3>{label}</h3>}
            <div className="docspress-manager-settings__rows">
              {fields.map((field) =>
                name !== 'articles' || showField(field.name, draft) ? (
                  <div className="docspress-manager-settings__row" key={field.name}>
                    <Setting
                      field={field}
                      id={
                        name === 'articles' && field.name === 'show_feedback_suggestion_email'
                          ? 'docspress-feedback-email-setting'
                          : undefined
                      }
                      value={draft[field.name]}
                      onChange={(value) => {
                        setStatus('idle');
                        setError('');
                        setDraft((previous) => ({
                          ...previous,
                          [field.name]:
                            typeof saved[field.name] === 'number' ? Number(value) : value,
                        }));
                      }}
                    />
                  </div>
                ) : null
              )}
            </div>
          </div>
        ))}
      </fieldset>
      {error ? (
        <Notice status="error" isDismissible={false}>
          {error}
        </Notice>
      ) : null}
      <div className="docspress-manager-settings__actions docspress-manager-settings__save">
        <Button
          __next40pxDefaultSize
          variant="primary"
          type="submit"
          isBusy={status === 'saving'}
          accessibleWhenDisabled
          disabled={status === 'saving' || !canSave}
        >
          {__('Save changes', '@@text_domain')}
        </Button>
        <span role="status">{status === 'saved' ? __('Saved.', '@@text_domain') : null}</span>
      </div>
    </form>
  );
}

export function focusSetting(setting) {
  const id = setting === feedbackEmailSetting ? 'docspress-feedback-email-setting' : tabId(setting);
  const target = document.getElementById(id);
  target?.focus({ preventScroll: true });
  if (setting === feedbackEmailSetting) {
    target?.scrollIntoView({ block: 'nearest' });
  }
}

export default function Settings({ onSave, onSelect, setting }) {
  const [sections, setSections] = useState(null);
  const [error, setError] = useState('');
  const load = useCallback(() => {
    setError('');
    apiFetch({ path })
      .then(setSections)
      .catch((failure) => setError(errorMessage(failure)));
  }, []);
  const previousActive = useRef(null);
  const available = sections ?? {};
  const entries = Object.entries(available);
  const fragment = settingsFragment(window.location.hash);
  const legacyTab = fragment && Object.hasOwn(available, fragment) ? fragment : null;
  const openFeedbackEmail =
    !legacyTab &&
    (setting === feedbackEmailSetting ||
      (setting === 'feedback' && !Object.hasOwn(available, 'feedback')));
  const requested = legacyTab ?? (openFeedbackEmail ? 'articles' : setting);
  const active = Object.hasOwn(available, requested) ? requested : entries[0]?.[0];

  useEffect(load, [load]);
  useEffect(() => {
    if (legacyTab) {
      onSelect(legacyTab, true);
    }
  }, [legacyTab, onSelect]);
  useEffect(() => {
    if (active && (setting || previousActive.current)) {
      focusSetting(openFeedbackEmail ? feedbackEmailSetting : active);
    }
    previousActive.current = active;
  }, [active, openFeedbackEmail, setting]);

  return (
    <div className="docspress-manager-page docspress-manager-settings-page">
      <div className="docspress-manager-settings__header">
        <div className="docspress-manager-page__header">
          <h2>{__('Settings', '@@text_domain')}</h2>
        </div>
        {entries.length > 1 && (
          <nav
            className="docspress-manager-settings__tabs"
            aria-label={__('Settings sections', '@@text_domain')}
          >
            {entries.map(([name, section]) => (
              <a
                key={name}
                id={tabId(name)}
                href={locationFor(window.location.href, { view: 'settings', setting: name })}
                aria-current={name === active ? 'page' : undefined}
                onClick={(event) => {
                  if (!isPlainClick(event)) {
                    return;
                  }
                  event.preventDefault();
                  if (name !== active) {
                    onSelect(name);
                  }
                }}
              >
                {section.label}
              </a>
            ))}
          </nav>
        )}
      </div>
      {sections ? (
        <div className="docspress-manager-settings">
          {entries.map(([name, section]) => {
            const CustomSection = section.extension && getSettingsSection(name);
            return (
              // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions -- Existing extension links delegate their native click.
              <section
                key={name}
                id={panelId(name)}
                hidden={name !== active}
                aria-label={section.label}
                onClick={(event) => {
                  const target = settingsFragment(event.target.closest('a')?.getAttribute('href'));
                  if (
                    !event.defaultPrevented &&
                    isPlainClick(event) &&
                    target &&
                    Object.hasOwn(sections, target)
                  ) {
                    event.preventDefault();
                    onSelect(target);
                  }
                }}
              >
                {CustomSection ? (
                  <CustomSection name={name} section={section} />
                ) : (
                  <SettingsSection name={name} initial={section} onSave={onSave} />
                )}
              </section>
            );
          })}
        </div>
      ) : (
        <div className="docspress-manager-empty">
          {error ? (
            <>
              <p role="alert">{error}</p>
              <Button variant="secondary" onClick={load}>
                {__('Try again', '@@text_domain')}
              </Button>
            </>
          ) : (
            <Spinner />
          )}
        </div>
      )}
    </div>
  );
}
