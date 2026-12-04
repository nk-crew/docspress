import { getElement, store } from '@wordpress/interactivity';

let observer;

function headingId(link) {
  try {
    return decodeURIComponent(link.hash.slice(1));
  } catch {
    return link.hash.slice(1);
  }
}

function updateContents() {
  observer?.disconnect();
  const links = Array.from(document.querySelectorAll('.docspress-toc a[href^="#"]'));
  if (!links.length || !('IntersectionObserver' in window)) {
    return;
  }

  const headings = links.map((link) => document.getElementById(headingId(link))).filter(Boolean);
  const visible = new Set();

  observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          visible.add(entry.target);
        } else {
          visible.delete(entry.target);
        }
      });
      const active =
        headings.find((heading) => visible.has(heading)) ||
        headings.filter((heading) => heading.getBoundingClientRect().top < 0).pop();

      links.forEach((link) => {
        if (active && headingId(link) === active.id) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    },
    { rootMargin: '0px 0px -60% 0px' }
  );
  headings.forEach((heading) => observer.observe(heading));
}

document.addEventListener('click', (event) => {
  const link = event.target instanceof Element && event.target.closest('.docspress-otp a');
  if (link && !link.closest('[data-wp-interactive="docspress/toc"]')) {
    link.closest('details').open = false;
  }
});

// Legacy AJAX replaces the article element, so the observer must follow its new headings.
document.addEventListener('docspress_ajax_loaded', updateContents);
updateContents();

store('docspress/toc', {
  actions: {
    close() {
      getElement().ref.closest('details').open = false;
    },
  },
});
