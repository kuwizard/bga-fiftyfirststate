/*
 * A solo table: the Virtual Player's panel is BGA's own for an automata, and the Lookout brings
 * its cards into its State, live and after F5. In the Action phase it claims the Connections left.
 */
import { expect, test, type PlayerTab } from './fixtures';

const stateOf = (tab: PlayerTab) => tab.game.locator('#faction_0 .cardsBlock .location');
/** Without BGA's own box of spectators */
const panelsOf = (tab: PlayerTab) => tab.game.locator('.player-board:has(.player-name)');
const lookoutOf = (tab: PlayerTab) => tab.game.locator('#lookout .location');
const END_TURN = /^\s*End turn(\s*\(\d+\))?\s*$/;

test('the Lookout gives the Virtual Player its cards', async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1, opponent: 'newYork' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    const tab = await table.open(a);

    await expect(panelsOf(tab)).toHaveCount(2);
    await expect(tab.game.locator('#player_name_0')).toHaveText(/^\s*Virtual Player\s*$/);
    await expect(tab.game.locator('#player_score_0')).toHaveText('0');
    await expect(tab.game.locator('#faction_0 .name')).toHaveText('Virtual Player');
    await expect(tab.game.locator('.factionBoard')).toHaveCount(2);
    await expect(lookoutOf(tab)).toHaveCount(4);
    await expect(stateOf(tab)).toHaveCount(0);

    await tab.click(lookoutOf(tab).first());
    await tab.click(END_TURN);
    await expect(lookoutOf(tab)).toHaveCount(2);
    await expect(stateOf(tab)).toHaveCount(1);

    await tab.click(lookoutOf(tab).first());
    await tab.click(END_TURN);
    await expect(stateOf(tab)).toHaveCount(4);
    const lines = tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player gets' });
    await expect(lines).toHaveCount(4);
    const cards = await stateOf(tab).evaluateAll((all) => all.map((card) => card.id).sort());

    await tab.reload();
    await expect(panelsOf(tab)).toHaveCount(2);
    expect(await stateOf(tab).evaluateAll((all) => all.map((card) => card.id).sort())).toEqual(cards);
    await expect(lines).toHaveCount(4);
    for (const i of [0, 1, 2, 3]) {
        await expect(lines.nth(i).locator('.playername[style*="color"]')).toHaveText('Virtual Player');
        await expect(lines.nth(i).locator('.locationName b')).toHaveCount(1);
    }
});

test('the Virtual Player claims a Connection after the turn and passes after the pass', async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1 });
    await table.arrange('answerUntil', 'phaseThreeAction');
    await table.arrange('giveGoods', a, { worker: 2 });
    const tab = await table.open(a);
    const faceUp = tab.game.locator('#connectionsCards .connection:not(.back)');
    const faceDown = tab.game.locator('#connectionsCards .connection.back');
    const score = tab.game.locator('#player_score_0');
    const claims = tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player claims a Connection card' });
    await expect(faceUp).toHaveCount(2);

    await tab.click(faceUp.first());
    await tab.click(END_TURN);
    await expect(faceUp).toHaveCount(0);
    await expect(faceDown).toHaveCount(2);
    await expect(score).toHaveText('2');
    await expect(claims).toHaveCount(1);
    await expect(claims.locator('.playername[style*="color"]')).toHaveText('Virtual Player');
    await expect(tab.game.locator('#handConnections .connection')).toHaveCount(1);

    await tab.reload();
    await expect(faceUp).toHaveCount(0);
    await expect(score).toHaveText('2');
    await expect(claims).toHaveCount(1);

    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await tab.reload();
    await expect(tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player passes' })).toHaveCount(1);
    await expect(tab.game.locator('.player-board.passed')).toHaveCount(0);
    await expect(score).toHaveText('2');
});
