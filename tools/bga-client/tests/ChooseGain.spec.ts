/* Prosperity Planner: a Build of a new Type stops for its owner to pick a card or a grey contact. */
import { expect, test } from './fixtures';

test('Prosperity Planner offers a gain after a Build', async ({ table }) => {
    const [a] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('build', a, 'prosperity_planner');
    await table.arrange('toActionPhase', a);
    const card = await table.arrange('toHand', a, 'church');
    await table.arrange('giveGoods', a, { arrowGrey: 3 });
    const player = await table.open(a);
    const title = player.game.locator('#pagemaintitletext');

    await player.click(player.game.locator(`#location_${card}`));
    await player.click(player.game.getByRole('button', { name: 'Build' }));
    // Paying may ask for the source first
    for (let i = 0; i < 3 && !(await title.innerText()).includes('what to gain'); i++) {
        await table.idle();
    }

    await expect(title).toHaveText(/^You must choose what to gain/);
    await expect(player.game.locator('#buttonStorearrowGrey')).toBeVisible();
    await expect(player.game.locator('#buttonStorecard')).toBeVisible();
    await player.click(player.game.locator('#buttonStorearrowGrey'));
    await table.idle();

    await expect(title).not.toHaveText(/what to gain/);
    await expect(player.game.locator('#logs')).toContainText('The ability of Prosperity Planner was activated');
});
