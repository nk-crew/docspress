import { __ } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

import { Icon, thumbsDown, thumbsUp } from '@wordpress/icons';

export const config = window.docspressFeedback || {};

export const STATUSES = {
  new: __('New', '@@text_domain'),
  'in-progress': __('In progress', '@@text_domain'),
  resolved: __('Resolved', '@@text_domain'),
};

export const VOTE_LABELS = {
  positive: __('Helpful', '@@text_domain'),
  negative: __('Not helpful', '@@text_domain'),
};

export const formatTime = (iso) => {
  if (!iso) {
    return '';
  }
  const { formats } = getSettings();
  const sameYear = new Date(iso).getFullYear() === new Date().getFullYear();

  return dateI18n(sameYear ? `M j, ${formats.time}` : formats.date, iso);
};

export function VoteIcon({ vote }) {
  if (!VOTE_LABELS[vote]) {
    return <span className="docspress-feedback-vote" aria-hidden="true" />;
  }

  return (
    <span className="docspress-feedback-vote" data-vote={vote} title={VOTE_LABELS[vote]}>
      <Icon icon={vote === 'positive' ? thumbsUp : thumbsDown} size={16} />
      <span className="screen-reader-text">{VOTE_LABELS[vote]}</span>
    </span>
  );
}
