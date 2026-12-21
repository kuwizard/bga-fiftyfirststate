/*
 * A Location named in the log shows its card on hover: on the line as it arrives, and on the log
 * BGA rebuilds after F5, which keeps only the args the text names or `preserve` lists (Packets.php).
 */
import { expect, test, type PlayerTab } from './fixtures';

const NEW_YORK = 500;

async function hoverShowsCard(tab: PlayerTab, line: RegExp): Promise<void> {
    const entry = tab.game.locator('#logs .log').filter({ hasText: line }).first();
    const name = entry.locator('.locationName').first();
    const card = (await name.innerText()).trim().toUpperCase();
    // Away first: a tooltip already open under the pointer would pass for the new one
    await tab.page.mouse.move(0, 0);
    const tooltip = tab.game.locator('.dijitTooltip:visible, [role="tooltip"]:visible').filter({ hasText: card });
    await expect(tooltip).toHaveCount(0);

    // Onto the line first, as a pointer travels: the line has BGA's "Replay game" tooltip, and the
    // one entered last is shown
    await entry.hover({ position: { x: 2, y: 2 } });
    await name.hover();

    await expect(tooltip).toBeVisible();
    await expect(tooltip.locator('.locationImage')).toBeVisible();
}

test('Location names in the log show the card on hover, after F5 too', async ({ table }) => {
    const [a] = await table.create({ variant: 'base' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const school = await table.arrange<number>('build', a, 'school');
    const gunsmith = await table.arrange<number>('build', a, 'gunsmith');
    await table.arrange('giveGoods', a, { defence: 1 });
    const tab = await table.open(a);
    // BGA's tooltip icon, which the capture has none of
    await tab.page.route('**/img/layout/help_click.png', (route) => route.fulfill({ status: 200, contentType: 'image/png', body: '' }));

    await tab.click(tab.game.locator('#buttonPlaceDefence'));
    await tab.click(tab.game.locator(`#location_${school}`));
    await hoverShowsCard(tab, /places a/);

    await table.arrange('toWreckPick', 'own');
    await tab.reload();
    await tab.frame.evaluate((locationId) => {
        (window as any).gameui.bgaPerformAction('actChooseWreckTarget', { locationId, position: 0 });
    }, gunsmith);
    await table.idle();
    await hoverShowsCard(tab, /Wrecks the/);

    await tab.reload();
    await hoverShowsCard(tab, /places a/);
    await hoverShowsCard(tab, /Wrecks the/);
});
