import CollectionIcon from '../editor/collection-icon';

/**
 * WordPress dependencies.
 */
const { __ } = wp.i18n;

const { registerPlugin } = wp.plugins;

// wp.editor has the panel since WP 6.6, wp.editPost keeps it for older versions.
const { PluginDocumentSettingPanel } = wp.editor?.PluginDocumentSettingPanel
  ? wp.editor
  : wp.editPost || {};

const { useSelect } = wp.data;

const { useEntityProp } = wp.coreData;

const { PanelRow, BaseControl, TextControl, TextareaControl } = wp.components;

function PageOptions() {
  const [meta, setMeta] = useEntityProp('postType', 'docs', 'meta');

  const { postTitle } = useSelect((select) => {
    const { getEditedPostAttribute } = select('core/editor');

    return {
      postTitle: getEditedPostAttribute('title'),
    };
  }, []);

  return (
    <PluginDocumentSettingPanel
      name="DocsPressOptions"
      title={__('DocsPress Options', '@@text_domain')}
    >
      {window.docspressCanChooseCollectionIcon &&
        typeof meta?.docspress_collection_icon === 'string' && (
          <PanelRow>
            <CollectionIcon
              value={meta.docspress_collection_icon}
              onChange={(name) => setMeta({ docspress_collection_icon: name })}
            />
          </PanelRow>
        )}
      <PanelRow className="docspress-nav-title-metabox">
        <TextControl
          type="text"
          label={__('Nav Title', '@@text_domain')}
          help={__('Optional custom title to display in the docs navigation.', '@@text_domain')}
          value={meta?.nav_title || ''}
          placeholder={postTitle}
          onChange={(val) => {
            setMeta({ nav_title: val });
          }}
        />
      </PanelRow>
      <PanelRow className="docspress-helpfullnes-metabox">
        <BaseControl label={__('Helpfulness', '@@text_domain')}>
          <div className="docspress-helpfullnes-metabox-inner">
            <TextControl
              type="number"
              label={__('👍 Positive', '@@text_domain')}
              value={meta?.positive || ''}
              onChange={(val) => {
                setMeta({ positive: val });
              }}
              min={0}
            />
            <TextControl
              type="number"
              label={__('👎 Negative', '@@text_domain')}
              value={meta?.negative || ''}
              onChange={(val) => {
                setMeta({ negative: val });
              }}
              min={0}
            />
          </div>
        </BaseControl>
      </PanelRow>
    </PluginDocumentSettingPanel>
  );
}

function ExternalReferences() {
  const [references, setReferences] = useEntityProp(
    'postType',
    'docs',
    'docspress_external_references'
  );

  if (typeof references !== 'string') {
    return null;
  }

  return (
    <PluginDocumentSettingPanel
      name="docspress-external-references"
      title={__('External references', '@@text_domain')}
    >
      <TextareaControl
        label={__('References', '@@text_domain')}
        help={__(
          'Private to editors. Enter up to 100 references, one per line, in the form kind:identifier.',
          '@@text_domain'
        )}
        placeholder="screen:Docs → Feedback"
        rows={5}
        value={references}
        onChange={setReferences}
      />
    </PluginDocumentSettingPanel>
  );
}

if (PluginDocumentSettingPanel) {
  registerPlugin('docspress-page-options', {
    render: PageOptions,
  });
  registerPlugin('docspress-external-references', {
    render: ExternalReferences,
  });
}
