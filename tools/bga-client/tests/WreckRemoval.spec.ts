/* Concrete Rats: a click on a wrecked Type icon takes its token off, in the player's State or an opponent's. */
import { expect, test } from './fixtures';

test('Concrete Rats removes a Wreckage token', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    const rats = await table.arrange('build', a, 'concrete_rats');
    const mine = await table.arrange('build', a, 'gunsmith');
    const theirs = await table.arrange('build', b, 'arena');
    await table.arrange('putWreckage', mine, 0);
    await table.arrange('putWreckage', theirs, 0);
    await table.arrange('giveGoods', a, { worker: 1 });
    const player = await table.open(a);
    const tokens = (id: unknown) => player.game.locator(`#location_${id} .wreckageToken`);

    await player.click(player.game.locator(`#location_${rats}`));
    await table.idle();

    await expect(player.game.locator('#pagemaintitletext')).toHaveText(/^You must choose a Wreckage token to remove$/);
    await expect(player.game.locator('.wreckTarget')).toHaveCount(2);

    await player.click(player.game.locator(`#location_${theirs} .wreckTarget`));
    await table.idle();

    await expect(tokens(theirs)).toHaveCount(0);
    await expect(tokens(mine)).toHaveCount(1);
    await expect(player.game.locator('#logs')).toContainText('to remove the Wreckage');
});
