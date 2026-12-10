const {
	createLintStagedConfig,
} = require('@nk-crew/plugin-toolkit/lint-staged');

module.exports = {
	...createLintStagedConfig(),
	// The shared config skips every templates directory.
	'src/templates/**/*.php': 'composer run-script lint',
};
