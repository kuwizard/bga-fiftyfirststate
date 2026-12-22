/*
 * The browser tests' table: set up through the harness (`/harness/*` on the
 * test server, see server.php), then played in one tab per player, as on
 * Studio. Every test that uses `table` also fails on:
 *   - a console error or an uncaught exception (an unhandled promise
 *     rejection included) in any tab, and BGA's own script error report;
 *   - an action the server failed on, other than a player's mistake (a
 *     `UserException`), which BGA's client shows only as a banner;
 *   - a request that would leave localhost;
 *   - a `Validate` or `Payloads` failure on the server, after any request.
 *
 * Tests wait with `idle()`, never with timeouts. See doc/plans/R2.md.
 */
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as base, expect, type BrowserContext, type Frame, type FrameLocator, type Locator, type Page } from '@playwright/test';

/** `BGA_CLIENT_SLOW=1`: animations and notification pauses as a player has them, to watch a run with `--headed`. */
const SLOW = process.env.BGA_CLIENT_SLOW === '1';

/** gamepreferences.jsonc 401, End turn confirmation: 0 is a 10 s timer that clicks by itself, 1 waits. */
const END_TURN_CONFIRMATION = 401;

export interface NewTable {
    players?: number;
    variant?: 'new' | 'base' | 'wreckage';
    seed?: number;
    /** Of a 1-player table */
    opponent?: 'standard' | 'mutants' | 'newYork' | 'merchants' | 'appalachians' | 'random';
    /** Preferences every player has before setup, by id; the end turn timer is off already. */
    prefs?: Record<string, number>;
}

/**
 * Runs in every document before its own scripts, reloads included: no CSS
 * moves, BGA's own included. Safe while no game code waits for
 * `transitionend` / `animationend`.
 */
function switchAnimationsOff(): void {
    document.addEventListener('DOMContentLoaded', () => {
        const style = document.createElement('style');
        style.textContent = '*, *::before, *::after { transition: none !important; animation: none !important; }';
        document.head.appendChild(style);
    });
}

/** One player's tab. */
export class PlayerTab {
    constructor(
        readonly table: Table,
        readonly page: Page,
        readonly playerId: number,
    ) {}

    /** The game frame inside `/tableview`, for locators. */
    get game(): FrameLocator {
        return this.page.frameLocator('#game');
    }

    /** The same frame, to run code in. */
    get frame(): Frame {
        return this.page.frame('game')!;
    }

    /** Waits for BGA's client to be up, then makes its notifications instant. */
    async loaded(): Promise<void> {
        await this.frame.waitForFunction(() => (window as any).gameui?.notifqueue && (window as any).gameui.gamedatas?.gamestate);
        if (!SLOW) {
            // As a replay's fast-forward: every notification handler still runs, only the waits go
            await this.frame.evaluate(() => { (window as any).gameui.instantaneousMode = true; });
        }
    }

    /** F5, then every tab settled. */
    async reload(): Promise<void> {
        await this.page.reload();
        await this.loaded();
        await this.table.idle();
    }

    /** A status bar button, by its label. */
    button(name: string | RegExp): Locator {
        const exact = typeof name === 'string' ? new RegExp(`^\\s*${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`) : name;

        return this.game.locator('#generalactions .bgabutton, #customActions .bgabutton, #restartAction .bgabutton')
            .filter({ hasText: exact });
    }

    /** Clicks, then waits for every tab to settle. */
    async click(target: Locator | string | RegExp, position?: { x: number; y: number }): Promise<void> {
        const locator = typeof target === 'object' && !(target instanceof RegExp) ? target : this.button(target);
        await locator.click({ position });
        await this.table.idle();
    }

