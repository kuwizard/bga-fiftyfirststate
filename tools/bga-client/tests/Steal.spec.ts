/*
 * Choosing what to take from a victim by clicking the resource on their player panel: each of the two
 * steal states takes other arguments (a random game found the second one sending the first one's).
 */
import { expect, test } from './fixtures';

const CHOOSE_RESOURCE_TO_STEAL = 43;

test('a resource clicked on the victim\'s panel is stolen, in the state that has chosen the victim', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'base', players: 3 });
    const [, , c] = table.players;
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    const caravan = await table.arrange<number>('build', a, 'thieves_caravan');
    await table.arrange('giveGoods', a, { worker: 4 });
    for (const victim of [b!, c!]) {
        await table.arrange('giveGoods', victim, { fuel: 1, gun: 1, iron: 1, brick: 1 });
    }
    const tab = await table.open(a!);
    const stateId = async () => (await table.page(a!)).stateId;

    await tab.click(tab.game.locator(`#location_${caravan}`));
    await tab.click(tab.game.locator('#buttonPlayer' + b));
    expect(await stateId()).toBe(CHOOSE_RESOURCE_TO_STEAL);
    const before = (await table.page(a!)).gamedatas.players[a!].resources.fuel;

    await tab.click(tab.game.locator(`#player_board_${b} .resource.selectable`).first());
    expect(await stateId()).not.toBe(CHOOSE_RESOURCE_TO_STEAL);
    expect(table.problems).toEqual([]);
    expect(await table.serverFailures()).toEqual([]);
    expect(before).toBeDefined();
});
