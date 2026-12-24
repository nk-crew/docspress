import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, requestId } from './api';
import { config, errorMessage, title } from './utils';

function Dialog({
	heading,
	onClose,
	onSubmit,
	submitLabel,
	busy,
	error,
	canSubmit = true,
	children,
}) {
	return (
		<Modal
			title={heading}
			onRequestClose={onClose}
			className="docspress-manager-dialog"
			focusOnMount="firstContentElement"
			size="medium"
		>
			<form
				onSubmit={(event) => {
					event.preventDefault();
					if (!busy && canSubmit && onSubmit) {
						onSubmit();
					}
				}}
			>
				{error ? (
					<Notice
						status="error"
						isDismissible={false}
						className="docspress-manager-dialog__error"
					>
						{error}
					</Notice>
				) : null}
				{children}
				<div className="docspress-manager-dialog__footer">
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						onClick={onClose}
					>
						{__('Cancel', 'docspress')}
					</Button>
					{onSubmit ? (
						<Button
							__next40pxDefaultSize
							variant="primary"
							type="submit"
							isBusy={busy}
							disabled={busy || !canSubmit}
							accessibleWhenDisabled
						>
							{submitLabel}
						</Button>
					) : null}
				</div>
			</form>
		</Modal>
	);
}

// Runs one save at a time and keeps the request ID of the open dialog, so a second press repeats the same request.
function useSave(onDone) {
	const [busy, setBusy] = useState(false);
	const [error, setError] = useState('');
	const id = useRef(requestId());

	const run = (save) => {
		setBusy(true);
		setError('');
		return save(id.current)
			.then((result) => {
				setBusy(false);
				onDone(result);
			})
			.catch((err) => {
				setBusy(false);
				setError(errorMessage(err));
			});
	};

	return { busy, error, run };
}

function CollectionPicker({ collections, value, onChange }) {
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={__('Collection', 'docspress')}
			value={value}
			onChange={(next) => onChange(parseInt(next, 10))}
			options={collections.map((c) => ({
				value: c.id,
				label: title(c.title),
			}))}
		/>
	);
}

export function CreateDialog({
	kind,
	parent,
	parentTitle,
	collections,
	onClose,
	onDone,
}) {
	const [name, setName] = useState('');
	const [target, setTarget] = useState(parent);
	const { busy, error, run } = useSave(onDone);

	const texts = {
		documentation: {
			heading: __('New documentation', 'docspress'),
			placeholder: __('For example: Ghost Kit', 'docspress'),
			help: __(
				'Each set of docs has its own home, sidebar and search.',
				'docspress'
			),
			submit: __('Create', 'docspress'),
		},
		collection: {
			heading: parentTitle
				? sprintf(
						// translators: %s - documentation title.
						__('New collection in %s', 'docspress'),
						parentTitle
					)
				: __('New collection', 'docspress'),
			placeholder: __('For example: Get started', 'docspress'),
			help: __(
				'Readers see a collection as a heading in the sidebar, with its articles under it.',
				'docspress'
			),
			submit: __('Create', 'docspress'),
		},
		article: {
			heading: __('New article', 'docspress'),
			placeholder: __('For example: Install the plugin', 'docspress'),
			help: __(
				'It is saved as a draft. Open it from the list to write it.',
				'docspress'
			),
			submit: __('Add draft', 'docspress'),
		},
		shared: {
			heading: __('New shared article', 'docspress'),
			placeholder: __('For example: Refunds', 'docspress'),
			help: __(
				'It opens in the editor as a draft. Add it to docs from the Shared articles list.',
				'docspress'
			),
			submit: __('Create and edit', 'docspress'),
		},
	}[kind];

	return (
		<Dialog
			heading={texts.heading}
			onClose={onClose}
			submitLabel={texts.submit}
			busy={busy}
			error={error}
			canSubmit={!!name.trim()}
			onSubmit={() =>
				run((id) =>
					api
						.createDoc({
							kind,
							title: name,
							parent: target || 0,
							request_id: id,
						})
						.then((result) => ({ ...result, title: name }))
				)
			}
		>
			{collections ? (
				<CollectionPicker
					collections={collections}
					value={target}
					onChange={setTarget}
				/>
			) : null}
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={
					kind === 'shared'
						? __('Title', 'docspress')
						: __('Name', 'docspress')
				}
				value={name}
				onChange={setName}
				placeholder={texts.placeholder}
				help={texts.help}
			/>
		</Dialog>
	);
}