    /** What this tab still waits for before it is settled, or null: every packet its player gets is in, and played out. */
    async busyWith(): Promise<string | null> {
        const lastPacket = await this.table.lastPacket(this.playerId);

        const busy = await this.frame.evaluate((lastPacket) => {
            const w = window as any;
            const gameui = w.gameui;
            const local = w.bgaLocal;
            if (!gameui?.notifqueue || !local) return 'the page to load';
            const q = gameui.notifqueue;
            const loader = document.getElementById('loader_mask');
            if (loader && getComputedStyle(loader).display !== 'none') return 'the loading screen to go';
            const running = document.getAnimations().filter((a) => {
                const timing = a.effect?.getComputedTiming();
                return a.playState === 'running' && timing?.iterations !== Infinity;
            });
            if (local.lastPacketId < lastPacket) return `packet ${lastPacket} (has ${local.lastPacketId})`;
            if (local.inflight.size > 0) return `call(s) ${[...local.inflight.values()].join(', ')}`;
            if (q.queue.length > 0) return `${q.queue.length} queued notification(s)`;
            if (q.waiting_from_notifend !== null) return `notification ${q.waiting_from_notifend?.type ?? '?'} to end`;
            if ((q.prevpacketBuffer?.length ?? 0) > 0) return `${q.prevpacketBuffer.length} buffered packet(s)`;
            if (gameui.isInterfaceLocked()) return 'the interface to unlock';
            // Dojo's slides run on timers, not as CSS animations
            if (document.querySelector('.moving, .turnAround')) return 'a card to stop moving';
            if (running.length > 0) return `${running.length} animation(s)`;

            return null;
        }, lastPacket).catch((error: Error) => {
            // Reset turn reloads every page
            if (error.message.includes('Execution context was destroyed')) return 'the page to reload';
            throw error;
        });

        return busy === null ? null : `player ${this.playerId}: ${busy}`;
    }
}

export class Table {
    readonly tabs: PlayerTab[] = [];
    readonly problems: string[] = [];
    players: number[] = [];

    constructor(private readonly context: BrowserContext, private readonly baseURL: string) {}

    /** A new table on the test server, its players' preferences set first. */
    async create(options: NewTable = {}): Promise<number[]> {
        const prefs = { [END_TURN_CONFIRMATION]: 1, ...(options.prefs ?? {}) };
        const reply = await this.post('new', { players: 2, variant: 'new', seed: 1, ...options, prefs });
        this.players = reply.players;

        return this.players;
    }

    /** A Studio debug function, as the PHP tests' `$h->debug()`. */
    async debug(playerId: number, fn: string, ...args: (string | number)[]): Promise<void> {
        await this.post('debug', { pid: playerId, function: fn, args });
    }

    /** A PHP test arranger (tools/tests/Game/Arranger.php); tabs opened before it do not see the change. */
    async arrange<T = null>(call: string, ...args: unknown[]): Promise<T> {
        return (await this.post('arrange', { call, args })).result;
    }

    /** The next `bga_rand()` calls return these, as the PHP tests' `$h->queueRand()`. */
    async queueRand(...values: number[]): Promise<void> {
        await this.post('queueRand', { values });
    }

    /** `playerId`'s tab, opened and settled; each player has one, as on Studio. */
    async open(playerId: number): Promise<PlayerTab> {
        const page = await this.context.newPage();
        this.watch(page, playerId);
        // Headless sound: BGA leaves a rejected play() unhandled, an uncaught page error
        await page.addInitScript(() => { HTMLMediaElement.prototype.play = () => Promise.resolve(); });
        if (!SLOW) {
            await page.addInitScript(switchAnimationsOff);
        }
        await page.goto(`/tableview?as=${playerId}`);
        const tab = new PlayerTab(this, page, playerId);
        this.tabs.push(tab);
        await tab.loaded();
        await this.idle();

        return tab;
    }

    /** Closes every tab, before another table is made in the same test. */
    async closeTabs(): Promise<void> {
        await Promise.all(this.tabs.splice(0).map((tab) => tab.page.close()));
    }

    /** Every open tab settled: no call waiting, no packet missing or queued, no animation running. */
    async idle(timeout = 10_000): Promise<void> {
        const until = Date.now() + timeout;
        // Twice in a row, a frame apart: a handler may start the next step from a timer
        let settled = 0;
        let busy: (string | null)[] = [];
        while (settled < 2) {
            if (Date.now() > until) {
                throw new Error(`The tabs did not settle within ${timeout} ms; waiting for ${busy.filter(Boolean).join('; ')}`);
            }
            busy = await Promise.all(this.tabs.map((tab) => tab.busyWith()));
            settled = busy.every((b) => b === null) ? settled + 1 : 0;
            await new Promise((resolve) => setTimeout(resolve, settled ? 20 : 10));
        }
    }

    async lastPacket(playerId: number): Promise<number> {
        return (await this.get(`lastPacket?pid=${playerId}`)).packetId;
    }

    /** What `playerId`'s page load gets (`gamedatas`, `args`), and the table's `stateId`: for checks on the server's side. */
    async page(playerId: number): Promise<{ stateId: number; gamedatas: any; args: any }> {
        return this.get(`page?pid=${playerId}`);
    }

    /** The server's `Validate`/`Payloads` failures since the table was created. */
    async serverFailures(): Promise<unknown[]> {
        return (await this.get('failures')).failures;
    }

