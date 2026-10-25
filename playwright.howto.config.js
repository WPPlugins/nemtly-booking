// DESCRIPTION: Playwright config for recording how-to video footage (one webm per segment + a step/click log).
// DESCRIPTION: Kept apart from `npm run media` so its data reset never collides. Run: npx wp-scripts test-playwright --config playwright.howto.config.js

const mediaConfig = require( './playwright.media.config.js' );

module.exports = {
	...mediaConfig,
	testDir: './tests/howto',
	workers: 1,
};
