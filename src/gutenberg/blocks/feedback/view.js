function post(section, data) {
  return fetch(section.dataset.endpoint, { method: 'POST', body: new URLSearchParams(data) })
    .then((response) => response.json())
    .catch(() => false);
}

function responseMessage(section, response) {
  return response?.data || section.dataset.errorMessage;
}

let pendingFeedback = false;

function onVote(button) {
  const section = button.closest('.docspress-feedback');
  const status = section.querySelector('.docspress-feedback-status');
  const form = section.querySelector('.docspress-feedback-form');
  const { type } = button.dataset;

  if (pendingFeedback) {
    return;
  }
  pendingFeedback = true;
  section.querySelectorAll('[data-type]').forEach((b) => {
    b.disabled = true;
  });

  post(section, {
    post_id: section.dataset.id,
    type,
    action: 'docspress_ajax_feedback',
    _wpnonce: section.dataset.nonce,
  }).then((resp) => {
    pendingFeedback = false;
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

  if (pendingFeedback) {
    return;
  }
  if (!(data.get('suggestion') || '').trim()) {
    form.hidden = true;
    return;
  }
  pendingFeedback = true;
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
    pendingFeedback = false;
    button.disabled = false;
    status.textContent = responseMessage(section, resp);
    if (resp && resp.success) {
      form.remove();
    }
  });
}

document.addEventListener('click', (event) => {
  const target = event.target instanceof Element ? event.target : null;
  const vote = target?.closest('.docspress-feedback button[data-type]');
  if (vote) {
    onVote(vote);
    return;
  }

  const form = target
    ?.closest('[data-docspress-feedback-cancel]')
    ?.closest('.docspress-feedback-form');
  if (form) {
    form.hidden = true;
    form.closest('.docspress-feedback')?.querySelector('[aria-pressed="true"]')?.focus();
  }
});

document.addEventListener('submit', (event) => {
  const form = event.target;
  if (form.classList?.contains('docspress-feedback-form')) {
    event.preventDefault();
    onSuggestion(form);
  }
});
