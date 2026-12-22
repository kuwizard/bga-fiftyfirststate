/*
 * F5 in each player state that random games reach: every tab offers the same
 * buttons and clickable elements after the reload as before it. Each state is
 * checked once, as it is first entered.
 */
import { Clicker, END_STATE, offered } from './clicker';
import { expect, test, type PlayerTab } from './fixtures';

const MAX_CLICKS = 600;

// A trace of this many clicks takes hundreds of MB
test.use({ trace: 'off' });

/** What the tab offers, in no order: a reload may build it in another. */
const offers = async (tab: PlayerTab) => (await offered(tab)).map((c) => c.label).sort();

for (const { variant, players, seed } of [
    { variant: 'new', players: 2, seed: 1 },
    { variant: 'base', players: 4, seed: 2 },
    { variant: 'new', players: 1, seed: 1 },
] as const) {
    test(`a reload keeps what each state offers: ${variant}, ${players} players, seed ${seed}`, { tag: '@slow' }, async ({ table }, testInfo) => {
        test.setTimeout(900_000);
        const ids = await table.create({ variant, players, seed });
        for (const playerId of ids) {
            await table.open(playerId);
        }
        const clicker = new Clicker(table, seed);
        const seen = new Set<string>();

        while (clicker.clicks.length < MAX_CLICKS && (await table.page(ids[0]!)).stateId !== END_STATE) {
            const state: string = await table.tabs[0]!.frame.evaluate(() => (window as any).gameui.gamedatas.gamestate.name);
            if (!seen.has(state)) {
                seen.add(state);
                for (const [seat, tab] of table.tabs.entries()) {
                    let before: string[] | null = null;
                    // Some states draw their buttons a moment after the tab has settled
                    await expect.poll(async () => {
                        const last: string[] | null = before;
                        before = await offers(tab);

                        // A player to move is always offered something
                        const drawn = before.length > 0 || !(await tab.frame.evaluate(() => (window as any).gameui.isCurrentPlayerActive()));

                        return drawn && JSON.stringify(before) === JSON.stringify(last);
                    }, { intervals: [200] }).toBe(true);
                    await tab.reload();
                    await expect.poll(() => offers(tab), { message: `${state}, player ${seat + 1}, after: ${clicker.tail}` })
                        .toEqual(before);
                }
            }
            await clicker.click();
        }

        testInfo.annotations.push({ type: 'states', description: [...seen].sort().join(', ') });
        console.log(`${variant}, ${players} players: reloaded in ${[...seen].sort().join(', ')}`);
    });
}
