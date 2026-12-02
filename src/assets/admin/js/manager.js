import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';

import App from '../../../manager/app';

domReady(() => {
  const root = document.getElementById('docspress-manager');

  if (root) {
    createRoot(root).render(<App />);
  }
});
