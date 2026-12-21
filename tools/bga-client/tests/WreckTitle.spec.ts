/* The status bar says whose State the Wreck goes to, to the player choosing and to the others. */
import { expect, test } from './fixtures';

test('the Wreck pick names the State it is made in', async ({ table }) => {
    const [a, b] = await table.create({ variant: 'wreckage' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    await table.arrange('build', a, 'gunsmith');
    await table.arrange('build', b, 'arena');
    await table.arrange('toWreckPick', 'own', 'opponent');
    const chooser = await table.open(a);
    const other = await table.open(b);
    const title = (tab: typeof chooser) => tab.game.locator('#pagemaintitletext');

    await expect(title(chooser)).toHaveText(/^You must choose a Location Type to Wreck in your State \(2\)$/);
    await expect(title(other)).toHaveText(/^\S+.* must choose a Location Type to Wreck in their State \(2\)$/);

    await chooser.click(chooser.game.locator('.wreckTarget').first());
    await table.idle();

    await expect(title(chooser)).toHaveText(/^You must choose a Location Type to Wreck in an opponent's State$/);
    await expect(title(other)).toHaveText(/must choose a Location Type to Wreck in an opponent's State$/);
    await expect(title(other)).not.toContainText('${');
});
