const { copyFileSync, mkdirSync, writeFileSync } = require('node:fs');
const { createRequire } = require('node:module');
const { resolve } = require('node:path');

const tools = createRequire(resolve(process.argv[2], 'package.json'));
const icons = tools('@hugeicons/core-free-icons');
const { Path2D, StrokeCap, StrokeJoin } = tools('@napi-rs/canvas');
const output = resolve(__dirname, '../src/assets/collection-icons');

const selected = [
	// Documentation and navigation.
	'ArrowDown01',
	'ArrowDownRight01',
	'ArrowLeft01',
	'ArrowRight01',
	'ArrowUp01',
	'ArrowUpRight01',
	'Book01',
	'BookOpen01',
	'BookOpenText',
	'BookText',
	'Bookmark01',
	'Books01',
	'Clipboard',
	'ClipboardCheck',
	'ClipboardList',
	'DashboardSquare01',
	'DiscoverCircle',
	'File01',
	'File02',
	'FileAdd',
	'FileAttachment',
	'FileBookmark',
	'FileDownload',
	'FileEdit',
	'FileExport',
	'FileImport',
	'FileLink',
	'FileSearch',
	'FileSecurity',
	'FileSync',
	'FileUpload',
	'Folder01',
	'FolderAdd',
	'FolderDetails',
	'FolderLibrary',
	'FolderOpen',
	'FolderShared01',
	'FolderTree',
	'GitBranch',
	'GridView',
	'Hierarchy',
	'Home01',
	'Layers01',
	'Library',
	'Link01',
	'ListView',
	'Menu01',
	'Navigation01',
	'Note',
	'NoteEdit',
	'Notebook01',
	'Package',
	'Pin',
	'Search01',
	'SearchList01',
	'Sorting01',
	'Task01',
	'TextAlignLeft',

	// Setup and development.
	'AiBrain01',
	'AiCloud',
	'AiFile01',
	'AiInnovation01',
	'AiProgramming',
	'AiSearch01',
	'Api',
	'Archive01',
	'BinaryCode',
	'Bot',
	'Bug01',
	'Cloud',
	'CloudDownload',
	'CloudUpload',
	'Code',
	'CodeCircle',
	'CodeSquare',
	'Command',
	'Computer',
	'Connect',
	'Database01',
	'DatabaseExport',
	'DatabaseImport',
	'Download01',
	'Flash',
	'GitCommit',
	'GitMerge',
	'GitPullRequest',
	'Github',
	'Globe02',
	'HardDrive',
	'HtmlFile01',
	'InformationCircle',
	'Key01',
	'Laptop',
	'LinkSquare01',
	'LockPassword',
	'PackageAdd',
	'Plug01',
	'Puzzle',
	'Refresh',
	'Reload',
	'Robot01',
	'Rocket01',
	'SecurityCheck',
	'ServerStack01',
	'Settings01',
	'Shield01',
	'SmartPhone01',
	'SourceCode',
	'Tools',
	'Upload01',
	'WebDesign01',
	'WebProgramming',
	'Wifi01',
	'WorkflowSquare01',
	'Wrench01',

	// Design, communication and support.
	'AddCircle',
	'Alert01',
	'Alert02',
	'Analytics01',
	'Award01',
	'BubbleChat',
	'Calendar01',
	'Camera01',
	'ChartBarLine',
	'CheckmarkCircle01',
	'Clock01',
	'Colors',
	'Copy01',
	'CustomerSupport',
	'Delete01',
	'Edit01',
	'Eye',
	'Filter',
	'Flag01',
	'Gift',
	'Headphones',
	'HeartAdd',
	'Image01',
	'ImageAdd01',
	'ImageUpload',
	'Layout01',
	'LayoutGrid',
	'License',
	'Lightbulb',
	'Mail01',
	'Message01',
	'MessageQuestion',
	'Mic01',
	'Notification01',
	'PaintBrush01',
	'PaintBucket',
	'PenTool',
	'PenTool01',
	'PencilEdit01',
	'PlayCircle',
	'Printer',
	'Question',
	'Ranking',
	'Share01',
	'Sparkles',
	'Square',
	'Star',
	'Sun01',
	'Tag01',
	'Target01',
	'TextFont',
	'ThumbsUp',
	'Ticket01',
	'User',
	'UserGroup',
	'UserShield01',
	'Video01',
	'View',
];

const caps = {
	butt: StrokeCap.Butt,
	round: StrokeCap.Round,
	square: StrokeCap.Square,
};
const joins = {
	miter: StrokeJoin.Miter,
	round: StrokeJoin.Round,
	bevel: StrokeJoin.Bevel,
};

const iconFiles = new Map(
	selected.map((name) => {
		const slug = name.replace(/([a-z])([A-Z0-9])/g, '$1-$2').toLowerCase();
		const label = name
			.replace(/([a-z])([A-Z0-9])/g, '$1 $2')
			.replace(/^(Ai|Api|Html)\b/, (word) => word.toUpperCase());
		const shapes = icons[`${name}Icon`];

		if (!shapes?.length) {
			throw new Error(`Missing Hugeicons export: ${name}Icon`);
		}

		const paths = shapes.map(([element, attributes]) => {
			const {
				d,
				cx,
				cy,
				r,
				rx,
				ry,
				stroke,
				fill,
				strokeWidth,
				key,
				strokeLinecap = 'butt',
				strokeLinejoin = 'miter',
				...other
			} = attributes;
			if (
				Object.keys(other).length ||
				(stroke !== 'currentColor' && fill !== 'currentColor') ||
				(stroke &&
					(fill ||
						!Number(strokeWidth) ||
						!Object.hasOwn(caps, strokeLinecap) ||
						!Object.hasOwn(joins, strokeLinejoin)))
			) {
				throw new Error(`Unsupported SVG style: ${name}Icon`);
			}

			const path = new Path2D(d);
			if (element === 'circle' || element === 'ellipse') {
				path.ellipse(
					Number(cx),
					Number(cy),
					Number(r ?? rx),
					Number(r ?? ry),
					0,
					0,
					2 * Math.PI
				);
				path.closePath();
			} else if (element !== 'path' || !d) {
				throw new Error(`Unsupported SVG geometry: ${name}Icon`);
			}

			// The registry strips stroke attributes on WordPress 7.1.
			const outline = stroke
				? path
						.stroke({
							width: Number(strokeWidth),
							cap: caps[strokeLinecap],
							join: joins[strokeLinejoin],
						})
						.toSVGString()
				: d;

			if (!outline) {
				throw new Error(`Empty outline: ${name}Icon`);
			}

			const rounded = outline.replace(
				/-?\d+(?:\.\d+)?(?:e[+-]?\d+)?/gi,
				(number) => Number(Number(number).toFixed(3))
			);
			return `<path d="${rounded}"/>`;
		});

		return [
			slug,
			{
				label,
				svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">${paths.join('')}</svg>\n`,
			},
		];
	})
);

if (iconFiles.size !== selected.length) {
	throw new Error('Duplicate collection icon slug');
}

mkdirSync(output, { recursive: true });
const manifest = {};
for (const slug of [...iconFiles.keys()].sort()) {
	const { label, svg } = iconFiles.get(slug);
	manifest[slug] = label;
	writeFileSync(resolve(output, `${slug}.svg`), svg);
}
writeFileSync(
	resolve(output, 'icons.json'),
	`${JSON.stringify(manifest, null, 2)}\n`
);
copyFileSync(
	resolve(tools.resolve('@hugeicons/core-free-icons'), '../../../LICENSE.md'),
	resolve(output, 'LICENSE.md')
);