export function LinkDialog({
	collection: initial,
	collections,
	item,
	onClose,
	onDone,
}) {
	const [target, setTarget] = useState(initial.id);
	const collection = collections
		? collections.find((c) => c.id === target)
		: initial;
	const [label, setLabel] = useState(item ? title(item.title) : '');
	const [url, setUrl] = useState(item ? item.url : '');
	const { busy, error, run } = useSave(onDone);

	return (
		<Dialog
			heading={
				item
					? __('Edit link', 'docspress')
					: sprintf(
							// translators: %s - collection title.
							__('Add a link to %s', 'docspress'),
							title(collection.title)
						)
			}
			onClose={onClose}
			submitLabel={
				item ? __('Save', 'docspress') : __('Add link', 'docspress')
			}
			busy={busy}
			error={error}
			canSubmit={!!label.trim() && !!url.trim()}
			onSubmit={() =>
				run((id) =>
					item
						? api.updateItem(item.id, { title: label, url })
						: api.createItem({
								kind: 'link',
								collection: collection.id,
								title: label,
								url,
								request_id: id,
							})
				)
			}
		>
			<div className="docspress-manager-dialog__fields">
				{collections ? (
					<CollectionPicker
						collections={collections}
						value={target}
						onChange={setTarget}
					/>
				) : null}
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Label', 'docspress')}
					value={label}
					onChange={setLabel}
					placeholder={__('For example: Changelog', 'docspress')}
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="url"
					label={__('Address', 'docspress')}
					value={url}
					onChange={setUrl}
					placeholder="https://"
					help={__(
						'A full address, or a path on this site that starts with /.',
						'docspress'
					)}
				/>
			</div>
		</Dialog>
	);
}

function useShared() {
	const [list, setList] = useState(null);
	const [error, setError] = useState('');

	useEffect(() => {
		api.shared()
			.then(setList)
			.catch((err) => setError(errorMessage(err)));
	}, []);

	return { list, error };
}

export function AddSharedDialog({
	documentation,
	collection: initial,
	collections,
	onClose,
	onDone,
	onCreateShared,
}) {
	const [target, setTarget] = useState(initial.id);
	const collection = collections
		? collections.find((c) => c.id === target)
		: initial;
	const { list, error: loadError } = useShared();
	const [article, setArticle] = useState(0);
	const [label, setLabel] = useState('');
	const { busy, error, run } = useSave(onDone);

	const inHere = useMemo(
		() =>
			new Set(
				collection.items.filter((x) => x.shared).map((x) => x.article)
			),
		[collection]
	);

	return (
		<Dialog
			heading={sprintf(
				// translators: 1 - documentation title, 2 - collection title.
				__('Add a shared article to %1$s › %2$s', 'docspress'),
				title(documentation.title),
				title(collection.title)
			)}
			onClose={onClose}
			submitLabel={__('Add to sidebar', 'docspress')}
			busy={busy}
			error={error || loadError}
			canSubmit={!!article && !inHere.has(article)}
			onSubmit={() =>
				run((id) =>
					api.createItem({
						kind: 'shared',
						collection: collection.id,
						article,
						title: label,
						request_id: id,
					})
				)
			}
		>
			<p className="docspress-manager-dialog__intro">
				{__(
					'Shared articles are written once. Editing one changes it in every documentation.',
					'docspress'
				)}
			</p>
			{collections ? (
				<CollectionPicker
					collections={collections}
					value={target}
					onChange={setTarget}
				/>
			) : null}
			{!list && !loadError ? <Spinner /> : null}
			{list && !list.length ? (
				<p>
					{__('There are no shared articles yet.', 'docspress')}{' '}
					<Button variant="link" onClick={onCreateShared}>
						{__('Create one', 'docspress')}
					</Button>
				</p>
			) : null}
			{list && list.length ? (
				<fieldset className="docspress-manager-choices">
					<legend className="screen-reader-text">
						{__('Shared article', 'docspress')}
					</legend>
					{list.map((x) => {
						const here = inHere.has(x.id);
						const where = x.places.map((p) =>
							title(p.documentation.title)
						);
						let note = here
							? __('· already here', 'docspress')
							: '';
						if (!here && where.length) {
							note = sprintf(
								// translators: %s - list of docs.
								__('· in %s', 'docspress'),
								where.join(', ')
							);
						}
						return (
							<label
								key={x.id}
								htmlFor={`docspress-shared-${x.id}`}
								className="docspress-manager-choices__option"
								aria-disabled={here}
							>
								<input
									id={`docspress-shared-${x.id}`}
									type="radio"
									name="docspress-shared"
									value={x.id}
									disabled={here}
									checked={article === x.id}
									onChange={() => setArticle(x.id)}
								/>
								<span>
									{title(x.title)}{' '}
									<span className="docspress-manager-muted">
										{note}
									</span>
								</span>
							</label>
						);
					})}
				</fieldset>
			) : null}
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={__(
					'Title in this documentation (optional)',
					'docspress'
				)}
				value={label}
				onChange={setLabel}
				placeholder={__('Same as the article', 'docspress')}
				help={__(
					'For example, “Contact support” in one documentation and “Get help from our team” in another.',
					'docspress'
				)}
			/>
		</Dialog>
	);
}

