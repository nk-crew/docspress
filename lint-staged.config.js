const {
	createLintStagedConfig,
} = require('@nk-crew/plugin-toolkit/lint-staged');

// The shared config skips templates directories, dotfiles and module extensions.
module.exports = {
	...createLintStagedConfig(),
	'src/templates/**/*.php': 'composer run-script lint',
	'**/*.{cjs,mjs}': 'biome check --write',
	'**/.*.{js,json}': 'biome check --write',
};
