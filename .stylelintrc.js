const shared = require('@nk-crew/plugin-toolkit/stylelint');

// stylelint-scss 7 removed this rule, and Stylelint 18 stops at an unknown rule even when it is off.
const { 'scss/at-import-partial-extension': _removed, ...rules } = shared.rules;

module.exports = {
	...shared,
	plugins: ['@stylistic/stylelint-plugin'],
	rules: {
		...rules,
		'@stylistic/scss/indentation': 'tab',
	},
};
