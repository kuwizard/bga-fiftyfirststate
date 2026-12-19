/*
 * The shortest way through the client: two tabs load, both players leave the
 * faction choice to chance, the boards appear, and a reload keeps them.
 */
import { expect, test } from './fixtures';

test('two players choose factions and the table survives a reload', async ({ table }) => {
    const [a, b] = await table.create();
    const tabs = [await table.open(a), await table.open(b)];

    for (const tab of tabs) {
        await tab.click("I don't care");
        await tab.click(tab.game.locator('.standard_popin .bgabutton').filter({ hasText: 'I confirm' }));
    }

    for (const tab of tabs) {
        await expect(tab.game.locator('#factionChooser')).toHaveCount(0);
        await expect(tab.game.locator('#handLocations .location.selectable')).not.toHaveCount(0);
        await tab.reload();
        await expect(tab.game.locator('#handLocations .location.selectable')).not.toHaveCount(0);
    }
});
