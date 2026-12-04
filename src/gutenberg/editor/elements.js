import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { editorSettings } from './data';

export function Part({ children, controls }) {
  return (
    <div {...useBlockProps({ className: 'docspress-part' })}>
      {controls}
      {children}
    </div>
  );
}

export function Setting({ label, help, checked, onChange }) {
  return (
    <InspectorControls>
      <PanelBody title={__('Settings', '@@text_domain')}>
        <ToggleControl
          __nextHasNoMarginBottom
          label={label}
          help={help}
          checked={checked}
          onChange={onChange}
        />
      </PanelBody>
    </InspectorControls>
  );
}

export function PreviewIcon({ name, size = 16 }) {
  const paths = editorSettings.icons?.[name];
  return paths ? (
    <svg
      className="docspress-icon"
      aria-hidden="true"
      focusable="false"
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.75"
      strokeLinecap="round"
      strokeLinejoin="round"
      // eslint-disable-next-line react/no-danger -- PHP supplies the static help center SVG paths.
      dangerouslySetInnerHTML={{ __html: paths }}
    />
  ) : null;
}

export function PreviewLink({ href, children, ...props }) {
  return (
    // eslint-disable-next-line jsx-a11y/anchor-is-valid -- An anchor without href is an inert link placeholder.
    <a {...props} role={href ? 'link' : undefined} aria-disabled={href ? true : undefined}>
      {children}
    </a>
  );
}

export function Sample({ children, loading }) {
  return (
    <span
      className="docspress-editor-sample"
      data-loading={loading || undefined}
      aria-hidden={loading || undefined}
    >
      {children}
    </span>
  );
}
