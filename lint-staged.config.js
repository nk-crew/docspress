const {
	createLintStagedConfig,
} = require('@nk-crew/plugin-toolkit/lint-staged');

// The shared config skips templates directories and module extensions.
module.exports = {
	...createLintStagedConfig(),
	'src/templates/**/*.php': 'composer run-script lint',
	'**/*.{cjs,mjs}': 'biome check --write',
};
