import {
	BaseControl,
	PanelRow,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

import CollectionIcon from '../editor/collection-icon';

function PageOptions() {
	const [meta, setMeta] = useEntityProp('postType', 'docs', 'meta');

	const { postTitle } = useSelect((select) => {
		const { getEditedPostAttribute } = select('core/editor');

		return {
			postTitle: getEditedPostAttribute('title'),
		};
	}, []);

	return (
		<PluginDocumentSettingPanel
			name="DocsPressOptions"
			title={__('DocsPress Options', 'docspress')}
		>
			{window.docspressCanChooseCollectionIcon &&
				typeof meta?.docspress_collection_icon === 'string' && (
					<PanelRow>
						<CollectionIcon
							value={meta.docspress_collection_icon}
							onChange={(name) =>
								setMeta({ docspress_collection_icon: name })
							}
						/>
					</PanelRow>
				)}
			<PanelRow className="docspress-nav-title-metabox">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="text"
					label={__('Nav Title', 'docspress')}
					help={__(
						'Optional custom title to display in the docs navigation.',
						'docspress'
					)}
					value={meta?.nav_title || ''}
					placeholder={postTitle}
					onChange={(val) => {
						setMeta({ nav_title: val });
					}}
				/>
			</PanelRow>
			<PanelRow className="docspress-helpfullnes-metabox">
				<BaseControl
					__nextHasNoMarginBottom
					label={__('Helpfulness', 'docspress')}
				>
					<div className="docspress-helpfullnes-metabox-inner">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="number"
							label={__('👍 Positive', 'docspress')}
							value={meta?.positive || ''}
							onChange={(val) => {
								setMeta({ positive: val });
							}}
							min={0}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="number"
							label={__('👎 Negative', 'docspress')}
							value={meta?.negative || ''}
							onChange={(val) => {
								setMeta({ negative: val });
							}}
							min={0}
						/>
					</div>
				</BaseControl>
			</PanelRow>
		</PluginDocumentSettingPanel>
	);
}

function ExternalReferences() {
	const [references, setReferences] = useEntityProp(
		'postType',
		'docs',
		'docspress_external_references'
	);

	if (typeof references !== 'string') {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="docspress-external-references"
			title={__('External references', 'docspress')}
		>
			<TextareaControl
				__nextHasNoMarginBottom
				label={__('References', 'docspress')}
				help={__(
					'Private to editors. Enter up to 100 references, one per line, in the form kind:identifier.',
					'docspress'
				)}
				placeholder="screen:Docs → Feedback"
				rows={5}
				value={references}
				onChange={setReferences}
			/>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin('docspress-page-options', {
	render: PageOptions,
});
registerPlugin('docspress-external-references', {
	render: ExternalReferences,
});
