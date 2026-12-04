import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks } from '@wordpress/block-editor';

import {
  archive as archiveIcon,
  arrowLeft,
  calendar,
  chevronUpDown,
  copy,
  filter,
  grid,
  heading,
  help as helpIcon,
  layout,
  levelUp,
  listView,
  navigation,
  page,
  pages,
  postList,
  search as searchIcon,
  sidebar as sidebarIcon,
  thumbsUp,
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
} from '../../editor/layouts';
import styleSupports from '../../style-supports.json';
import archive from '../archive/block.json';
import single from '../single/block.json';
import articleNavigation from '../article-navigation/block.json';
import documentationSidebar from '../documentation-sidebar/block.json';
import documentationSwitcher from '../documentation-switcher/block.json';
import documentationTitle from '../documentation-title/block.json';
import breadcrumbs from '../breadcrumbs/block.json';
import tableOfContents from '../table-of-contents/block.json';
import copyPage from '../copy-page/block.json';
import feedback from '../feedback/block.json';
import prevNext from '../prev-next/block.json';
import collectionsIndex from '../collections-index/block.json';
import search from '../search/block.json';
import documentationIndex from '../documentation-index/block.json';
import docsTitle from '../docs-title/block.json';
import updatedDate from '../updated-date/block.json';
import childArticles from '../child-articles/block.json';
import searchResults from '../search-results/block.json';
import sidebar from '../sidebar/block.json';

import helpCenter from './block.json';

const { pagenow } = window;

[
  [archive, archiveIcon, ArchiveEdit],
  [single, page, SingleEdit],
].forEach(([metadata, icon, edit]) => {
  registerBlockType(metadata.name, {
    icon,
    edit,
    supports: {
      ...styleSupports,
      ...metadata.supports,
      inserter: pagenow === 'site-editor',
    },
    save: () => null,
  });
});

registerBlockType(sidebar.name, {
  icon: sidebarIcon,
  edit: SidebarEdit,
  save: () => <InnerBlocks.Content />,
});

[
  [helpCenter, helpIcon, HelpCenterEdit],
  [documentationSidebar, layout, DocumentationSidebarEdit],
  [articleNavigation, navigation, ArticleNavigationEdit],
  [documentationSwitcher, chevronUpDown, DocumentationSwitcherEdit],
  [documentationTitle, title, DocumentationTitleEdit],
  [breadcrumbs, levelUp, BreadcrumbsEdit],
  [tableOfContents, listView, TableOfContentsEdit],
  [copyPage, copy, CopyPageEdit],
  [feedback, thumbsUp, FeedbackEdit],
  [prevNext, arrowLeft, PrevNextEdit],
  [collectionsIndex, grid, CollectionsIndexEdit],
  [search, searchIcon, SearchEdit],
  [documentationIndex, pages, DocumentationIndexEdit],
  [docsTitle, heading, DocsTitleEdit],
  [updatedDate, calendar, UpdatedDateEdit],
  [childArticles, postList, ChildArticlesEdit],
  [searchResults, filter, SearchResultsEdit],
].forEach(([metadata, icon, edit]) => {
  registerBlockType(metadata.name, {
    icon,
    edit,
    save: () => null,
  });
});
