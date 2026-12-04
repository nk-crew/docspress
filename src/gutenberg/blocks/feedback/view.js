import { getElement, store, withSyncEvent } from '@wordpress/interactivity';

function post(section, data) {
  return fetch(section.dataset.endpoint, { method: 'POST', body: new URLSearchParams(data) })
    .then((response) => response.json())
    .catch(() => false);
}

function responseMessage(section, response) {
  return response?.data || section.dataset.errorMessage;
}

const { state } = store('docspress/feedback', { state: { pending: false } });

function onVote(button) {
  const section = button.closest('.docspress-feedback');
  const status = section.querySelector('.docspress-feedback-status');
  const form = section.querySelector('.docspress-feedback-form');
  const { type } = button.dataset;

  if (state.pending) {
    return;
  }
  state.pending = true;
  section.querySelectorAll('[data-type]').forEach((b) => {
    b.disabled = true;
  });

  post(section, {
    post_id: section.dataset.id,
    type,
    action: 'docspress_ajax_feedback',
    _wpnonce: section.dataset.nonce,
  }).then((resp) => {
    state.pending = false;
    status.textContent = responseMessage(section, resp);

    if (!resp || !resp.success) {
      section.querySelectorAll('[data-type]').forEach((b) => {
        b.disabled = false;
      });
      return;
    }

    button.setAttribute('aria-pressed', 'true');

    if (form) {
      const label = form.querySelector('.docspress-field > span[data-positive]');
      if (label) {
        label.textContent = label.dataset[type === 'positive' ? 'positive' : 'negative'];
      }
      form.querySelector('textarea').required = type !== 'positive';
      form.dataset.type = type;
      form.hidden = false;
      form.querySelector('textarea').focus();
    }
  });
}

function onSuggestion(form) {
  const section = form.closest('.docspress-feedback');
  const status = section.querySelector('.docspress-feedback-status');
  const data = new FormData(form);
  const name = (data.get('name') || '').trim();
  const email = (data.get('email') || '').trim();
  const button = form.querySelector('[type="submit"]');

  if (state.pending) {
    return;
  }
  if (!(data.get('suggestion') || '').trim()) {
    form.hidden = true;
    return;
  }
  state.pending = true;
  button.disabled = true;

  post(section, {
    post_id: section.dataset.id,
    name,
    email,
    suggestion: data.get('suggestion'),
    feedback_type: form.dataset.type || 'negative',
    docspress_website: data.get('docspress_website') || '',
    action: 'docspress_ajax_feedback_suggestion',
    _wpnonce: section.dataset.nonce,
  }).then((resp) => {
    state.pending = false;
    button.disabled = false;
    status.textContent = responseMessage(section, resp);
    if (resp && resp.success) {
      form.remove();
    }
  });
}

function cancelSuggestion(form) {
  form.hidden = true;
  form.closest('.docspress-feedback')?.querySelector('[aria-pressed="true"]')?.focus();
}

store('docspress/feedback', {
  actions: {
    vote: () => onVote(getElement().ref),
    send: withSyncEvent((event) => {
      event.preventDefault();
      onSuggestion(getElement().ref);
    }),
    cancel: () => cancelSuggestion(getElement().ref.closest('.docspress-feedback-form')),
  },
});

document.addEventListener('click', (event) => {
  const target = event.target instanceof Element ? event.target : null;
  const vote = target?.closest('.docspress-feedback button[data-type]');
  if (vote && !vote.closest('[data-wp-interactive="docspress/feedback"]')) {
    onVote(vote);
    return;
  }

  const form = target
    ?.closest('[data-docspress-feedback-cancel]')
    ?.closest('.docspress-feedback-form');
  if (form && !form.closest('[data-wp-interactive="docspress/feedback"]')) {
    cancelSuggestion(form);
  }
});

document.addEventListener('submit', (event) => {
  const form = event.target;
  if (
    form.classList?.contains('docspress-feedback-form') &&
    !form.closest('[data-wp-interactive="docspress/feedback"]')
  ) {
    event.preventDefault();
    onSuggestion(form);
  }
});
