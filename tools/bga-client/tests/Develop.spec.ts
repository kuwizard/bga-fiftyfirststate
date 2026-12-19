/*
 * A develops a Shelter onto their Ruins for 1 Brick: the Ruins leave the board,
 * the Shelter takes their place and A gets 1 VP.
 */
import { expect, test, type PlayerTab } from './fixtures';

const NEW_YORK = 500;

test('developing onto Ruins replaces the card and scores 1 VP', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'base' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const ruins = await table.arrange<number>('build', a, 'church', true);
    const shelter = await table.arrange<number>('toHand', a, 'shelter');
    await table.arrange('giveGoods', a, { brick: 1 });
    const developer = await table.open(a);
    const other = await table.open(b);
    const tabs = [developer, other];

    const before = (await table.page(a)).gamedatas.players[a];
    const score = (tab: PlayerTab) => tab.game.locator(`#player_score_${a}`);
    const board = (tab: PlayerTab) => tab.game.locator(`#faction_${a} .cards .location`);
    for (const tab of tabs) {
        await expect(board(tab)).toHaveCount(1);
        await expect(tab.game.locator(`#faction_${a} .cards #location_${ruins}`)).toHaveClass(/\bback\b/);
        await expect(score(tab)).toHaveText(String(before.score));
    }

    await developer.click(developer.game.locator('#buttonDevelopbrick'));
    await developer.click(developer.game.locator(`#handLocations #location_${shelter}`));
    await developer.click(developer.game.locator(`#faction_${a} #location_${ruins}`));

    for (const tab of tabs) {
        await expect(board(tab)).toHaveCount(1);
        await expect(tab.game.locator(`#faction_${a} .actions #location_${shelter}`)).not.toHaveClass(/\bback\b/);
        await expect(tab.game.locator(`#faction_${a} .cards #location_${ruins}`)).toHaveCount(0);
        await expect(score(tab)).toHaveText(String(Number(before.score) + 1));
        // The first counter: the sticky bar repeats it
        await expect(tab.game.locator(`#overall_player_board_${a} .brickValue`).first())
            .toHaveText(String(before.resources.brick - 1));
    }

    await developer.click('End turn');
});
