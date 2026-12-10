import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import {
	arrowDown,
	arrowUp,
	copy,
	download,
	file,
	link as linkIcon,
	moreHorizontal,
	pencil,
	plus,
	seen,
	share,
	trash,
} from '@wordpress/icons';

import { editLink, title } from './utils';

const canEdit = (row) =>
	row.kind === 'shared' ? row.article_caps.edit : row.caps.edit;

export function rowActions({ documentation, docs, from, siblings, onAction }) {
	const neighbour = (row, dir) => {
		const list = siblings(row);
		return list[list.findIndex((x) => x.id === row.id) + dir];
	};
	const movable = (row) =>
		(row.kind === 'article' ||
			(row.kind === 'collection' && docs.length > 1)) &&
		row.caps.edit;
	const run =
		(action) =>
		([row]) =>
			onAction(action, { row });

	return [
		{
			id: 'edit',
			label: __('Edit', 'docspress'),
			icon: pencil,
			isEligible: (row) => row.kind !== 'link' && canEdit(row),
			callback: ([row]) => {
				window.location.href = editLink(
					row.edit_link,
					row.kind === 'documentation' && !from ? row.id : from
				);
			},
		},
		{
			id: 'edit-link',
			label: __('Edit link', 'docspress'),
			icon: pencil,
			isEligible: (row) => row.kind === 'link' && row.caps.edit,
			callback: run('edit-link'),
		},
		{
			id: 'rename-shared',
			label: __('Title in this documentation…', 'docspress'),
			icon: pencil,
			isEligible: (row) => row.kind === 'shared' && row.caps.edit,
			callback: run('rename-shared'),
		},
		{
			id: 'view',
			label: __('View on site', 'docspress'),
			icon: seen,
			isEligible: (row) => row.kind !== 'link' && !!row.link,
			callback: ([row]) => window.open(row.link, '_blank', 'noopener'),
		},
		{
			id: 'new-article',
			label: __('New article here', 'docspress'),
			icon: plus,
			isEligible: (row) => row.kind === 'collection' && row.caps.edit,
			callback: ([row]) => onAction('new-article', { collection: row }),
		},
		{
			id: 'add-shared',
			label: __('Add shared article…', 'docspress'),
			icon: share,
			isEligible: (row) => row.kind === 'collection' && row.caps.edit,
			callback: ([row]) => onAction('add-shared', { collection: row }),
		},
		{
			id: 'add-link',
			label: __('Add link…', 'docspress'),
			icon: linkIcon,
			isEligible: (row) => row.kind === 'collection' && row.caps.edit,
			callback: ([row]) => onAction('add-link', { collection: row }),
		},
		{
			id: 'move',
			label: __('Move to…', 'docspress'),
			icon: file,
			supportsBulk: true,
			isEligible: movable,
			callback: (rows) => onAction('move-dialog', { rows }),
		},
		{
			id: 'move-up',
			label: __('Move up', 'docspress'),
			icon: arrowUp,
			isEligible: (row) => row.caps.edit && !!neighbour(row, -1),
			callback: ([row]) =>
				onAction('nudge', {
					row,
					neighbour: neighbour(row, -1),
					dir: -1,
				}),
		},
		{
			id: 'move-down',
			label: __('Move down', 'docspress'),
			icon: arrowDown,
			isEligible: (row) => row.caps.edit && !!neighbour(row, 1),
			callback: ([row]) =>
				onAction('nudge', {
					row,
					neighbour: neighbour(row, 1),
					dir: 1,
				}),
		},
		{
			id: 'make-shared',
			label: __('Make shared', 'docspress'),
			icon: share,
			isEligible: (row) =>
				row.kind === 'article' && !row.shared && row.caps.edit,
			callback: run('make-shared'),
		},
		{
			id: 'duplicate',
			label: __('Duplicate', 'docspress'),
			icon: copy,
			isEligible: (row) =>
				['documentation', 'collection', 'article'].includes(row.kind) &&
				row.caps.edit,
			callback: run('duplicate'),
		},
		{
			id: 'export',
			label: __('Export as HTML', 'docspress'),
			icon: download,
			isEligible: (row) => row.kind === 'documentation',
			callback: ([row]) => onAction('export', { documentation: row }),
		},
		{
			id: 'trash',
			label: (rows) =>
				rows.length === 1 &&
				(rows[0].kind === 'shared' || rows[0].kind === 'link')
					? sprintf(
							// translators: %s - documentation title.
							__('Remove from %s', 'docspress'),
							title(documentation && documentation.title)
						)
					: __('Move to trash', 'docspress'),
			icon: trash,
			isDestructive: true,
			supportsBulk: true,
			isEligible: (row) => row.caps.delete,
			callback: (rows) =>
				onAction('trash', {
					rows: rows.filter((row) => row.caps.delete),
				}),
		},
	];
}

export function ActionsMenu({ item, actions, label, toggleProps }) {
	const eligible = actions.filter((a) => a.isEligible(item));
	const destructive = eligible.filter((a) => a.isDestructive);
	const rest = eligible.filter((a) => !a.isDestructive);

	return (
		<DropdownMenu
			icon={moreHorizontal}
			label={label}
			toggleProps={toggleProps}
			popoverProps={{ placement: 'bottom-end' }}
		>
			{({ onClose }) =>
				[rest, destructive].map((group) =>
					group.length ? (
						<MenuGroup key={group[0].id}>
							{group.map((a) => (
								<MenuItem
									key={a.id}
									icon={a.icon}
									isDestructive={a.isDestructive}
									onClick={() => {
										onClose();
										a.callback([item]);
									}}
								>
									{typeof a.label === 'function'
										? a.label([item])
										: a.label}
								</MenuItem>
							))}
						</MenuGroup>
					) : null
				)
			}
		</DropdownMenu>
	);
}
