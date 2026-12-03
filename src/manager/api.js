import apiFetch from '@wordpress/api-fetch';

const BASE = '/docspress/v1/manager';

// One ID per user action, so a retried request is recognised by the server and creates nothing twice.
export function requestId() {
  if (window.crypto && window.crypto.randomUUID) {
    return window.crypto.randomUUID();
  }

  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

function post(path, data) {
  return apiFetch({ path: `${BASE}${path}`, method: 'POST', data });
}

export const api = {
  tree: () => apiFetch({ path: `${BASE}/tree` }),
  documentation: (id) => apiFetch({ path: `${BASE}/documentation/${id}` }),
  shared: () => apiFetch({ path: `${BASE}/shared` }),
  createDoc: (data) => post('/docs', { request_id: requestId(), ...data }),
  createItem: (data) => post('/items', { request_id: requestId(), ...data }),
  updateItem: (id, data) => post(`/items/${id}`, data),
  move: (data) => post('/move', data),
  share: (id) => post('/share', { id }),
  trash: (ids) => post('/trash', { ids }),
  restore: (ids) => post('/restore', { ids }),
  duplicate: (id) => post('/duplicate', { id, request_id: requestId() }),
};
