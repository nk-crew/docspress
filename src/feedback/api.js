import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

import { requestId } from '../manager/api';

const BASE = '/docspress/v1/feedback';

export const api = {
  list: (query) => apiFetch({ path: addQueryArgs(BASE, query) }),
  entry: (id) => apiFetch({ path: `${BASE}/${id}` }),
  update: (id, data) => apiFetch({ path: `${BASE}/${id}`, method: 'POST', data }),
  note: (id, text, request) =>
    apiFetch({
      path: `${BASE}/${id}/notes`,
      method: 'POST',
      data: { text, request_id: request || requestId() },
    }),
};
