import path from 'node:path';
import { createPlaywrightConfig } from '@nk-crew/plugin-toolkit/playwright';

export default createPlaywrightConfig({
  testDir: path.join(__dirname, 'specs'),
  globalSetup: path.join(__dirname, 'config/global-setup.js'),
  timeout: 60_000,
});
