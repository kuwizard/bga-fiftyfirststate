/*
 * A Razes B's School, which has a Shield: 3 Defense plus 1 in red arrows, 2
 * workers of Spoils to A, 1 worker of Deal to B, and the School turns to Ruins.
 */
import { expect, test, type PlayerTab } from './fixtures';

const NEW_YORK = 500;

/** A player's Goods counter: the first one, the sticky bar repeats it. */
const goodsOf = (tab: PlayerTab, playerId: number, goods: string) =>
    tab.game.locator(`#overall_player_board_${playerId} .${goods}Value`).first();

test("razing an opponent's shielded Location pays both sides and leaves Ruins", async ({ table }) => {
    const [a, b] = await table.create({ variant: 'base' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const school = await table.arrange<number>('build', b, 'school', false, true);
    await table.arrange('giveGoods', a, { arrowRed: 4 });
    const razer = await table.open(a);
    const owner = await table.open(b);
    const tabs = [razer, owner];

    const before = (await table.page(a)).gamedatas.players;
    const card = (tab: PlayerTab) => tab.game.locator(`#faction_${b} .production #location_${school}`);
    for (const tab of tabs) {
        await expect(card(tab)).not.toHaveClass(/\bback\b/);
        await expect(card(tab).locator('.resources .defenceIcon')).toHaveCount(1);
        await expect(goodsOf(tab, a, 'arrowRed')).toHaveText('4');
    }

    await razer.click(card(razer));

    for (const tab of tabs) {
        await expect(card(tab)).toHaveClass(/\bback\b/);
        await expect(card(tab).locator('.resources .resourceIcon')).toHaveCount(0);
        await expect(goodsOf(tab, a, 'arrowRed')).toHaveText('0');
        await expect(goodsOf(tab, a, 'worker')).toHaveText(String(before[a].resources.worker + 2));
        await expect(goodsOf(tab, b, 'worker')).toHaveText(String(before[b].resources.worker + 1));
        await expect(tab.game.locator('#logs .log').filter({ hasText: /Player1 razes other player's School/ })).toHaveCount(1);
    }

    await razer.click('End turn');
});
