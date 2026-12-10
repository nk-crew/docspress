/**
 * Serve articles with the block that DocsPress 2.x templates were saved with.
 */
export async function saveArticleTemplate(requestUtils, content) {
  await requestUtils.deleteAllTemplates('wp_template');
  await requestUtils.createTemplate('wp_template', {
    slug: 'single-docs',
    title: 'Article',
    content,
  });
}
