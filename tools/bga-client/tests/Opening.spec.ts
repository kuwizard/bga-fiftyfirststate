/*
 * A game's opening as two players see it: the faction choice, the discard to
 * four cards, both Lookout drafts, Production and a first Build.
 *
 * Nothing is arranged: with seed 1 the first player holds Ricky The Merchant,
 * a distance 1 Production, and Production gives them the 1 grey arrow it costs.
 */
import {expect, test, type PlayerTab} from './fixtures';

const handOf = (tab: PlayerTab) => tab.game.locator('#handLocations .location');
const lookoutOf = (tab: PlayerTab) => tab.game.locator('#lookout .location');
const logOf = (tab: PlayerTab) => tab.game.locator('#logs .log');
/** After a Lookout pick the button counts down, "End turn (5)", and clicks itself. */
const END_TURN = /^\s*End turn(\s*\(\d+\))?\s*$/;

test('two players open a New Era game up to the first Build', async ({table}) => {
    const [a, b] = await table.create({variant: 'new', seed: 1});
    const first = await table.open(a);
    const second = await table.open(b);
    const tabs = [first, second];

    for (const tab of tabs) {
        await tab.click("I don't care");
        await tab.click(tab.game.locator('.standard_popin .bgabutton').filter({hasText: 'I confirm'}));
    }

    // Setup: 6 cards each, keep 4
    for (const tab of tabs) {
        await expect(handOf(tab)).toHaveCount(6);
        await tab.click(handOf(tab).nth(0));
        await tab.click(handOf(tab).nth(1));
        await tab.click('Discard selected');
    }
    for (const tab of tabs) {
        await expect(handOf(tab)).toHaveCount(4);
    }

    // Lookout: players + 1 cards picked from the first player on, then as many from the last player back
    for (const [pick, tab] of [first, second, second, first].entries()) {
        const other = tab === first ? second : first;
        for (const viewer of tabs) {
            await expect(lookoutOf(viewer), `pick ${pick}`).toHaveCount(pick % 2 === 0 ? 3 : 2);
        }
        await expect(other.game.locator('#lookout .location.selectable'), `pick ${pick}`).toHaveCount(0);

        await tab.click(tab.game.locator('#lookout .location.selectable').first());
        // Before "End turn": after the last pick Production draws one more
        if (pick === 3) {
            for (const viewer of tabs) {
                await expect(handOf(viewer)).toHaveCount(6);
            }
        }
        await tab.click(END_TURN);
    }

    // Production ran on its own: every faction board gives one card
    for (const tab of tabs) {
        await expect(handOf(tab)).toHaveCount(7);
        await expect(logOf(tab).filter({hasText: 'Phase 2: Production'})).toHaveCount(1);
        for (const name of ['Player1', 'Player2']) {
            await expect(logOf(tab).filter({hasText: new RegExp(`${name} gets .*from Faction production`)})).toHaveCount(1);
        }
        await expect(logOf(tab).filter({hasText: 'Phase 3: Action'})).toHaveCount(1);
        await expect(tab.game.locator(`#arrowGrey_${a} .resourceValue`)).toHaveText('1');
    }

    const hand: { id: number; name: string }[] = Object.values((await table.page(a)).gamedatas.players[a].hand);
    const ricky = hand.find((card) => card.name === 'Ricky The Merchant')!;
    // Clickable only once the production card has landed in the hand, which `idle()` does not see
    await first.click(first.game.locator(`#handLocations #location_${ricky.id}.selectable`));
    await first.click('Build');
    await first.click('End turn');

    for (const tab of tabs) {
        await expect(tab.game.locator(`#faction_${a} .production .location`)).toHaveCount(1);
        await expect(tab.game.locator(`#arrowGrey_${a} .resourceValue`)).toHaveText('0');
        await expect(logOf(tab).filter({hasText: /Player1 spends .*to build Ricky The Merchant in the Production row/}))
            .toHaveCount(1);
        await expect(logOf(tab).filter({hasText: /Ricky The Merchant is a Production so Player1 gets/})).toHaveCount(1);
    }
    await expect(handOf(first)).toHaveCount(6);
});
