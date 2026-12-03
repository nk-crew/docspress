import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';

import App from '../../../feedback/app';

domReady(() => {
  const root = document.getElementById('docspress-feedback');

  if (root) {
    createRoot(root).render(<App />);
  }
});
