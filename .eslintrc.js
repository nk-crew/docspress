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
      // Bundled. The import plugin does not read package exports.
      '@wordpress/dataviews/wp',
    ],
  },
  rules: {
    'no-restricted-imports': [
      'error',
      {
        name: '@wordpress/dataviews',
        message:
          'Import @wordpress/dataviews/wp. This entry needs the wp-theme script, which WordPress 6.9 does not have.',
      },
    ],
    'react/prefer-stateless-function': 'off',
    'react/prop-types': 'off',
  },
};