function CollectionChoices({
	docs,
	value,
	onChange,
	disabled = () => false,
	name,
}) {
	return (
		<fieldset className="docspress-manager-choices">
			<legend className="screen-reader-text">
				{__('Collection', 'docspress')}
			</legend>
			{docs.map((p) => (
				// biome-ignore lint/a11y/useSemanticElements: a nested fieldset needs a legend, and the visible title is a styled div.
				<div key={p.id} role="group" aria-label={title(p.title)}>
					<div className="docspress-manager-choices__group">
						{title(p.title)}
					</div>
					{p.collections.map((c) => {
						const off = disabled(c.id);
						return (
							<label
								key={c.id}
								htmlFor={`${name}-${c.id}`}
								className="docspress-manager-choices__option is-nested"
								aria-disabled={!!off}
							>
								<input
									id={`${name}-${c.id}`}
									type="radio"
									name={name}
									value={c.id}
									disabled={!!off}
									checked={value === c.id}
									onChange={() => onChange(c.id)}
								/>
								<span>
									{title(c.title)}{' '}
									{off ? (
										<span className="docspress-manager-muted">
											{off}
										</span>
									) : null}
								</span>
							</label>
						);
					})}
				</div>
			))}
		</fieldset>
	);
}

export function AddToDocumentationDialog({ article, docs, onClose, onDone }) {
	const [dest, setDest] = useState(0);
	const { busy, error, run } = useSave(onDone);
	const shownIn = new Set(article.places.map((p) => p.collection.id));

	return (
		<Dialog
			heading={sprintf(
				// translators: %s - article title.
				__('Add “%s” to a set of docs', 'docspress'),
				title(article.title)
			)}
			onClose={onClose}
			submitLabel={__('Add to sidebar', 'docspress')}
			busy={busy}
			error={error}
			canSubmit={!!dest}
			onSubmit={() =>
				run((id) =>
					api.createItem({
						kind: 'shared',
						collection: dest,
						article: article.id,
						request_id: id,
					})
				)
			}
		>
			<CollectionChoices
				docs={docs}
				value={dest}
				onChange={setDest}
				name="docspress-dest"
				disabled={(id) =>
					shownIn.has(id) && __('· already here', 'docspress')
				}
			/>
		</Dialog>
	);
}

export function MoveDialog({ items, docs, onClose, onMove }) {
	const [dest, setDest] = useState(0);
	const [position, setPosition] = useState('end');
	const [busy, setBusy] = useState(false);
	const from = new Set(items.map((x) => x.parent));
	const collections = items[0].kind === 'collection';
	let heading;

	if (items.length > 1) {
		heading = collections
			? sprintf(
					// translators: %d - number of collections.
					__('Move %d collections', 'docspress'),
					items.length
				)
			: // translators: %d - number of articles.
				sprintf(__('Move %d articles', 'docspress'), items.length);
	} else {
		heading = sprintf(
			// translators: %s - article or collection title.
			__('Move “%s”', 'docspress'),
			title(items[0].title)
		);
	}

	return (
		<Dialog
			heading={heading}
			onClose={onClose}
			submitLabel={__('Move', 'docspress')}
			busy={busy}
			canSubmit={!!dest}
			onSubmit={() => {
				setBusy(true);
				onMove(dest, position);
			}}
		>
			<p className="docspress-manager-dialog__intro">
				{collections
					? __(
							'Pick the documentation. The addresses of the collection and its articles change with it.',
							'docspress'
						)
					: __(
							'Pick the collection. The article address changes with its place.',
							'docspress'
						)}
			</p>
			{collections ? (
				<fieldset className="docspress-manager-choices">
					<legend className="screen-reader-text">
						{__('Documentation', 'docspress')}
					</legend>
					{docs.map((p) => {
						const here = from.has(p.id);
						return (
							<label
								key={p.id}
								htmlFor={`docspress-move-${p.id}`}
								className="docspress-manager-choices__option"
								aria-disabled={here}
							>
								<input
									id={`docspress-move-${p.id}`}
									type="radio"
									name="docspress-move"
									value={p.id}
									disabled={here}
									checked={dest === p.id}
									onChange={() => setDest(p.id)}
								/>
								<span>
									{title(p.title)}{' '}
									{here ? (
										<span className="docspress-manager-muted">
											{__('· here now', 'docspress')}
										</span>
									) : null}
								</span>
							</label>
						);
					})}
				</fieldset>
			) : (
				<CollectionChoices
					docs={docs}
					value={dest}
					onChange={setDest}
					name="docspress-move"
					disabled={(id) =>
						items.length === 1 &&
						from.has(id) &&
						__('· here now', 'docspress')
					}
				/>
			)}
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={__('Position', 'docspress')}
				value={position}
				onChange={setPosition}
				options={[
					{ value: 'end', label: __('At the end', 'docspress') },
					{
						value: 'start',
						label: __('At the start', 'docspress'),
					},
				]}
			/>
		</Dialog>
	);
}

