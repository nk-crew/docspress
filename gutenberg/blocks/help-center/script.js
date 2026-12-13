import {
	store as blockEditorStore,
	InnerBlocks,
} from '@wordpress/block-editor';
import { registerBlockType, updateCategory } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { cloneElement } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';

import {
	archive as archiveIcon,
	breadcrumbs as breadcrumbsIcon,
	calendar,
	chevronUpDown,
	comment,
	copy,
	drawerLeft,
	grid,
	headingLevel1,
	lifesaver,
	list,
	navigation,
	page,
	pages,
	postList,
	search as searchIcon,
	sidebar as sidebarIcon,
	tableOfContents as tableOfContentsIcon,
	title,
} from '@wordpress/icons';

import {
	BreadcrumbsEdit,
	ChildArticlesEdit,
	CopyPageEdit,
	DocumentationTitleEdit,
	FeedbackEdit,
	PrevNextEdit,
	TableOfContentsEdit,
	UpdatedDateEdit,
} from '../../editor/article';
import {
	CollectionsIndexEdit,
	DocsTitleEdit,
	DocumentationIndexEdit,
	SearchEdit,
	SearchResultsEdit,
} from '../../editor/indexes';
import {
	ArchiveEdit,
	ArticleNavigationEdit,
	DocumentationSidebarEdit,
	DocumentationSwitcherEdit,
	HelpCenterEdit,
	SidebarEdit,
	SingleEdit,
	sidebarTemplate,
} from '../../editor/layouts';
import archive from '../archive/block.json';
import articleNavigation from '../article-navigation/block.json';
import breadcrumbs from '../breadcrumbs/block.json';
import childArticles from '../child-articles/block.json';
import collectionsIndex from '../collections-index/block.json';
import copyPage from '../copy-page/block.json';
import docsTitle from '../docs-title/block.json';
import documentationIndex from '../documentation-index/block.json';
import documentationSidebar from '../documentation-sidebar/block.json';
import documentationSwitcher from '../documentation-switcher/block.json';
import documentationTitle from '../documentation-title/block.json';
import feedback from '../feedback/block.json';
import prevNext from '../prev-next/block.json';
import search from '../search/block.json';
import searchResults from '../search-results/block.json';
import sidebar from '../sidebar/block.json';
import single from '../single/block.json';
import tableOfContents from '../table-of-contents/block.json';
import updatedDate from '../updated-date/block.json';

import helpCenter from './block.json';

const { pagenow } = window;
const iconForeground = '#0B7A75';

function inheritedLayout(parent, layout) {
	const inherited = {};
	for (const key of ['contentSize', 'wideSize', 'justifyContent']) {
		if (key in parent) {
			inherited[key] = parent[key];
		}
	}
	return { ...inherited, ...layout };
}

function ArticleContent({ BlockListBlock, ...props }) {
	const { clientId, attributes } = props;
	const parent = useSelect(
		(select) => {
			const store = select(blockEditorStore);
			return store.getBlockAttributes(
				store.getBlockRootClientId(clientId)
			);
		},
		[clientId]
	);
	if (parent?.layout?.type !== 'constrained') {
		return <BlockListBlock {...props} />;
	}

	const style = { ...attributes.style };
	for (const viewport of ['@tablet', '@mobile']) {
		const layout = parent.style?.[viewport]?.layout;
		if (layout) {
			style[viewport] = {
				...style[viewport],
				layout: inheritedLayout(layout, style[viewport]?.layout),
			};
		}
	}
	return (
		<BlockListBlock
			{...props}
			attributes={{
				...attributes,
				layout: inheritedLayout(parent.layout, attributes.layout),
				style,
			}}
		/>
	);
}

