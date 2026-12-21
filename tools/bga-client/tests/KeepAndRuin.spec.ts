/* Dead Zone Scout: three cards shown to their drawer alone. Robert: a hand card face down, unknown to the others. */
import { expect, test } from './fixtures';

test('Dead Zone Scout: the drawn cards are private and one goes to the hand', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    const scout = await table.arrange('build', a, 'dead_zone_scout');
    await table.arrange('giveGoods', a, { worker: 2 });
    const player = await table.open(a);
    const other = await table.open(b);
    const title = player.game.locator('#pagemaintitletext');

    await player.click(player.game.locator(`#location_${scout}`));
    await player.click(player.game.locator('.standard_popin .bgabutton').filter({ hasText: 'I confirm' }));

    await expect(title).toHaveText(/^You must choose a card to keep/);
    const drawn = player.game.locator('#keepCards .location');
    await expect(drawn).toHaveCount(3);
    await expect(other.game.locator('#keepCards')).toHaveCount(0);

    const middle = await player.frame.evaluate(() => {
        const { top, height } = document.getElementById('keepCards')!.getBoundingClientRect();
        return top + height / 2 - window.innerHeight / 2;
    });
    expect(Math.abs(middle)).toBeLessThan(2);

    // The × puts the popup away behind a button
    await player.click(player.game.locator('#keepCards .fsPopupClose'));
    await expect(player.game.locator('#keepCards')).toBeHidden();
    await player.click(player.game.locator('#keepCardsButton'));
    await expect(player.game.locator('#keepCards')).toBeVisible();
    await expect(player.game.locator('#keepCardsButton')).toHaveCount(0);

    const id = await drawn.nth(1).getAttribute('id');
    await player.click(drawn.nth(1));
    await table.idle();

    await expect(player.game.locator(`#handLocations #${id}`)).toHaveCount(1);
    await expect(player.game.locator('#keepCards')).toHaveCount(0);
    await expect(player.game.locator('#logs')).toContainText('keeps 1 of the 3 cards drawn with Dead Zone Scout');
    await expect(other.game.locator(`#${id}`)).toHaveCount(0);
    for (const tab of [player, other]) {
        await expect(tab.game.locator('#discard .location')).toHaveCount(1);
    }
});

test('Robert: the Ruins shows its front to nobody else', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    const robert = await table.arrange('build', a, 'robert_the_fixer');
    const card = await table.arrange('toHand', a, 'clay_pit');
    const church = await table.arrange('toHand', a, 'church');
    await table.arrange('setFaction', a, 500);
    await table.arrange('giveGoods', a, { gun: 1, brick: 1 });
    const player = await table.open(a);
    const other = await table.open(b);

    await player.click(player.game.locator(`#location_${robert}`));
    await table.idle();
    await expect(player.game.locator('#pagemaintitletext')).toHaveText(/^You must choose a card from hand/);
    await player.click(player.game.locator(`#location_${card}`));
    await table.idle();

    // The Ruins has an id of its own: the card's old one is nowhere, and only its owner has a tooltip on it
    const ruinsId = await player.game.locator(`#faction_${a} .feature .location.back`).getAttribute('id');
    expect(ruinsId).not.toBe(`location_${card}`);
    // removeTooltip() leaves the destroyed one in the list
    const tooltips = (tab: typeof player) =>
        tab.frame.evaluate(
            (ids) => ids.map((id) => {
                const tooltip = (window as any).gameui.tooltips[id];
                return tooltip !== undefined && !tooltip._destroyed;
            }),
            [`location_${card}`, ruinsId!],
        );
    expect(await tooltips(player)).toEqual([false, true]);
    expect(await tooltips(other)).toEqual([false, false]);
    for (const tab of [player, other]) {
        await expect(tab.game.locator(`#location_${card}`)).toHaveCount(0);
        await expect(tab.game.locator(`#faction_${a} .feature #${ruinsId}.back`)).toHaveCount(1);
        await expect(tab.game.locator('#logs')).toContainText('adds a card from hand to their State as Ruins');
    }
    await expect(other.game.locator(`#${ruinsId}[data-hidden]`)).toHaveCount(1);
    // Reset turn: the card is back in the hand under its old id, and can be picked again
    await player.click('Reset turn');
    await table.idle();
    await expect(player.game.locator(`#handLocations #location_${card}:not(.back)`)).toHaveCount(1);
    for (const tab of [player, other]) {
        await expect(tab.game.locator(`#${ruinsId}`)).toHaveCount(0);
    }
    expect((await tooltips(player))[0]).toBe(true);
    await player.click(player.game.locator(`#location_${robert}`));
    await table.idle();
    await player.click(player.game.locator(`#location_${card}`));
    await table.idle();
    await expect(player.game.locator(`#faction_${a} .feature #${ruinsId}.back`)).toHaveCount(1);
    // F5: still hidden from the other player, and still in the same row
    await other.reload();
    await expect(other.game.locator(`#faction_${a} .feature #${ruinsId}[data-hidden]`)).toHaveCount(1);

    // Developed over: its front is seen in the discard pile
    await player.click('End turn');
    await other.click('Pass');
    const confirm = other.game.locator('.standard_popin .bgabutton').filter({ hasText: 'I confirm' });
    if (await confirm.isVisible()) await other.click(confirm);
    await player.click(player.game.locator('#buttonDevelopbrick'));
    await player.click(player.game.locator(`#handLocations #location_${church}`));
    await player.click(player.game.locator(`#faction_${a} #${ruinsId}`));
    const sprite = await player.game.locator(`#${ruinsId} .locationImage`).getAttribute('data-sprite');
    for (const tab of [player, other]) {
        const discarded = tab.game.locator(`#discard #${ruinsId}:not(.back)`);
        await expect(discarded).toHaveCount(1);
        await expect(discarded.locator('.locationImage')).toHaveAttribute('data-sprite', sprite!);
    }
});
