/*
 * A Location named in the log shows its card on hover: on the line as it arrives, and on the log
 * BGA rebuilds after F5, which keeps only the args the text names or `preserve` lists (Packets.php).
 */
import { expect, test, type PlayerTab } from './fixtures';

const NEW_YORK = 500;

async function hoverShowsCard(tab: PlayerTab, line: RegExp, nth = 0): Promise<void> {
    const entry = tab.game.locator('#logs .log').filter({ hasText: line }).first();
    const name = entry.locator('.locationName').nth(nth);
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
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('setFaction', a, NEW_YORK);
    await table.arrange('toActionPhase', a);
    const school = await table.arrange<number>('build', a, 'school');
    const gunsmith = await table.arrange<number>('build', a, 'gunsmith');
    const arena = await table.arrange<number>('build', b, 'arena');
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

    // An opponent's card: its owner's name and its own are a log inside the line
    await table.arrange('toWreckPick', 'opponent');
    await tab.reload();
    await tab.frame.evaluate((locationId) => {
        (window as any).gameui.bgaPerformAction('actChooseWreckTarget', { locationId, position: 0 });
    }, arena);
    await table.idle();
    await hoverShowsCard(tab, /Wrecks the.*'s Arena/);

    // Paid with the player's one Worker, so the line has no source to choose
    const snitch = await table.arrange<number>('build', a, 'mike_the_snitch');
    await table.arrange('giveGoods', a, { worker: 1 });
    await tab.reload();
    await tab.frame.evaluate((id) => {
        (window as any).gameui.bgaPerformAction('actActivateLocation', { id });
    }, snitch);
    await table.idle();
    await tab.frame.evaluate((locationId) => {
        (window as any).gameui.bgaPerformAction('actChooseWreckTarget', { locationId, position: 1 });
    }, gunsmith);
    await table.idle();
    await hoverShowsCard(tab, /uses Mike the Snitch/);
    await hoverShowsCard(tab, /uses Mike the Snitch/, 1);

    await tab.reload();
    await hoverShowsCard(tab, /places a/);
    await hoverShowsCard(tab, /Wrecks the.*Gunsmith/);
    await hoverShowsCard(tab, /Wrecks the.*'s Arena/);
    await hoverShowsCard(tab, /uses Mike the Snitch/);
    await hoverShowsCard(tab, /uses Mike the Snitch/, 1);
});