    async routeLocalOnly(): Promise<void> {
        await this.context.route((url) => url.hostname !== '127.0.0.1' && url.hostname !== 'localhost', (route) => {
            this.problems.push(`request off localhost: ${route.request().url()}`);
            return route.abort();
        });
    }

    private watch(page: Page, playerId: number): void {
        const tab = `player ${playerId}`;
        page.on('console', (message) => {
            if (message.type() !== 'error') return;
            const where = message.location().url;
            this.problems.push(`${tab}, console: ${message.text()}${where ? ` (${where})` : ''}`);
        });
        page.on('request', (request) => {
            if (request.url().includes('/web/scripterror')) {
                this.problems.push(`${tab}, BGA's script error report: ${request.postData() ?? request.url()}`);
            }
        });
        // An action the server failed on, other than a player's mistake: BGA shows it only as a banner
        page.on('response', async (response) => {
            if (!/\/(act|debug_)\w+\.html/.test(response.url())) return;
            const reply = await response.json().catch(() => null);
            if (reply?.status == 0 && reply.expected != 1) {
                this.problems.push(`${tab}, server error on ${new URL(response.url()).pathname}: ${reply.error}`);
            }
        });
        page.on('pageerror', (error) => this.problems.push(`${tab}, uncaught ${error.name}: ${error.stack || error.message || String(error)}`));
    }

    private async get(path: string): Promise<any> {
        return this.reply(path, await fetch(`${this.baseURL}/harness/${path}`));
    }

    private async post(verb: string, body: unknown): Promise<any> {
        return this.reply(verb, await fetch(`${this.baseURL}/harness/${verb}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        }));
    }

    private async reply(call: string, response: Response): Promise<any> {
        const text = await response.text();
        if (!response.ok) throw new Error(`/harness/${call}: ${response.status} ${text}`);

        return JSON.parse(text);
    }
}

const clientDir = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const BASE_PORT = Number(process.env.BGA_CLIENT_TEST_PORT ?? 8097);

/**
 * One server per worker (server.php), so tables of parallel workers never meet:
 * its own port, database schema and state folder, all by the worker's index.
 */
export const test = base.extend<{ table: Table }, { server: string }>({
    server: [async ({}, use, workerInfo) => {
        const n = workerInfo.parallelIndex;
        const port = BASE_PORT + n;
        const stateDir = path.join(clientDir, 'cache', n === 0 ? 'test' : `test-${n}`);
        fs.mkdirSync(stateDir, { recursive: true });
        const url = `http://127.0.0.1:${port}`;
        const child = spawn('php', ['-S', `127.0.0.1:${port}`, 'server.php'], {
            cwd: clientDir,
            // php -S logs every request on stderr; check failures come back through /harness/failures
            stdio: 'ignore',
            env: {
                ...process.env,
                // The SSE stream holds one worker per open tab
                PHP_CLI_SERVER_WORKERS: '8',
                XDEBUG_MODE: 'off',
                BGA_CLIENT_TEST: '1',
                BGA_CLIENT_SCHEMA: n === 0 ? 'bga_harness_fs_client_test' : `bga_harness_fs_client_test_${n}`,
                BGA_CLIENT_STATE: stateDir,
                // As the PHP tests' tables: no Studio-only pauses
                BGA_CLIENT_ENV: 'prod',
            },
        });
        const exited = new Promise<never>((_, reject) => child.once('exit', (code) => reject(new Error(`php -S on port ${port} exited (${code}): is the port taken?`))));
        const up = (async () => {
            for (let i = 0; i < 150; i++) {
                try {
                    await fetch(`${url}/`);
                    return;
                } catch {
                    await new Promise((resolve) => setTimeout(resolve, 200));
                }
            }
            throw new Error(`php -S on port ${port} did not come up`);
        })();
        try {
            await Promise.race([up, exited]);
            exited.catch(() => {});
            await use(url);
        } finally {
            child.removeAllListeners('exit');
            child.kill();
        }
    }, { scope: 'worker', timeout: 60_000 }],

    baseURL: async ({ server }, use) => {
        await use(server);
    },

    table: async ({ context, baseURL }, use) => {
        const table = new Table(context, baseURL!);
        await table.routeLocalOnly();
        await use(table);
        expect(table.problems, 'console errors, uncaught exceptions, server errors or requests off localhost').toEqual([]);
        expect(await table.serverFailures(), 'Validate / Payloads on the server').toEqual([]);
    },
});

export { expect };
