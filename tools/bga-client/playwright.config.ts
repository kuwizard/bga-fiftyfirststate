/*
 * The browser tests: BGA's own client (a capture, see capture.mjs) on the
 * harness, through a local server of their own (server.php): its own port,
 * database schema and state folder, so a run never touches the table of the
 * server you play on.
 *
 *     cd tools/bga-client && npm test [-- --grep Smoke]
 *     npm run test:slow                          the specs tagged @slow
 *     BGA_CLIENT_SLOW=1 npm test -- --headed     real animation speed, to watch
 *
 * Needs the test database (tools/harness/start-db.sh) and a capture.
 * One table at a time: the tests run one after another. See doc/plans/R2.md.
 */
import { defineConfig } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const port = Number(process.env.BGA_CLIENT_TEST_PORT ?? 8097);
const stateDir = path.join(here, 'cache', 'test');
fs.mkdirSync(stateDir, { recursive: true });

export default defineConfig({
    testDir: 'tests',
    // The IDE's TypeScript watcher may leave a compiled .js beside a spec
    testMatch: '**/*.spec.ts',
    workers: 1,
    fullyParallel: false,
    timeout: 60_000,
    reporter: [['list']],
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        browserName: 'chromium',
        // The installed Chrome, as capture.mjs: no browser download needed
        channel: 'chrome',
        viewport: { width: 1600, height: 1000 },
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // A control that never shows fails fast
        actionTimeout: 5_000,
    },
    webServer: {
        command: `php -S 127.0.0.1:${port} server.php`,
        cwd: here,
        url: `http://127.0.0.1:${port}/`,
        reuseExistingServer: false,
        stdout: 'ignore',
        // php -S logs every request there; check failures come back through /harness/failures
        stderr: 'ignore',
        env: {
            // The SSE stream holds one worker per open tab
            PHP_CLI_SERVER_WORKERS: '8',
            XDEBUG_MODE: 'off',
            BGA_CLIENT_TEST: '1',
            BGA_CLIENT_SCHEMA: 'bga_harness_fs_client_test',
            BGA_CLIENT_STATE: stateDir,
            // As the PHP tests' tables: no Studio-only pauses
            BGA_CLIENT_ENV: 'prod',
        },
    },
});
