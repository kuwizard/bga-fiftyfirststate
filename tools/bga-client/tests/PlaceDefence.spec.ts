/*
 * M2 commit 2, the PlaceDefence state class, and what BGA's "Reset turn" does to the client:
 * after undoRestorePoint() it builds the whole interface again, so a card taken this turn
 * must leave the hand and a Shield placed this turn must go.
 */
import { expect, test } from './fixtures';

const NEW_YORK = 500;
const PHASE_THREE_ACTION = 30;

test('a Shield is placed, a Connection taken, and Reset turn gives both back on screen', async ({ table }) => {
    const [a] = await table.create({ variant: 'base' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const school = await table.arrange<number>('build', a, 'school');
    await table.arrange('giveGoods', a, { defence: 2 });
    const tab = await table.open(a);

    const shields = tab.game.locator(`#location_${school} .resources .defenceIcon`);
    const stateId = async () => (await table.page(a)).stateId;
    const taken = (await table.page(a)).args.connectionsToTake[0] as number;
    const inHand = tab.game.locator(`#handConnections #connection_${taken}`);

    await tab.click(tab.game.locator('#buttonPlaceDefence'));
    expect(await stateId()).toBe(49);
    await tab.click(tab.game.locator(`#location_${school}`));
    await expect(shields).toHaveCount(1);
    expect(await stateId()).not.toBe(49);

    await tab.click(tab.game.locator(`#connection_${taken}`));
    await expect(inHand).toHaveCount(1);

    await tab.click(tab.game.locator('#buttonResetTurn'));
    await expect(shields).toHaveCount(0);
    await expect(inHand).toHaveCount(0);
    // The very beginning of the turn, not the place-defence state
    expect(await stateId()).toBe(PHASE_THREE_ACTION);
    await expect(tab.game.locator('#buttonPlaceDefence')).toHaveCount(1);
    expect((await table.page(a)).gamedatas.players[a].resources.defence).toBe(2);
    expect(await table.serverFailures()).toEqual([]);
});

test('F5 in the place-defence state keeps it, and the Shield can still be placed', async ({ table }) => {
    const [a] = await table.create({ variant: 'base' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const school = await table.arrange<number>('build', a, 'school');
    await table.arrange('giveGoods', a, { defence: 1 });
    const tab = await table.open(a);

    await tab.click(tab.game.locator('#buttonPlaceDefence'));
    await tab.reload();
    expect((await table.page(a)).stateId).toBe(49);
    await tab.click(tab.game.locator(`#location_${school}`));
    await expect(tab.game.locator(`#location_${school} .resources .defenceIcon`)).toHaveCount(1);
    expect(await table.serverFailures()).toEqual([]);
});
