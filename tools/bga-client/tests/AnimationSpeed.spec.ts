/*
 * Preference 101, animation speed: applied as --am at setup, and again when it
 * changes, without a reload.
 */
import { expect, test } from './fixtures';

const ANIMATION_SPEED = 101;

test('the animation speed preference sets the multiplier, mid-game too', async ({ table }) => {
    const [a] = await table.create({ prefs: { [ANIMATION_SPEED]: 4 } });
    const tab = await table.open(a);
    const multiplier = () => tab.frame.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--am').trim());
    expect(await multiplier()).toBe('0.08');

    await tab.frame.evaluate((id) => (window as any).gameui.bga.userPreferences.set(id, 1), ANIMATION_SPEED);
    await expect.poll(multiplier).toBe('2');
    await table.idle();

    await tab.reload();
    expect(await multiplier()).toBe('2');
});
