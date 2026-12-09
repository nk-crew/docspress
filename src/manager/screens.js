export const screens = window.docspressManager?.screens ?? [];

const bySlug = new Map(screens.map((screen) => [screen.slug, screen]));
const byView = new Map(screens.filter(({ view }) => view).map((screen) => [screen.view, screen]));
const presentations = new Map();
const settingsSections = new Map();

export const screenForView = (view) => byView.get(view);
export const canOpenScreen = (screen) => !!screen?.allowed && !screen.href;
export const canOpenDocs = canOpenScreen(bySlug.get('docs'));
export const defaultView = screens.find(canOpenScreen)?.view ?? null;

export const getPresentation = (slug) => presentations.get(slug);
export const getSettingsSection = (slug) => settingsSections.get(slug);

export function registerCoreScreen(slug, presentation) {
  presentations.set(slug, presentation);
}

/**
 * Attach a React component and optional WordPress icon to an allowed PHP-registered screen.
 * Load the extension script in the footer with docspress-manager as a dependency.
 *
 * @param {string}   slug         The slug registered in docspress_manager_screens.
 * @param {Object}   presentation The component (receives title and view) and optional icon.
 * @return {boolean} Whether the registration was accepted.
 */
export function registerScreen(slug, { component, icon }) {
  const screen = bySlug.get(slug);
  if (!screen?.extension || !canOpenScreen(screen) || typeof component !== 'function') {
    return false;
  }
  presentations.set(slug, { component, icon });
  return true;
}

/**
 * Attach a custom React component to a PHP-registered settings section.
 *
 * @param {string}   slug      The slug registered in docspress_manager_settings_sections.
 * @param {Function} component Receives name and the section returned by REST.
 */
export function registerSettingsSection(slug, component) {
  if (typeof component === 'function') {
    settingsSections.set(slug, component);
  }
}