export function ConfirmTrashDialog({ label, onClose, onConfirm }) {
	const [busy, setBusy] = useState(false);

	return (
		<Dialog
			heading={__('Delete permanently?', 'docspress')}
			onClose={onClose}
			submitLabel={__('Delete permanently', 'docspress')}
			busy={busy}
			onSubmit={() => {
				setBusy(true);
				onConfirm();
			}}
		>
			<p>
				{sprintf(
					// translators: %s - item title.
					__(
						'“%s” and everything inside it will be deleted. This cannot be undone.',
						'docspress'
					),
					label
				)}
			</p>
		</Dialog>
	);
}

export function ExportDialog({ documentation, onClose }) {
	const [state, setState] = useState({
		message: __('Starting…', 'docspress'),
		progress: 0,
	});

	useEffect(() => {
		let steps = 0;
		let download;
		let skipped = 0;
		const chunks = [];
		const source = new window.EventSource(
			`${config.exportUrl}&doc_id=${documentation.id}&_wpnonce=${encodeURIComponent(
				config.exportNonce
			)}`
		);

		source.onmessage = (message) => {
			const data = JSON.parse(message.data);

			if (data.action === 'message') {
				steps += 1;
				setState({
					message: data.message,
					progress: data.max_delta
						? Math.min(100, (100 * steps) / data.max_delta)
						: 0,
				});
			} else if (data.action === 'archive') {
				chunks.push(
					Uint8Array.from(window.atob(data.message), (byte) =>
						byte.charCodeAt(0)
					)
				);
			} else if (data.action === 'skipped') {
				skipped = data.message;
			} else if (data.action === 'complete') {
				source.close();
				download = window.URL.createObjectURL(
					new Blob(chunks, { type: 'application/zip' })
				);
				chunks.length = 0;
				setState({
					message: '',
					progress: 100,
					download,
					filename: data.message,
					skipped,
				});
			} else if (data.action === 'error') {
				source.onerror();
			}
		};
		source.onerror = () => {
			source.close();
			chunks.length = 0;
			setState({
				error: __(
					'The export stopped. Reload the page and try again.',
					'docspress'
				),
			});
		};

		return () => {
			source.close();
			if (download) {
				window.URL.revokeObjectURL(download);
			}
		};
	}, [documentation.id]);

	return (
		<Dialog
			heading={sprintf(
				// translators: %s - documentation title.
				__('Export %s', 'docspress'),
				title(documentation.title)
			)}
			onClose={onClose}
			error={state.error}
		>
			{state.skipped ? (
				<p>
					{sprintf(
						// translators: %d - number of articles.
						_n(
							'%d article is not in the archive: it, or the collection it is in, is private, pending or scheduled.',
							'%d articles are not in the archive: they, or the collection they are in, are private, pending or scheduled.',
							state.skipped,
							'docspress'
						),
						state.skipped
					)}
				</p>
			) : null}
			{state.download ? (
				<p>
					<Button
						__next40pxDefaultSize
						variant="primary"
						href={state.download}
						download={state.filename}
					>
						{__('Download ZIP', 'docspress')}
					</Button>
				</p>
			) : null}
			{!state.download && !state.error ? (
				<div className="docspress-manager-export">
					<p aria-live="polite">{state.message}</p>
					<div className="docspress-manager-export__bar">
						<span style={{ width: `${state.progress}%` }} />
					</div>
				</div>
			) : null}
		</Dialog>
	);
}