if (pagenow === 'site-editor') {
	// The editor omits alignfull and renders columns without the saved_column_spacing filter.
	addFilter(
		'editor.BlockListBlock',
		'docspress/column-layout',
		(BlockListBlock) => (props) => {
			const { align, className, style } = props.attributes;
			const gap = style?.spacing?.blockGap;
			const classes = className?.split(/\s+/);
			if (
				props.name === 'core/post-content' &&
				classes?.includes('docspress-inherit-widths') &&
				props.attributes.layout?.type === 'constrained'
			) {
				return (
					<ArticleContent
						BlockListBlock={BlockListBlock}
						{...props}
					/>
				);
			}
			const extra = [];
			if (
				props.name === 'core/columns' &&
				classes?.includes('docspress-layout')
			) {
				if (align === 'full') {
					extra.push('alignfull');
				}
				if (gap?.left === '0' && gap.top == null) {
					extra.push('docspress-default-row-gap');
				}
			} else if (
				props.name === 'core/column' &&
				classes?.includes('docspress-col-main') &&
				gap == null
			) {
				extra.push('docspress-default-spacing');
			}
			return extra.length ? (
				<BlockListBlock
					{...props}
					className={[props.className, ...extra]
						.filter(Boolean)
						.join(' ')}
				/>
			) : (
				<BlockListBlock {...props} />
			);
		}
	);
}

function registerDocsBlock(
	{ name, title: blockTitle, apiVersion, textdomain },
	settings
) {
	// The Docs manager loads editor scripts without the server block definitions or category.
	registerBlockType(
		{ name, title: blockTitle, apiVersion, textdomain },
		settings
	);
}

function blockIcon(icon) {
	return {
		foreground: iconForeground,
		// Gutenberg's toolbar skips the block icon's foreground setting.
		src: cloneElement(icon, {
			className: 'docspress-block-icon',
			style: { color: iconForeground },
		}),
	};
}

updateCategory('docspress', {
	icon: (
		<svg viewBox="4 4 24 24" fill={iconForeground} aria-hidden="true">
			<path
				fillRule="evenodd"
				d="M8.1875 11.9375L12.1458 7.97917H16.9375C21.5208 7.97917 24.5417 10.8958 24.5417 15.1667C24.5417 19.2292 21.625 22.25 16.9375 22.25H12.0417L8.1875 25.375V11.9375ZM13.7121 11.5208L12.1458 13.0833V18.7083H16.625C19.125 18.7083 20.7917 17.3542 20.7917 15.1667C20.7917 12.875 19.2292 11.5208 16.625 11.5208H13.7121Z"
			/>
		</svg>
	),
});

const prevNextIcon = (
	<svg viewBox="0 0 24 24" aria-hidden="true">
		<path d="M10.6 7l-1.2-1L4 12l5.4 6 1.2-1L6 12l4.6-5zm4-1-1.2 1 4.6 5-4.6 5 1.2 1 5.4-6-5.4-6z" />
	</svg>
);

[
	[archive, archiveIcon, ArchiveEdit],
	[single, page, SingleEdit],
].forEach(([metadata, icon, edit]) => {
	registerDocsBlock(metadata, {
		icon: blockIcon(icon),
		edit,
		supports: {
			...metadata.supports,
			inserter: pagenow === 'site-editor',
		},
		save: () => null,
	});
});

registerDocsBlock(sidebar, {
	icon: blockIcon(sidebarIcon),
	edit: SidebarEdit,
	template: sidebarTemplate,
	save: () => <InnerBlocks.Content />,
});

[
	[helpCenter, lifesaver, HelpCenterEdit],
	[documentationSidebar, drawerLeft, DocumentationSidebarEdit],
	[articleNavigation, navigation, ArticleNavigationEdit],
	[documentationSwitcher, chevronUpDown, DocumentationSwitcherEdit],
	[documentationTitle, title, DocumentationTitleEdit],
	[breadcrumbs, breadcrumbsIcon, BreadcrumbsEdit],
	[tableOfContents, tableOfContentsIcon, TableOfContentsEdit],
	[copyPage, copy, CopyPageEdit],
	[feedback, comment, FeedbackEdit],
	[prevNext, prevNextIcon, PrevNextEdit],
	[collectionsIndex, grid, CollectionsIndexEdit],
	[search, searchIcon, SearchEdit],
	[documentationIndex, pages, DocumentationIndexEdit],
	[docsTitle, headingLevel1, DocsTitleEdit],
	[updatedDate, calendar, UpdatedDateEdit],
	[childArticles, postList, ChildArticlesEdit],
	[searchResults, list, SearchResultsEdit],
].forEach(([metadata, icon, edit]) => {
	registerDocsBlock(metadata, {
		icon: blockIcon(icon),
		edit,
		save: () => null,
	});
});
