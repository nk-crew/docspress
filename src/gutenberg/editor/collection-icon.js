const { __ } = wp.i18n;
const { useSelect } = wp.data;
const { useEffect, useRef, useState } = wp.element;
const { Button, Modal, SearchControl, Spinner, TabPanel } = wp.components;

const pageSize = 48;

function IconPreview({ icon }) {
  return (
    <span
      className="docspress-icon-preview"
      aria-hidden="true"
      // The public icon REST API returns SVG sanitized by the WordPress registry.
      // eslint-disable-next-line react/no-danger
      dangerouslySetInnerHTML={{ __html: icon.content }}
    />
  );
}

function IconResults({ icons, value, onChoose }) {
  const [limit, setLimit] = useState(pageSize);
  const firstAdded = useRef(null);

  useEffect(() => {
    firstAdded.current?.focus();
  }, [limit]);

  if (!icons.length) {
    return <p role="status">{__('No icons found.', '@@text_domain')}</p>;
  }

  return (
    <>
      <div className="docspress-icon-grid">
        {icons.slice(0, limit).map((icon, index) => (
          <Button
            key={icon.name}
            ref={limit > pageSize && index === limit - pageSize ? firstAdded : undefined}
            variant={icon.name === value ? 'primary' : undefined}
            aria-pressed={icon.name === value}
            onClick={() => onChoose(icon.name)}
          >
            <IconPreview icon={icon} />
            <span>{icon.label}</span>
          </Button>
        ))}
      </div>
      {icons.length > limit && (
        <Button variant="secondary" onClick={() => setLimit(limit + pageSize)}>
          {__('Show more icons', '@@text_domain')}
        </Button>
      )}
    </>
  );
}

function IconLibrary({ value, onChoose, onClose }) {
  const [search, setSearch] = useState('');
  const [library, setLibrary] = useState(null);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    const { signal } = controller;

    Promise.all([
      wp.apiFetch({ path: '/wp/v2/icon-collections?_fields=slug,label', signal }),
      wp.apiFetch({ path: '/wp/v2/icons?_fields=name,label,content,collection', signal }),
    ]).then(
      ([collections, icons]) => {
        if (!signal.aborted) {
          setLibrary({ collections, icons: icons.filter((icon) => icon.content) });
        }
      },
      () => {
        if (!signal.aborted) {
          setLibrary(false);
        }
      }
    );

    return () => controller.abort();
  }, [attempt]);

  const terms = search.trim().toLowerCase().split(/\s+/);
  const matchingIcons = library
    ? library.icons.filter((icon) => {
        const text = `${icon.label} ${icon.name}`.toLowerCase();
        return terms.every((term) => text.includes(term));
      })
    : [];
  const tabs = [
    { name: '*', title: __('All', '@@text_domain') },
    ...(library
      ? library.collections.map(({ slug, label }) => ({ name: slug, title: label }))
      : []),
  ];

  return (
    <Modal
      title={__('Choose a collection icon', '@@text_domain')}
      className="docspress-icon-library"
      focusOnMount="firstContentElement"
      onRequestClose={onClose}
    >
      <SearchControl
        label={__('Search icons', '@@text_domain')}
        value={search}
        onChange={setSearch}
      />
      {library === null && (
        <div role="status" aria-label={__('Loading icons', '@@text_domain')}>
          <Spinner />
        </div>
      )}
      {library === false && (
        <>
          <p role="alert">{__('The icon library could not be loaded.', '@@text_domain')}</p>
          <Button
            variant="secondary"
            onClick={() => {
              setLibrary(null);
              setAttempt(attempt + 1);
            }}
          >
            {__('Try again', '@@text_domain')}
          </Button>
        </>
      )}
      {library && (
        <TabPanel tabs={tabs} initialTabName="*">
          {({ name }) => (
            <IconResults
              key={`${name}/${search}`}
              icons={
                name === '*'
                  ? matchingIcons
                  : matchingIcons.filter((icon) => icon.collection === name)
              }
              value={value}
              onChoose={onChoose}
            />
          )}
        </TabPanel>
      )}
    </Modal>
  );
}

export default function CollectionIcon({ value, onChange }) {
  const [open, setOpen] = useState(false);
  const chooseButton = useRef(null);
  const icon = useSelect(
    (select) => (value ? select('core').getEntityRecord('root', 'icon', value) : null),
    [value]
  );

  return (
    <div className="docspress-collection-icon-option">
      <Button ref={chooseButton} variant="secondary" onClick={() => setOpen(true)}>
        {icon?.content && <IconPreview icon={icon} />}
        {value ? __('Replace icon', '@@text_domain') : __('Choose icon', '@@text_domain')}
      </Button>
      {value && (
        <Button
          variant="tertiary"
          onClick={() => {
            chooseButton.current?.focus();
            onChange('');
          }}
        >
          {__('Remove icon', '@@text_domain')}
        </Button>
      )}
      {open && (
        <IconLibrary
          value={value}
          onChoose={(name) => {
            onChange(name);
            setOpen(false);
          }}
          onClose={() => setOpen(false)}
        />
      )}
    </div>
  );
}
