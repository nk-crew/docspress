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

import { getSettingsSection } from './screens';
import { errorMessage, title } from './utils';

const path = '/docspress/v1/manager/settings';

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
    <form className="docspress-manager-settings__section" onSubmit={submit}>
      <h3 id={`docspress-settings-${name}`} tabIndex={-1}>
        {section.label}
      </h3>
      <fieldset aria-labelledby={`docspress-settings-${name}`} disabled={status === 'saving'}>
        {section.fields.map((field) =>
          name !== 'articles' || showField(field.name, draft) ? (
            <Setting
              key={field.name}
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
                  [field.name]: typeof saved[field.name] === 'number' ? Number(value) : value,
                }));
              }}
            />
          ) : null
        )}
      </fieldset>
      {error ? (
        <Notice status="error" isDismissible={false}>
          {error}
        </Notice>
      ) : null}
      <div className="docspress-manager-settings__actions">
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
  const id =
    setting === 'feedback' ? 'docspress-feedback-email-setting' : `docspress-settings-${setting}`;
  const target = document.getElementById(id);
  target?.focus({ preventScroll: true });
  target?.scrollIntoView({ block: 'nearest' });
}

export default function Settings({ onSave, setting }) {
  const [sections, setSections] = useState(null);
  const [error, setError] = useState('');
  const load = useCallback(() => {
    setError('');
    apiFetch({ path })
      .then(setSections)
      .catch((failure) => setError(errorMessage(failure)));
  }, []);

  useEffect(load, [load]);
  useEffect(() => {
    if (sections && setting) {
      focusSetting(setting);
    }
  }, [sections, setting]);

  return (
    <div className="docspress-manager-page">
      <div className="docspress-manager-page__header">
        <h2>{__('Settings', '@@text_domain')}</h2>
      </div>
      {sections ? (
        <div className="docspress-manager-settings">
          {Object.entries(sections).map(([name, section]) => {
            const CustomSection = section.extension && getSettingsSection(name);
            return CustomSection ? (
              <section
                key={name}
                id={`docspress-settings-${name}`}
                tabIndex={-1}
                aria-label={section.label}
              >
                <CustomSection name={name} section={section} />
              </section>
            ) : (
              <SettingsSection key={name} name={name} initial={section} onSave={onSave} />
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
