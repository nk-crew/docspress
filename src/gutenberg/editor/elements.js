import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { createElement, Fragment, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import partView from '../blocks/help-center/part-view.json';

import { editorSettings } from './data';

export function ViewElement({ view, ...props }) {
  const { tag: Tag, className } = view;
  return <Tag className={className} {...props} />;
}

export function Part({ children, controls }) {
  const { tag: Tag, className } = partView;

  return (
    <Tag {...useBlockProps({ className })}>
      {controls}
      {children}
    </Tag>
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

const contentTags = new Set(
  'address article aside b blockquote br caption cite code dd del details div dl dt em figcaption figure h1 h2 h3 h4 h5 h6 hr i kbd li mark ol p pre q s samp section small span strong sub summary sup table tbody td tfoot th thead tr u ul var'.split(
    ' '
  )
);
const omittedTags = new Set(['embed', 'form', 'iframe', 'object', 'script', 'style', 'template']);

function imageUrl(source, baseUrl) {
  if (!source) {
    return undefined;
  }

  try {
    const url = new URL(source, baseUrl || document.baseURI);
    return ['http:', 'https:'].includes(url.protocol) ? url.href : undefined;
  } catch {
    return undefined;
  }
}

function previewNode(node, index, baseUrl) {
  if (node.nodeType === Node.TEXT_NODE) {
    return node.textContent;
  }

  const tag = node.localName;
  if (!tag || omittedTags.has(tag)) {
    return null;
  }

  const className = node.getAttribute('class') || undefined;
  if (tag === 'img') {
    const src = imageUrl(node.getAttribute('src'), baseUrl);
    return src ? (
      <img
        key={index}
        className={className}
        src={src}
        alt={node.getAttribute('alt') || ''}
        width={node.getAttribute('width') || undefined}
        height={node.getAttribute('height') || undefined}
      />
    ) : null;
  }

  const children = Array.from(node.childNodes, (child, i) => previewNode(child, i, baseUrl));
  if (tag === 'a') {
    return (
      <PreviewLink key={index} className={className} href={node.getAttribute('href')}>
        {children}
      </PreviewLink>
    );
  }
  if (!contentTags.has(tag)) {
    return <Fragment key={index}>{children}</Fragment>;
  }

  const attributes = { key: index, className };
  if (tag === 'summary') {
    attributes.tabIndex = -1;
    attributes['aria-disabled'] = true;
    attributes.onClick = (event) => event.preventDefault();
  }
  if (tag === 'details') attributes.open = node.hasAttribute('open');
  if (tag === 'ol') attributes.start = node.getAttribute('start') || undefined;
  if (tag === 'td' || tag === 'th') {
    attributes.colSpan = node.getAttribute('colspan') || undefined;
    attributes.rowSpan = node.getAttribute('rowspan') || undefined;
  }

  return createElement(tag, attributes, children.length ? children : undefined);
}

export function PreviewContent({ content, baseUrl, fallback = null }) {
  const html = typeof content === 'string' ? content : content?.raw ?? content?.rendered;
  const nodes = useMemo(() => {
    const template = document.createElement('template');
    template.innerHTML = html || '';
    return Array.from(template.content.childNodes, (node, i) => previewNode(node, i, baseUrl));
  }, [html, baseUrl]);
  return html?.trim() ? nodes : fallback;
}
