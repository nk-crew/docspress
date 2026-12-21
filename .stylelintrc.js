const shared = require('@nk-crew/plugin-toolkit/stylelint');

// stylelint-scss 7 removed this rule, and Stylelint 18 stops at an unknown rule even when it is off.
// Temporary: plugin-toolkit 0.8.0 drops it from the shared config, then this file extends it again.
const { 'scss/at-import-partial-extension': _removed, ...rules } = shared.rules;

module.exports = {
	...shared,
	plugins: ['@stylistic/stylelint-plugin'],
	rules: {
		...rules,
		'@stylistic/scss/indentation': 'tab',
	},
};
