/* Rubble Crew: Production pauses for its owner, who picks a token and then where it goes, in their own State. */
import { expect, test } from './fixtures';

test('Rubble Crew moves a Wreckage token', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('build', a, 'rubble_crew');
    const from = await table.arrange('build', a, 'gunsmith');
    const to = await table.arrange('build', a, 'arena');
    await table.arrange('putWreckage', from, 0);
    await table.arrange('toActionPhase', a);
    const player = await table.open(a);
    const other = await table.open(b);
    const title = player.game.locator('#pagemaintitletext');
    const tokens = (id: unknown) => player.game.locator(`#location_${id} .wreckageToken`);

    await expect(title).toHaveText(/^You may choose a Wreckage token to move/);
    await expect(player.game.locator('#buttonResetTurn')).toHaveCount(0);
    await expect(other.game.locator('.wreckTarget')).toHaveCount(0);

    await player.click(player.game.locator(`#location_${from} .wreckTarget`));
    await expect(title).toHaveText(/^You must choose where to move the Wreckage/);
    await player.click(player.game.locator('#buttonCancelWreckageMove'));
    await expect(title).toHaveText(/^You may choose a Wreckage token to move/);

    await player.click(player.game.locator(`#location_${from} .wreckTarget`));
    await player.click(player.game.locator(`#location_${to} .wreckTarget[data-position="0"]`));
    await table.idle();

    await expect(tokens(from)).toHaveCount(0);
    await expect(tokens(to)).toHaveCount(1);
    await expect(player.game.locator('.wreckTarget')).toHaveCount(0);
    await expect(player.game.locator('#logs')).toContainText('to move Wreckage from');
});

test("Rubble Crew takes a token from an opponent's Location", async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('build', a, 'rubble_crew');
    const mine = await table.arrange('build', a, 'gunsmith');
    const theirs = await table.arrange('build', b, 'arena');
    await table.arrange('putWreckage', theirs, 0);
    await table.arrange('toActionPhase', a);
    const player = await table.open(a);
    const tokens = (id: unknown) => player.game.locator(`#location_${id} .wreckageToken`);

    await player.click(player.game.locator(`#location_${theirs} .wreckTarget`));
    await player.click(player.game.locator(`#location_${mine} .wreckTarget[data-position="0"]`));
    await table.idle();

    await expect(tokens(theirs)).toHaveCount(0);
    await expect(tokens(mine)).toHaveCount(1);
});
