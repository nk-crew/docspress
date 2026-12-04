module.exports = {
  extends: ['eslint-config-nk'],
  globals: {
    wp: true,
  },
  settings: {
    react: {
      pragma: 'wp',
    },
    // WordPress loads these packages; the build turns the imports into script dependencies.
    'import/core-modules': [
      '@wordpress/api-fetch',
      '@wordpress/block-editor',
      '@wordpress/blocks',
      '@wordpress/components',
      '@wordpress/core-data',
      '@wordpress/core-data',
      '@wordpress/data',
      '@wordpress/date',
      '@wordpress/dom-ready',
      '@wordpress/element',
      '@wordpress/html-entities',
      '@wordpress/i18n',
      '@wordpress/interactivity',
      '@wordpress/interactivity-router',
      'docspress/docsearch-provider',
      '@wordpress/notices',
      '@wordpress/url',
    ],
  },
  rules: {
    'react/prefer-stateless-function': 'off',
    'react/prop-types': 'off',
  },
};
