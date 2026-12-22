/*
 * Whole games by random clicks on what the client offers (clicker.ts). A game
 * passes if it reaches its end with every tab there and showing the server's
 * scores, and none of the fixtures' failures.
 */
import { Clicker, END_STATE } from './clicker';
import { expect, test, type NewTable, type Table } from './fixtures';

const MAX_CLICKS = 4000;

/** Plays a new table to its end and returns its clicks, in order. */
async function play(table: Table, options: Required<Pick<NewTable, 'variant' | 'players' | 'seed'>> & Pick<NewTable, 'opponent'>): Promise<string[]> {
    const players = await table.create(options);
    for (const playerId of players) {
        await table.open(playerId);
    }
    const clicker = new Clicker(table, options.seed);

    while ((await table.page(players[0]!)).stateId !== END_STATE) {
        expect(clicker.clicks.length, `still playing, the last: ${clicker.tail}`).toBeLessThan(MAX_CLICKS);
        await clicker.click();
        // Stop at the click that broke it, not at the end of the game
        expect(
            table.problems,
            `after click ${clicker.clicks.length} (${options.variant}, ${options.players} players, seed ${options.seed}), the last: ${clicker.tail}`
                + `\nagain: npx playwright test RandomGame -g "${options.variant}, ${options.opponent ? `solo against ${options.opponent}` : `${options.players} players`}, seed ${options.seed}"`,
        ).toEqual([]);
    }

    const { gamedatas } = await table.page(players[0]!);
    for (const tab of table.tabs) {
        await expect.poll(() => tab.frame.evaluate(() => Number((window as any).gameui.gamedatas.gamestate.id))).toBe(END_STATE);
        for (const playerId of players) {
            await expect(tab.game.locator(`#player_score_${playerId}`)).toHaveText(String(gamedatas.players[playerId].score));
        }
        if (gamedatas.virtualPlayer) {
            await expect(tab.game.locator('#player_score_0')).toHaveText(String(gamedatas.virtualPlayer.score));
        }
    }

    return clicker.clicks;
}

// A 4-player game is over 1000 clicks, over a second each with `test:slow`'s workers side by side
const TIMEOUT: Record<2 | 4, number> = { 2: 1_200_000, 4: 2_400_000 };
test.setTimeout(TIMEOUT[2]);
// A trace of this many clicks takes hundreds of MB
test.use({ trace: 'off' });

for (const variant of ['base', 'new'] as const) {
    for (const players of [2, 4]) {
        for (const seed of [1, 2, 3]) {
            test(`${variant}, ${players} players, seed ${seed}`, { tag: '@slow' }, async ({ table }, testInfo) => {
                test.setTimeout(TIMEOUT[players as 2 | 4]);
                const clicks = await play(table, { variant, players, seed });
                await testInfo.attach('clicks', { body: clicks.join('\n'), contentType: 'text/plain' });
                testInfo.annotations.push({ type: 'clicks', description: String(clicks.length) });
            });
        }
    }
}

for (const opponent of ['standard', 'mutants', 'newYork', 'merchants', 'appalachians'] as const) {
    test(`new, solo against ${opponent}, seed 1`, { tag: '@slow' }, async ({ table }, testInfo) => {
        const clicks = await play(table, { variant: 'new', players: 1, seed: 1, opponent });
        await testInfo.attach('clicks', { body: clicks.join('\n'), contentType: 'text/plain' });
        testInfo.annotations.push({ type: 'clicks', description: String(clicks.length) });
    });
}

test('the same seed plays the same game twice', { tag: '@slow' }, async ({ table }) => {
    const options = { variant: 'new', players: 2, seed: 1 } as const;
    const first = await play(table, options);
    // The next table starts its failures anew
    expect(await table.serverFailures(), 'Validate / Payloads on the server, first game').toEqual([]);
    await table.closeTabs();

    expect(await play(table, options)).toEqual(first);
});
